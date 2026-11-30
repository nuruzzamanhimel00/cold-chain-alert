<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Models\WebhookEndpoint;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Endpoint queries are limited to the current tenant by the model's global scope.
 */
class WebhookEndpointService
{
    /**
     * @return LengthAwarePaginator<int, WebhookEndpoint>
     */
    public function paginate(): LengthAwarePaginator
    {
        return WebhookEndpoint::query()->orderBy('id')->paginate();
    }

    /**
     * A secret is generated when none is given.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): WebhookEndpoint
    {
        return WebhookEndpoint::create([...$data, 'secret' => $data['secret'] ?? 'whsec_'.Str::random(40)]);
    }

    /**
     * An empty secret keeps the current one.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(WebhookEndpoint $endpoint, array $data): WebhookEndpoint
    {
        if (blank($data['secret'] ?? null)) {
            unset($data['secret']);
        }

        $endpoint->update($data);

        return $endpoint;
    }

    /**
     * Soft delete, so the delivery log stays. Unsent deliveries are given up.
     */
    public function delete(WebhookEndpoint $endpoint): void
    {
        DB::transaction(function () use ($endpoint): void {
            // The lock dispatchers take, so nothing new is queued meanwhile.
            $current = WebhookEndpoint::query()->lockForUpdate()->findOrFail($endpoint->id);

            $current->deliveries()->where('status', DeliveryStatus::Pending)->update([
                'status' => DeliveryStatus::Failed,
                'next_retry_at' => null,
                'lock_token' => null,
                'locked_until' => null,
            ]);

            $current->delete();
        }, attempts: 3);
    }
}
