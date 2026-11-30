<?php

use App\Models\Sensor;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->freezeSecond();
    $this->user = User::factory()->create();
});

it('shows a sensor that never reported as offline', function () {
    Sensor::factory()->for($this->user->tenant)->create();

    actingAsTenantUser($this->user)
        ->getJson(route('api.sensors.index'))
        ->assertJsonPath('data.0.status', 'offline')
        ->assertJsonPath('data.0.latest_reading', null);
});

it('shows the latest reading and whether the sensor is within its offline limit', function (int $secondsAgo, string $status) {
    $sensor = Sensor::factory()->for($this->user->tenant)->create(['offline_after_minutes' => 15]);
    $recordedAt = now()->subSeconds($secondsAgo);
    $sensor->forceFill(['last_reading_at' => $recordedAt, 'last_reading_value' => 4.5])->save();

    actingAsTenantUser($this->user)
        ->getJson(route('api.sensors.show', $sensor))
        ->assertJsonPath('data.status', $status)
        ->assertJsonPath('data.latest_reading', [
            'value' => 4.5,
            'recorded_at' => $recordedAt->toIso8601ZuluString(),
        ]);
})->with([
    'just now' => [0, 'online'],
    'one second inside the limit' => [899, 'online'],
    'at the limit' => [900, 'offline'],
    'long ago' => [86400, 'offline'],
]);

it('uses the same number of queries for any number of sensors', function () {
    actingAsTenantUser($this->user);
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(route('api.sensors.index'))->assertOk();

        return count(DB::getQueryLog());
    };

    Sensor::factory()->for($this->user->tenant)->create(['last_reading_at' => now(), 'last_reading_value' => 1]);
    $withOne = $countQueries();

    Sensor::factory()->count(9)->for($this->user->tenant)->create();

    expect($countQueries())->toBe($withOne);
});

it('does not let the API set the latest reading', function () {
    actingAsTenantUser(User::factory()->owner()->create())
        ->postJson(route('api.sensors.store'), [
            'sensor_id' => 'fridge-01',
            'name' => 'Vaccine fridge',
            'location' => 'Main store',
            'offline_after_minutes' => 15,
            'last_reading_at' => now()->toIso8601ZuluString(),
            'last_reading_value' => 5,
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'offline')
        ->assertJsonPath('data.latest_reading', null);
});
