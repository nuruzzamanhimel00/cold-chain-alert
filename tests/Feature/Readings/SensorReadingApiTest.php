<?php

use App\Enums\UserRole;
use App\Models\Sensor;
use App\Models\SensorReading;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\DB;

it('lists the readings of a sensor, newest first', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);
    $sensor = Sensor::factory()->for($user->tenant)->create();
    SensorReading::factory()->for($sensor)->create(['value' => 1.5, 'recorded_at' => '2026-11-26 19:00:00']);
    SensorReading::factory()->for($sensor)->create(['value' => 2.5, 'recorded_at' => '2026-11-26 19:10:00']);
    SensorReading::factory()->for($sensor)->create(['value' => 3.5, 'recorded_at' => '2026-11-26 19:05:00']);
    SensorReading::factory()->for(Sensor::factory()->for($user->tenant))->create();

    actingAsTenantUser($user)
        ->getJson(route('api.sensors.readings.index', $sensor))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.*.value', [2.5, 3.5, 1.5])
        ->assertJsonPath('data.0.recorded_at', '2026-11-26T19:10:00Z');
})->with([
    'owner' => UserRole::Owner,
    'staff' => UserRole::Staff,
]);

it('paginates the readings without counting them', function () {
    $user = User::factory()->create();
    $sensor = Sensor::factory()->for($user->tenant)->create();
    SensorReading::factory()->count(17)->for($sensor)
        ->state(new Sequence(fn (Sequence $sequence) => ['recorded_at' => now()->subMinutes($sequence->index)]))
        ->create();
    actingAsTenantUser($user);

    DB::enableQueryLog();

    $this->getJson(route('api.sensors.readings.index', $sensor))
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonMissingPath('meta.total')
        ->assertJsonPath('links.prev', null);

    expect(collect(DB::getQueryLog())->pluck('query')->implode(' '))->not->toContain('count(');

    $this->getJson(route('api.sensors.readings.index', [$sensor, 'page' => 2]))
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('links.next', null);
});

it('returns 404 for a sensor of another tenant', function () {
    $reading = SensorReading::factory()->create();

    actingAsTenantUser(User::factory()->owner()->create())
        ->getJson(route('api.sensors.readings.index', $reading->sensor_id))
        ->assertNotFound()
        ->assertExactJson(['message' => 'Resource not found.']);
});

it('returns 401 without authentication', function () {
    $this->getJson(route('api.sensors.readings.index', Sensor::factory()->create()))->assertUnauthorized();
});
