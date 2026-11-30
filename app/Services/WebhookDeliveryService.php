<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Jobs\SendWebhook;
use App\Models\Tenant;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moves deliveries from pending to delivered or failed.
 *
 * Each endpoint has at most one delivery on the queue or being sent, so a slow
 * endpoint holds one worker and never fills the queue with its backlog.
 * Delivery is at least once: receivers use the event ID to drop repeats.
 */
class WebhookDeliveryService
{
    private const MINIMUM_RETRIES = 5;

    /** A queued job that has not started by then is assumed lost. */
    private const QUEUED_LEASE_SECONDS = 300;

    /** Longer than an attempt can take. */
    private const SENDING_LEASE_SECONDS = 60;

    public function __construct(private WebhookSender $sender) {}

    /**
     * The delivery log of the current tenant, newest first. The log keeps
     * growing, so there is no total count.
     *
     * @param  array{endpoint_id?: int|string|null, status?: string|null}  $filters
     * @return Paginator<int, WebhookDelivery>
     */
    public function paginate(array $filters): Paginator
    {
        $endpointId = $filters['endpoint_id'] ?? null;
        $status = $filters['status'] ?? null;

        // With one filter MySQL may walk the whole table backwards to fill a
        // page, so the index that matches the filter is named.
        $index = match (true) {
            $endpointId !== null && $status === null => 'webhook_deliveries_webhook_endpoint_id_index',
            $endpointId === null && $status !== null => 'webhook_deliveries_tenant_id_status_index',
            default => null,
        };

        $query = WebhookDelivery::query()
            ->with(['endpoint', 'attempts'])
            ->when($endpointId, fn (Builder $query) => $query->where('webhook_endpoint_id', $endpointId))
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->latest('id');

        if ($index !== null) {
            $query->getQuery()->forceIndex($index);
        }

        return $query->simplePaginate();
    }

    /**
     * The first attempt and its retries.
     */
    public function maxAttempts(): int
    {
        return 1 + max(self::MINIMUM_RETRIES, count(config()->array('coldchain.webhooks.backoff_seconds')));
    }

    /**
     * Queue the endpoint's next due delivery, unless one is already on its way.
     */
    public function dispatchNext(int $endpointId): void
    {
        DB::transaction(function () use ($endpointId): void {
            // The row lock makes concurrent dispatchers take turns.
            $endpoint = WebhookEndpoint::query()->lockForUpdate()->find($endpointId);

            if (! $endpoint?->acceptsDeliveries()) {
                return;
            }

            $busy = $endpoint->deliveries()
                ->where('status', DeliveryStatus::Pending)
                ->where('locked_until', '>', now())
                ->exists();

            $delivery = $busy ? null : $endpoint->deliveries()
                ->forceIndex('webhook_deliveries_endpoint_due_index')
                ->due()
                ->orderBy('next_retry_at')
                ->orderBy('id')
                ->first();

            if ($delivery === null) {
                return;
            }

            $token = Str::random(40);
            $delivery->update([
                'lock_token' => $token,
                'locked_until' => now()->addSeconds(self::QUEUED_LEASE_SECONDS),
            ]);

            SendWebhook::dispatch($delivery->id, $token)->afterCommit();
        }, attempts: 3);
    }

    /**
     * Queue what is due for every tenant: retries, and anything whose job was lost.
     */
    public function dispatchDue(): void
    {
        // The one query across tenants. It only finds which endpoints have work;
        // each is then handled in its own tenant's context.
        $endpoints = WebhookEndpoint::withoutGlobalScope('tenant')
            ->where('is_active', true)
            ->whereHas('deliveries', fn (Builder $query) => $query->withoutGlobalScope('tenant')->due())
            ->get(['id', 'tenant_id']);

        foreach ($endpoints as $endpoint) {
            // A failure for one endpoint must not stop the others.
            rescue(fn () => Tenant::runAs($endpoint->tenant_id, fn () => $this->dispatchNext($endpoint->id)));
        }
    }

    /**
     * Make one attempt for the delivery a queued job holds.
     */
    public function attempt(int $deliveryId, string $lockToken): void
    {
        $delivery = $this->claim($deliveryId, $lockToken);

        if ($delivery === null) {
            return;
        }

        $this->record($delivery, $this->sender->send($delivery->endpoint, $delivery));
        $this->dispatchNext($delivery->webhook_endpoint_id);
    }

    /**
     * Send a delivery again, with a new set of retries and the same event ID.
     */
    public function resend(WebhookDelivery $delivery): WebhookDelivery
    {
        DB::transaction(function () use ($delivery): void {
            // The lock dispatchers take, so the delivery cannot be queued meanwhile.
            $endpoint = WebhookEndpoint::withTrashed()->lockForUpdate()->findOrFail($delivery->webhook_endpoint_id);
            $current = $endpoint->deliveries()->lockForUpdate()->findOrFail($delivery->id);

            abort_unless($endpoint->acceptsDeliveries(), 409, 'The endpoint is inactive or deleted.');
            abort_if($current->isInFlight(), 409, 'This delivery is being sent right now.');

            $current->update([
                'status' => DeliveryStatus::Pending,
                'max_attempts' => $current->attempt_count + $this->maxAttempts(),
                'next_retry_at' => now(),
                'delivered_at' => null,
                'lock_token' => null,
                'locked_until' => null,
            ]);
        }, attempts: 3);

        $this->dispatchNext($delivery->webhook_endpoint_id);

        return $delivery->refresh()->load(['endpoint', 'attempts']);
    }

    /**
     * Take the delivery for sending and count the attempt. Only one holder of
     * the token can do this, so a job that runs twice sends once.
     */
    private function claim(int $deliveryId, string $lockToken): ?WebhookDelivery
    {
        $held = fn () => WebhookDelivery::query()
            ->whereKey($deliveryId)
            ->where('status', DeliveryStatus::Pending)
            ->where('lock_token', $lockToken);

        $delivery = $held()->with('endpoint')->first();

        if ($delivery === null) {
            return null;
        }

        // The endpoint was switched off or deleted while the job waited.
        if (! $delivery->endpoint->acceptsDeliveries()) {
            $held()->update(['lock_token' => null, 'locked_until' => null]);

            return null;
        }

        // The workers of all the attempts stopped before they could record a result.
        if ($delivery->attempt_count >= $delivery->max_attempts) {
            $held()->update([
                'status' => DeliveryStatus::Failed,
                'next_retry_at' => null,
                'lock_token' => null,
                'locked_until' => null,
            ]);
            $this->dispatchNext($delivery->webhook_endpoint_id);

            return null;
        }

        $claimed = $held()->increment('attempt_count', 1, [
            'lock_token' => Str::random(40),
            'locked_until' => now()->addSeconds(self::SENDING_LEASE_SECONDS),
        ]);

        return $claimed === 1 ? $delivery->refresh() : null;
    }

    /**
     * Log the attempt and either finish the delivery or schedule its retry.
     *
     * @param  array{response_code: int|null, error: string|null}  $result
     */
    private function record(WebhookDelivery $delivery, array $result): void
    {
        $succeeded = $result['error'] === null;
        $retryAt = $succeeded || $delivery->attempt_count >= $delivery->max_attempts
            ? null
            : now()->addSeconds($this->secondsBeforeRetry($delivery));

        DB::transaction(function () use ($delivery, $result, $succeeded, $retryAt): void {
            $delivery->attempts()->create([
                'attempt' => $delivery->attempt_count,
                'status' => $succeeded ? DeliveryStatus::Delivered : DeliveryStatus::Failed,
                'response_code' => $result['response_code'],
                'error' => $result['error'],
                'next_retry_at' => $retryAt,
            ]);

            WebhookDelivery::query()
                ->whereKey($delivery->id)
                // A success always counts. A failure counts only while this attempt holds the delivery.
                ->when(! $succeeded, fn (Builder $query) => $query->where('lock_token', $delivery->lock_token))
                ->update([
                    'status' => match (true) {
                        $succeeded => DeliveryStatus::Delivered,
                        $retryAt !== null => DeliveryStatus::Pending,
                        default => DeliveryStatus::Failed,
                    },
                    'next_retry_at' => $retryAt,
                    'delivered_at' => $succeeded ? now() : null,
                    'lock_token' => null,
                    'locked_until' => null,
                ]);
        }, attempts: 3);
    }

    /**
     * The wait grows with each retry. A re-send starts again from the first wait.
     */
    private function secondsBeforeRetry(WebhookDelivery $delivery): int
    {
        $waits = config()->array('coldchain.webhooks.backoff_seconds');
        $retry = $this->maxAttempts() - ($delivery->max_attempts - $delivery->attempt_count);

        return $waits[max(1, min($retry, count($waits))) - 1];
    }
}
