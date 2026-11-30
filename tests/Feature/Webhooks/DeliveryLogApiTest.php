<?php

use App\Enums\DeliveryStatus;
use App\Enums\UserRole;
use App\Jobs\SendWebhook;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use App\Models\WebhookEndpoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** A delivery of the user's tenant, with the given number of logged attempts. */
function loggedDelivery(User $user, array $attributes = [], int $attempts = 0): WebhookDelivery
{
    $endpoint = WebhookEndpoint::factory()->create(['tenant_id' => $user->tenant_id]);
    $delivery = WebhookDelivery::factory()->for($endpoint, 'endpoint')->create($attributes);

    for ($attempt = 1; $attempt <= $attempts; $attempt++) {
        (new WebhookDeliveryAttempt)->forceFill([
            'tenant_id' => $user->tenant_id,
            'webhook_delivery_id' => $delivery->id,
            'attempt' => $attempt,
            'status' => DeliveryStatus::Failed,
            'response_code' => 500,
            'error' => 'The endpoint answered with status 500.',
        ])->save();
    }

    return $delivery;
}

describe('the log', function () {
    it('lists deliveries with their attempts, newest first', function (UserRole $role) {
        $this->freezeSecond();
        $user = User::factory()->create(['role' => $role]);
        $older = loggedDelivery($user);
        $newer = loggedDelivery($user, ['attempt_count' => 2, 'next_retry_at' => now()->addMinute()], 2);

        actingAsTenantUser($user)
            ->getJson(route('api.webhook-deliveries.index'))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$newer->id, $older->id])
            ->assertJsonPath('data.0.event_id', $newer->event_id)
            ->assertJsonPath('data.0.event_type', 'alert.triggered')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.attempt_count', 2)
            ->assertJsonPath('data.0.next_retry_at', now()->addMinute()->toIso8601ZuluString())
            ->assertJsonPath('data.0.endpoint.id', $newer->webhook_endpoint_id)
            ->assertJsonPath('data.0.attempts.*.attempt', [1, 2])
            ->assertJsonPath('data.0.attempts.0.response_code', 500)
            ->assertJsonMissingPath('data.0.lock_token')
            ->assertDontSee('whsec_');
    })->with([
        'owner' => UserRole::Owner,
        'staff' => UserRole::Staff,
    ]);

    it('filters by endpoint and status', function () {
        $user = User::factory()->create();
        $pending = loggedDelivery($user);
        $failed = loggedDelivery($user, ['status' => DeliveryStatus::Failed]);
        actingAsTenantUser($user);

        $ids = fn (array $filters) => $this->getJson(route('api.webhook-deliveries.index', $filters))->json('data.*.id');

        expect($ids(['status' => 'failed']))->toBe([$failed->id])
            ->and($ids(['endpoint_id' => $pending->webhook_endpoint_id]))->toBe([$pending->id])
            ->and($ids(['endpoint_id' => $pending->webhook_endpoint_id, 'status' => 'failed']))->toBe([])
            ->and($ids(['status' => '', 'endpoint_id' => '']))->toBe([$failed->id, $pending->id]);
    });

    it('rejects invalid filters', function (array $filters, string $field) {
        actingAsTenantUser(User::factory()->create())
            ->getJson(route('api.webhook-deliveries.index', $filters))
            ->assertJsonValidationErrors($field);
    })->with([
        'unknown status' => [['status' => 'sending'], 'status'],
        'endpoint that is not a number' => [['endpoint_id' => 'abc'], 'endpoint_id'],
    ]);

    it('never shows deliveries of another tenant', function () {
        $foreign = loggedDelivery(User::factory()->create(), attempts: 1);
        actingAsTenantUser(User::factory()->owner()->create());

        $this->getJson(route('api.webhook-deliveries.index'))->assertJsonCount(0, 'data');
        $this->getJson(route('api.webhook-deliveries.index', ['endpoint_id' => $foreign->webhook_endpoint_id]))
            ->assertJsonCount(0, 'data');
    });

    it('is paginated without counting the log, keeping the filters', function () {
        $user = User::factory()->create();
        WebhookDelivery::factory()->count(17)->for(WebhookEndpoint::factory()->create(['tenant_id' => $user->tenant_id]), 'endpoint')->create();
        actingAsTenantUser($user);
        DB::enableQueryLog();

        $response = $this->getJson(route('api.webhook-deliveries.index', ['status' => 'pending']))
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonMissingPath('meta.total');

        expect(collect(DB::getQueryLog())->pluck('query')->implode(' '))->not->toContain('count(')
            ->and($response->json('links.next'))->toContain('status=pending')->toContain('page=2');

        $this->getJson(route('api.webhook-deliveries.index', ['status' => 'pending', 'page' => 2]))
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('links.next', null);
    });

    it('uses the same number of queries for any number of deliveries', function () {
        $user = User::factory()->create();
        actingAsTenantUser($user);
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(route('api.webhook-deliveries.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        loggedDelivery($user, attempts: 2);
        $withOne = $countQueries();

        foreach (range(1, 5) as $ignored) {
            loggedDelivery($user, attempts: 3);
        }

        expect($countQueries())->toBe($withOne);
    });

    it('returns 401 without authentication', function () {
        $this->getJson(route('api.webhook-deliveries.index'))->assertUnauthorized();
    });
});

describe('re-sending', function () {
    beforeEach(function () {
        $this->freezeSecond();
        Queue::fake();
        $this->owner = User::factory()->owner()->create();
    });

    it('queues a finished delivery again with a new set of retries', function (string $state) {
        $delivery = loggedDelivery($this->owner, ['status' => $state, 'attempt_count' => 6, 'next_retry_at' => null]);
        Http::fake();

        actingAsTenantUser($this->owner)
            ->postJson(route('api.webhook-deliveries.resend', $delivery))
            ->assertAccepted()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.event_id', $delivery->event_id);

        expect($delivery->refresh()->max_attempts)->toBe(12);
        Queue::assertPushed(SendWebhook::class, fn (SendWebhook $job) => $job->deliveryId === $delivery->id);
        // The request never calls the endpoint itself.
        Http::assertNothingSent();
    })->with(['failed', 'delivered']);

    it('sends a delivery waiting for its retry right away', function () {
        $delivery = loggedDelivery($this->owner, ['attempt_count' => 2, 'next_retry_at' => now()->addHour()]);

        actingAsTenantUser($this->owner)
            ->postJson(route('api.webhook-deliveries.resend', $delivery))
            ->assertAccepted();

        expect($delivery->refresh()->next_retry_at->equalTo(now()))->toBeTrue();
        Queue::assertPushed(SendWebhook::class, 1);
    });

    it('restarts the delays after a re-send', function () {
        $delivery = loggedDelivery($this->owner, ['status' => DeliveryStatus::Failed, 'attempt_count' => 6]);
        fakeDns();
        Http::fake(['*' => Http::response('', 500)]);

        actingAsTenantUser($this->owner)->postJson(route('api.webhook-deliveries.resend', $delivery));
        $job = Queue::pushed(SendWebhook::class)->sole();
        Tenant::runAs($delivery->tenant_id, fn () => app()->call([$job, 'handle']));

        expect($delivery->refresh()->attempt_count)->toBe(7)
            ->and($delivery->next_retry_at->equalTo(now()->addSeconds(30)))->toBeTrue();
    });

    it('returns 409 while the delivery is being sent', function () {
        $delivery = loggedDelivery($this->owner, ['lock_token' => 'held', 'locked_until' => now()->addMinute()]);

        actingAsTenantUser($this->owner)
            ->postJson(route('api.webhook-deliveries.resend', $delivery))
            ->assertConflict()
            ->assertJsonPath('message', 'This delivery is being sent right now.');

        expect($delivery->refresh()->lock_token)->toBe('held');
        Queue::assertNothingPushed();
    });

    it('returns 409 when the endpoint cannot receive', function (array $change) {
        $delivery = loggedDelivery($this->owner, ['status' => DeliveryStatus::Failed]);
        $delivery->endpoint()->withoutGlobalScopes()->first()->forceFill($change)->save();

        actingAsTenantUser($this->owner)
            ->postJson(route('api.webhook-deliveries.resend', $delivery))
            ->assertConflict()
            ->assertJsonPath('message', 'The endpoint is inactive or deleted.');

        expect($delivery->refresh()->status)->toBe(DeliveryStatus::Failed);
    })->with([
        'switched off' => [['is_active' => false]],
        'deleted' => [fn () => ['deleted_at' => now()]],
    ]);

    it('returns 403 to staff', function () {
        $staff = User::factory()->create(['tenant_id' => $this->owner->tenant_id]);
        $delivery = loggedDelivery($this->owner, ['status' => DeliveryStatus::Failed]);

        actingAsTenantUser($staff)
            ->postJson(route('api.webhook-deliveries.resend', $delivery))
            ->assertForbidden();

        Queue::assertNothingPushed();
    });

    it('returns 404 for a delivery of another tenant', function (UserRole $role) {
        $delivery = loggedDelivery($this->owner, ['status' => DeliveryStatus::Failed]);

        actingAsTenantUser(User::factory()->create(['role' => $role]))
            ->postJson(route('api.webhook-deliveries.resend', $delivery))
            ->assertNotFound();

        Queue::assertNothingPushed();
    })->with([
        'owner' => UserRole::Owner,
        'staff' => UserRole::Staff,
    ]);
});
