<?php

use App\Enums\UserRole;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;

function sensorPayload(array $overrides = []): array
{
    return [
        'sensor_id' => 'fridge-01',
        'name' => 'Vaccine fridge',
        'location' => 'Main store',
        'offline_after_minutes' => 15,
        ...$overrides,
    ];
}

describe('access', function () {
    it('returns 401 without authentication', function () {
        $this->getJson(route('api.sensors.index'))->assertUnauthorized();
    });

    it('lets staff view sensors', function () {
        $staff = User::factory()->create();
        $sensor = Sensor::factory()->for($staff->tenant)->create();

        actingAsTenantUser($staff)
            ->getJson(route('api.sensors.index'))
            ->assertOk()
            ->assertJsonPath('data.0.sensor_id', $sensor->external_id);

        $this->getJson(route('api.sensors.show', $sensor))
            ->assertOk()
            ->assertJsonPath('data.name', $sensor->name);
    });

    it('returns 403 when staff try to manage sensors', function (string $method, string $route, bool $targetsSensor) {
        $staff = User::factory()->create();
        $sensor = Sensor::factory()->for($staff->tenant)->create(['name' => 'Untouched']);

        actingAsTenantUser($staff)
            ->{$method}(route($route, $targetsSensor ? $sensor : []), sensorPayload())
            ->assertForbidden();

        $this->assertDatabaseCount('sensors', 1);
        $this->assertDatabaseHas('sensors', ['name' => 'Untouched', 'deleted_at' => null]);
    })->with([
        'create' => ['postJson', 'api.sensors.store', false],
        'update' => ['putJson', 'api.sensors.update', true],
        'delete' => ['deleteJson', 'api.sensors.destroy', true],
    ]);

    it('returns 404 for a sensor of another tenant', function (UserRole $role, string $method, string $route) {
        $actor = User::factory()->create(['role' => $role]);
        $foreign = Sensor::factory()->create(['name' => 'Foreign']);

        actingAsTenantUser($actor)
            ->{$method}(route($route, $foreign), sensorPayload())
            ->assertNotFound()
            ->assertJsonPath('message', 'Resource not found.');

        $this->assertDatabaseHas('sensors', ['id' => $foreign->id, 'name' => 'Foreign', 'deleted_at' => null]);
    })->with([
        'owner' => UserRole::Owner,
        'staff' => UserRole::Staff,
    ])->with([
        'show' => ['getJson', 'api.sensors.show'],
        'update' => ['putJson', 'api.sensors.update'],
        'delete' => ['deleteJson', 'api.sensors.destroy'],
    ]);
});

describe('listing', function () {
    it('returns only the current tenant sensors, ordered by name and paginated', function () {
        $owner = User::factory()->owner()->create();
        Sensor::factory()->for($owner->tenant)->create(['name' => 'Aisle fridge']);
        Sensor::factory()->count(16)->for($owner->tenant)->create(['name' => 'Cold room']);
        Sensor::factory()->count(3)->create(['name' => 'Aaa foreign']);

        actingAsTenantUser($owner)
            ->getJson(route('api.sensors.index'))
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 17)
            ->assertJsonPath('data.0.name', 'Aisle fridge');

        $this->getJson(route('api.sensors.index', ['page' => 2]))->assertJsonCount(2, 'data');
    });
});

describe('creating', function () {
    it('creates a sensor in the current tenant with the default unit', function () {
        $owner = User::factory()->owner()->create();

        actingAsTenantUser($owner)
            ->postJson(route('api.sensors.store'), sensorPayload([
                'tenant_id' => Tenant::factory()->create()->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.sensor_id', 'fridge-01')
            ->assertJsonPath('data.unit', '°C');

        $this->assertDatabaseHas('sensors', [
            'tenant_id' => $owner->tenant_id,
            'external_id' => 'fridge-01',
            'location' => 'Main store',
            'offline_after_minutes' => 15,
        ]);
    });

    it('requires a sensor ID, name, location and offline limit', function () {
        actingAsTenantUser(User::factory()->owner()->create())
            ->postJson(route('api.sensors.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sensor_id', 'name', 'location', 'offline_after_minutes']);
    });

    it('rejects invalid input', function (string $field, mixed $value) {
        actingAsTenantUser(User::factory()->owner()->create())
            ->postJson(route('api.sensors.store'), sensorPayload([$field => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseEmpty('sensors');
    })->with([
        'sensor ID with spaces' => ['sensor_id', 'fridge 01'],
        'sensor ID too long' => ['sensor_id', str_repeat('a', 101)],
        'unit too long' => ['unit', str_repeat('a', 21)],
        'zero offline limit' => ['offline_after_minutes', 0],
        'offline limit over a week' => ['offline_after_minutes', 10081],
        'fractional offline limit' => ['offline_after_minutes', 1.5],
    ]);

    it('rejects a sensor ID the tenant already uses', function () {
        $owner = User::factory()->owner()->create();
        Sensor::factory()->for($owner->tenant)->create(['external_id' => 'fridge-01']);

        actingAsTenantUser($owner)
            ->postJson(route('api.sensors.store'), sensorPayload())
            ->assertUnprocessable()
            ->assertJsonPath('errors.sensor_id.0', 'This sensor ID is already used, possibly by a deleted sensor.');
    });

    it('allows a sensor ID that only another tenant uses', function () {
        Sensor::factory()->create(['external_id' => 'fridge-01']);

        actingAsTenantUser(User::factory()->owner()->create())
            ->postJson(route('api.sensors.store'), sensorPayload())
            ->assertCreated();
    });
});

describe('updating', function () {
    it('updates a sensor that keeps its own sensor ID', function () {
        $owner = User::factory()->owner()->create();
        $sensor = Sensor::factory()->for($owner->tenant)->create(['external_id' => 'fridge-01']);

        actingAsTenantUser($owner)
            ->putJson(route('api.sensors.update', $sensor), sensorPayload(['name' => 'Renamed', 'unit' => '°F']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.unit', '°F');

        $this->assertDatabaseHas('sensors', ['id' => $sensor->id, 'name' => 'Renamed', 'unit' => '°F']);
    });

    it('rejects the sensor ID of another sensor', function () {
        $owner = User::factory()->owner()->create();
        Sensor::factory()->for($owner->tenant)->create(['external_id' => 'fridge-01']);
        $sensor = Sensor::factory()->for($owner->tenant)->create(['external_id' => 'fridge-02']);

        actingAsTenantUser($owner)
            ->putJson(route('api.sensors.update', $sensor), sensorPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sensor_id');
    });
});

describe('deleting', function () {
    it('soft deletes a sensor and keeps its sensor ID reserved', function () {
        $owner = User::factory()->owner()->create();
        $sensor = Sensor::factory()->for($owner->tenant)->create(['external_id' => 'fridge-01']);

        actingAsTenantUser($owner)
            ->deleteJson(route('api.sensors.destroy', $sensor))
            ->assertNoContent();

        $this->assertSoftDeleted($sensor);
        $this->getJson(route('api.sensors.index'))->assertJsonPath('meta.total', 0);
        $this->getJson(route('api.sensors.show', $sensor))->assertNotFound();
        $this->postJson(route('api.sensors.store'), sensorPayload())->assertJsonValidationErrors('sensor_id');
    });
});
