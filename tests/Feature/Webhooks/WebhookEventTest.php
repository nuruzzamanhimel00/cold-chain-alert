<?php

use App\Enums\DeliveryStatus;
use App\Jobs\SendWebhook;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\AlertEvaluator;
use App\Services\AlertService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->rule = AlertRule::factory()->create(['threshold' => 8, 'duration_minutes' => 0]);
    $this->endpoint = WebhookEndpoint::factory()->create(['tenant_id' => $this->rule->tenant_id]);
});

/** The recorded deliveries, in the order they were created. */
function deliveries()
{
    return WebhookDelivery::withoutGlobalScopes()->orderBy('id')->get();
}

function sentTypes(): array
{
    return deliveries()->map(fn (WebhookDelivery $delivery) => $delivery->event_type->value)->all();
}

it('records alert.triggered with a signed-ready payload and queues it', function () {
    $this->travelTo(atMinute(5));

    recordReadings($this->rule, [4 => 9.4]);

    $delivery = deliveries()->sole();
    $sensor = Sensor::withoutGlobalScopes()->find($this->rule->sensor_id);

    expect($delivery->tenant_id)->toBe($this->rule->tenant_id)
        ->and($delivery->webhook_endpoint_id)->toBe($this->endpoint->id)
        ->and($delivery->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->max_attempts)->toBe(6)
        ->and($delivery->event_id)->toStartWith('evt_')
        ->and(json_decode($delivery->payload, true))->toBe([
            'id' => $delivery->event_id,
            'type' => 'alert.triggered',
            'created_at' => '2026-11-26T10:05:00Z',
            'tenant_id' => $this->rule->tenant_id,
            'data' => [
                'sensor_id' => $sensor->external_id,
                'rule_id' => $this->rule->id,
                'alert_id' => $this->rule->alerts()->withoutGlobalScopes()->sole()->id,
                'value' => 9.4,
                'operator' => '>',
                'threshold' => 8,
                'duration_minutes' => 0,
                'occurred_at' => '2026-11-26T10:04:00Z',
            ],
        ]);

    Queue::assertPushedOn('webhooks', SendWebhook::class, fn (SendWebhook $job) => $job->deliveryId === $delivery->id
        && $job->lockToken === $delivery->lock_token);
});

it('sends an event only when the state changes', function () {
    recordReadings($this->rule, [0 => 9, 1 => 10, 2 => 11]);
    expect(sentTypes())->toBe(['alert.triggered']);

    recordReadings($this->rule, [3 => 7, 4 => 6]);
    expect(sentTypes())->toBe(['alert.triggered', 'alert.resolved']);

    $resolved = json_decode(deliveries()->last()->payload, true)['data'];
    expect($resolved['value'])->toEqual(7)
        ->and($resolved['occurred_at'])->toBe('2026-11-26T10:03:00Z');
});

it('sends nothing more when a late reading only corrects an alert', function () {
    recordReadings($this->rule, [5 => 9, 10 => 7]);

    // An earlier start, and an earlier end of the resolved alert.
    recordReadings($this->rule, [1 => 9, 8 => 7]);

    expect(sentTypes())->toBe(['alert.triggered', 'alert.resolved']);
});

it('sends both events for an episode that is revealed after it ended', function () {
    recordReadings($this->rule, [10 => 7, 5 => 9]);

    expect(sentTypes())->toBe(['alert.triggered', 'alert.resolved'])
        ->and(deliveries()->pluck('event_id')->unique())->toHaveCount(2);
});

it('sends alert.resolved when a rule change ends the alert', function () {
    $owner = User::factory()->owner()->create(['tenant_id' => $this->rule->tenant_id]);
    recordReadings($this->rule, [0 => 9]);

    actingAsTenantUser($owner)->deleteJson(route('api.rules.destroy', $this->rule))->assertNoContent();

    expect(sentTypes())->toBe(['alert.triggered', 'alert.resolved'])
        ->and(json_decode(deliveries()->last()->payload, true)['data']['value'])->toBeNull();
});

it('records one delivery per subscribed, active endpoint of the tenant, with one event ID', function () {
    $second = WebhookEndpoint::factory()->create(['tenant_id' => $this->rule->tenant_id]);
    WebhookEndpoint::factory()->create(['tenant_id' => $this->rule->tenant_id, 'events' => ['sensor.offline']]);
    WebhookEndpoint::factory()->create(['tenant_id' => $this->rule->tenant_id, 'is_active' => false]);
    WebhookEndpoint::factory()->create(['tenant_id' => $this->rule->tenant_id, 'deleted_at' => now()]);
    // Another tenant subscribes to everything.
    WebhookEndpoint::factory()->create();

    recordReadings($this->rule, [0 => 9]);

    expect(deliveries()->pluck('webhook_endpoint_id')->all())->toBe([$this->endpoint->id, $second->id])
        ->and(deliveries()->pluck('event_id')->unique())->toHaveCount(1);
});

it('saves the delivery together with the alert, or neither', function () {
    // The evaluation fails after the alert and its delivery were written.
    $alerts = app(AlertService::class);
    $this->mock(AlertEvaluator::class)->shouldReceive('evaluate')->andReturnUsing(function () use ($alerts) {
        $reading = $this->rule->sensor->readings()->sole();
        $alerts->open($this->rule, $reading->recorded_at, $reading, null);

        expect(DB::table('webhook_deliveries')->count())->toBe(1);

        throw new RuntimeException('boom');
    });

    expect(fn () => recordReadings($this->rule, [0 => 9]))->toThrow(RuntimeException::class);

    $this->assertDatabaseEmpty('alerts');
    $this->assertDatabaseEmpty('webhook_deliveries');
    Queue::assertNothingPushed();
});
