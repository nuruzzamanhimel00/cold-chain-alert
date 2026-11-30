<?php

use App\Models\Sensor;
use App\Models\Tenant;
use App\Services\ReadingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

/** Record a reading as the sensor's tenant, as the queued job does. */
function recordReading(Sensor $sensor, float $value, string $timestamp): void
{
    Tenant::runAs($sensor->tenant_id, fn () => app(ReadingService::class)->record(
        $sensor->id,
        $value,
        CarbonImmutable::parse($timestamp),
    ));
}

it('stores the reading and updates the latest reading of the sensor', function () {
    $sensor = sensorWithApiKey();

    recordReading($sensor, 9.2, '2026-11-26T19:05:00Z');

    $this->assertDatabaseHas('sensor_readings', [
        'tenant_id' => $sensor->tenant_id,
        'sensor_id' => $sensor->id,
        'value' => 9.2,
        'recorded_at' => '2026-11-26 19:05:00',
    ]);
    expect($sensor->refresh()->last_reading_value)->toBe(9.2)
        ->and($sensor->last_reading_at->toIso8601ZuluString())->toBe('2026-11-26T19:05:00Z');
});

it('ignores a duplicate reading and keeps the first value', function () {
    $sensor = sensorWithApiKey();

    recordReading($sensor, 9.2, '2026-11-26T19:05:00Z');
    recordReading($sensor, 1.5, '2026-11-26T19:05:00Z');

    $this->assertDatabaseCount('sensor_readings', 1);
    $this->assertDatabaseHas('sensor_readings', ['value' => 9.2]);
    expect($sensor->refresh()->last_reading_value)->toBe(9.2);
});

it('stores the same timestamp for different sensors', function () {
    $first = sensorWithApiKey('sk_first');
    $second = sensorWithApiKey('sk_second');

    recordReading($first, 1, '2026-11-26T19:05:00Z');
    recordReading($second, 2, '2026-11-26T19:05:00Z');

    $this->assertDatabaseCount('sensor_readings', 2);
});

it('keeps the newest timestamp as the latest reading when readings arrive out of order', function () {
    $sensor = sensorWithApiKey();

    recordReading($sensor, 9.2, '2026-11-26T19:10:00Z');
    recordReading($sensor, 4.1, '2026-11-26T19:05:00Z');

    $this->assertDatabaseCount('sensor_readings', 2);
    expect($sensor->refresh()->last_reading_value)->toBe(9.2)
        ->and($sensor->last_reading_at->toIso8601ZuluString())->toBe('2026-11-26T19:10:00Z');
});

it('stores nothing for a sensor deleted after the reading was accepted', function () {
    $sensor = sensorWithApiKey();
    Tenant::runAs($sensor->tenant_id, fn () => Sensor::findOrFail($sensor->id)->delete());

    recordReading($sensor, 9.2, '2026-11-26T19:05:00Z');

    $this->assertDatabaseEmpty('sensor_readings');
});

it('stores nothing when the sensor belongs to another tenant than the context', function () {
    $sensor = sensorWithApiKey();

    Tenant::runAs(Tenant::factory()->create()->id, fn () => app(ReadingService::class)->record(
        $sensor->id,
        9.2,
        CarbonImmutable::parse('2026-11-26T19:05:00Z'),
    ));

    $this->assertDatabaseEmpty('sensor_readings');
});

it('carries the tenant from the request to the queue worker', function () {
    config()->set('queue.default', 'database');
    $sensor = sensorWithApiKey();

    $this->postJson(route('api.readings.store'), [
        'sensor_id' => 'fridge-01',
        'value' => 9.2,
        'timestamp' => '2026-11-26T19:05:00Z',
    ], ['X-API-Key' => 'sk_test'])->assertAccepted();

    expect(DB::table('jobs')->pluck('queue')->all())->toBe(['readings'])
        ->and(Context::hasHidden('tenant_id'))->toBeFalse();
    $this->assertDatabaseEmpty('sensor_readings');

    Artisan::call('queue:work', ['--once' => true, '--queue' => 'readings']);

    $this->assertDatabaseHas('sensor_readings', ['tenant_id' => $sensor->tenant_id, 'sensor_id' => $sensor->id]);
    $this->assertDatabaseEmpty('jobs');
    $this->assertDatabaseEmpty('failed_jobs');
});
