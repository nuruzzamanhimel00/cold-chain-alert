<?php

use App\Enums\WebhookEvent;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\ReadingService;
use App\Services\WebhookPublisher;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->travelTo(atMinute(0));
});

/** A sensor added now, with a limit of 15 minutes, and an endpoint for its tenant. */
function watchedSensor(array $attributes = []): Sensor
{
    $sensor = Sensor::factory()->create(['offline_after_minutes' => 15, ...$attributes]);
    WebhookEndpoint::factory()->create(['tenant_id' => $sensor->tenant_id]);

    return $sensor;
}

/** The sensor sends a reading taken at the given minute, processed now. */
function readingAt(Sensor $sensor, int $minute): void
{
    Tenant::runAs($sensor->tenant_id, fn () => app(ReadingService::class)->record($sensor->id, 4, atMinute($minute)));
}

/** Move to the given minute and run the scheduled detection. */
function detectAt(int $minute): void
{
    test()->travelTo(atMinute($minute));
    test()->artisan('sensors:detect-offline')->assertSuccessful();
}

/** The recorded sensor.offline events, decoded. */
function offlineEvents(): array
{
    return WebhookDelivery::withoutGlobalScopes()
        ->where('event_type', WebhookEvent::SensorOffline)
        ->orderBy('id')
        ->get()
        ->map(fn (WebhookDelivery $delivery) => json_decode($delivery->payload, true))
        ->all();
}

it('reports a sensor that sent no reading within its limit', function () {
    $sensor = watchedSensor(['external_id' => 'fridge-01']);
    readingAt($sensor, 0);

    detectAt(14);
    expect(offlineEvents())->toBe([])
        ->and($sensor->refresh()->offline_since)->toBeNull();

    detectAt(16);

    $events = offlineEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0]['type'])->toBe('sensor.offline')
        ->and($events[0]['tenant_id'])->toBe($sensor->tenant_id)
        ->and($events[0]['data'])->toBe([
            'sensor_id' => 'fridge-01',
            'offline_after_minutes' => 15,
            'last_reading_at' => '2026-11-26T10:00:00Z',
            'occurred_at' => '2026-11-26T10:15:00Z',
        ])
        ->and($sensor->refresh()->offline_since->equalTo(atMinute(15)))->toBeTrue();
});

it('treats the limit itself as offline, like the sensor list', function () {
    $sensor = watchedSensor();
    readingAt($sensor, 0);

    detectAt(15);

    expect(offlineEvents())->toHaveCount(1)
        ->and($sensor->refresh()->isOnline())->toBeFalse();
});

it('counts a sensor that never reported from the time it was added', function () {
    watchedSensor();

    detectAt(14);
    expect(offlineEvents())->toBe([]);

    detectAt(15);
    expect(offlineEvents())->toHaveCount(1)
        ->and(offlineEvents()[0]['data']['last_reading_at'])->toBeNull();
});

it('reports an outage only once', function () {
    $sensor = watchedSensor();
    readingAt($sensor, 0);

    foreach ([16, 17, 18, 600] as $minute) {
        detectAt($minute);
    }

    expect(offlineEvents())->toHaveCount(1);
});

it('reports a new outage after the sensor came back', function () {
    $sensor = watchedSensor();
    readingAt($sensor, 0);
    detectAt(20);

    $this->travelTo(atMinute(30));
    readingAt($sensor, 30);
    expect($sensor->refresh()->offline_since)->toBeNull();

    detectAt(44);
    expect(offlineEvents())->toHaveCount(1);

    detectAt(45);
    expect(offlineEvents())->toHaveCount(2)
        ->and(offlineEvents()[1]['data']['occurred_at'])->toBe('2026-11-26T10:45:00Z');
});

it('does not end the outage for a reading sent late from the silent period', function () {
    $sensor = watchedSensor();
    readingAt($sensor, 0);
    detectAt(40);

    // Newer than the last one, but already older than the limit.
    readingAt($sensor, 10);

    expect($sensor->refresh()->offline_since)->not->toBeNull()
        ->and($sensor->last_reading_at->equalTo(atMinute(10)))->toBeTrue();

    detectAt(41);
    expect(offlineEvents())->toHaveCount(1);
});

describe('changing the offline limit', function () {
    beforeEach(function () {
        $this->sensor = watchedSensor();
        readingAt($this->sensor, 0);
        $this->owner = User::factory()->owner()->create(['tenant_id' => $this->sensor->tenant_id]);
        $this->change = fn (int $limit) => actingAsTenantUser($this->owner)
            ->putJson(route('api.sensors.update', $this->sensor), [
                'sensor_id' => $this->sensor->external_id,
                'name' => 'Fridge',
                'location' => 'Store',
                'offline_after_minutes' => $limit,
            ])
            ->assertOk();
    });

    it('moves the deadline', function () {
        ($this->change)(60);
        detectAt(30);
        expect(offlineEvents())->toBe([]);

        detectAt(60);
        expect(offlineEvents())->toHaveCount(1);
    });

    it('reports a sensor that a shorter limit makes overdue', function () {
        $this->travelTo(atMinute(5));
        ($this->change)(2);

        detectAt(6);

        expect(offlineEvents())->toHaveCount(1);
    });

    it('does not report an ongoing outage again', function () {
        detectAt(20);
        ($this->change)(30);

        detectAt(31);

        expect(offlineEvents())->toHaveCount(1);
    });
});

it('ignores deleted sensors', function () {
    watchedSensor(['deleted_at' => atMinute(0)]);

    detectAt(60);

    expect(offlineEvents())->toBe([]);
});

it('notifies each tenant of its own sensors only', function () {
    $first = watchedSensor();
    $second = watchedSensor();

    detectAt(15);

    $deliveries = WebhookDelivery::withoutGlobalScopes()->with(['endpoint' => fn ($query) => $query->withoutGlobalScopes()])->get();

    expect($deliveries->pluck('tenant_id')->sort()->values()->all())->toBe([$first->tenant_id, $second->tenant_id])
        ->and($deliveries->every(fn (WebhookDelivery $delivery) => $delivery->endpoint->tenant_id === $delivery->tenant_id
            && json_decode($delivery->payload, true)['tenant_id'] === $delivery->tenant_id))->toBeTrue()
        ->and(Context::hasHidden('tenant_id'))->toBeFalse();
});

it('records the outage even when no endpoint wants the event', function () {
    $sensor = Sensor::factory()->create(['offline_after_minutes' => 15]);
    WebhookEndpoint::factory()->create(['tenant_id' => $sensor->tenant_id, 'events' => ['alert.triggered']]);

    detectAt(15);

    expect($sensor->refresh()->offline_since)->not->toBeNull();
    $this->assertDatabaseEmpty('webhook_deliveries');
});

it('continues after a failure, and retries that sensor on the next run', function () {
    $failing = watchedSensor();
    $healthy = watchedSensor();
    $publisher = app(WebhookPublisher::class);
    $this->mock(WebhookPublisher::class)->shouldReceive('publish')->andReturnUsing(
        function (WebhookEvent $event, array $data) use ($failing, $publisher): void {
            if (Tenant::currentId() === $failing->tenant_id) {
                throw new RuntimeException('boom');
            }

            $publisher->publish($event, $data);
        },
    );

    detectAt(15);

    // The failed sensor stays unmarked, so its event cannot be lost.
    expect($failing->refresh()->offline_since)->toBeNull()
        ->and($healthy->refresh()->offline_since)->not->toBeNull()
        ->and(offlineEvents())->toHaveCount(1);

    app()->instance(WebhookPublisher::class, $publisher);
    detectAt(16);

    expect($failing->refresh()->offline_since)->not->toBeNull()
        ->and(offlineEvents())->toHaveCount(2);
});

it('runs every minute without overlapping', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'sensors:detect-offline'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(5);
});
