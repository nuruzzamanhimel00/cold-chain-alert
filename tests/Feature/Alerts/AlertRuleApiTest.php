<?php

use App\Enums\AlertState;
use App\Enums\UserRole;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;

function rulePayload(array $overrides = []): array
{
    return [
        'operator' => '>',
        'threshold' => 8,
        'duration_minutes' => 10,
        ...$overrides,
    ];
}

/** A rule of a new owner's tenant. */
function ownedRule(array $attributes = []): array
{
    $owner = User::factory()->owner()->create();
    $rule = AlertRule::factory()->for(Sensor::factory()->for($owner->tenant))->create($attributes);

    return [$owner, $rule];
}

describe('access', function () {
    it('returns 401 without authentication', function () {
        $this->getJson(route('api.rules.index', Sensor::factory()->create()))->assertUnauthorized();
    });

    it('returns 403 to staff', function (string $method, string $route, bool $targetsRule) {
        $staff = User::factory()->create();
        $rule = AlertRule::factory()->for(Sensor::factory()->for($staff->tenant))->create();

        actingAsTenantUser($staff)
            ->{$method}(route($route, $targetsRule ? $rule : $rule->sensor_id), rulePayload(['threshold' => 1]))
            ->assertForbidden();

        $this->assertDatabaseCount('alert_rules', 1);
        $this->assertDatabaseHas('alert_rules', ['id' => $rule->id, 'threshold' => 8, 'deleted_at' => null]);
    })->with([
        'list' => ['getJson', 'api.rules.index', false],
        'create' => ['postJson', 'api.rules.store', false],
        'update' => ['putJson', 'api.rules.update', true],
        'delete' => ['deleteJson', 'api.rules.destroy', true],
    ]);

    it('returns 404 for a sensor or rule of another tenant', function (UserRole $role, string $method, string $route, bool $targetsRule) {
        $actor = User::factory()->create(['role' => $role]);
        $foreign = AlertRule::factory()->create();

        actingAsTenantUser($actor)
            ->{$method}(route($route, $targetsRule ? $foreign : $foreign->sensor_id), rulePayload(['threshold' => 1]))
            ->assertNotFound()
            ->assertJsonPath('message', 'Resource not found.');

        $this->assertDatabaseCount('alert_rules', 1);
        $this->assertDatabaseHas('alert_rules', ['id' => $foreign->id, 'threshold' => 8, 'deleted_at' => null]);
    })->with([
        'owner' => UserRole::Owner,
        'staff' => UserRole::Staff,
    ])->with([
        'list' => ['getJson', 'api.rules.index', false],
        'create' => ['postJson', 'api.rules.store', false],
        'update' => ['putJson', 'api.rules.update', true],
        'delete' => ['deleteJson', 'api.rules.destroy', true],
    ]);
});

describe('managing', function () {
    it('lists the rules of one sensor', function () {
        [$owner, $rule] = ownedRule();
        AlertRule::factory()->for(Sensor::factory()->for($owner->tenant))->create();

        actingAsTenantUser($owner)
            ->getJson(route('api.rules.index', $rule->sensor_id))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0', [
                'id' => $rule->id,
                'operator' => '>',
                'threshold' => 8,
                'duration_minutes' => 10,
                'state' => 'OK',
            ]);
    });

    it('creates an OK rule in the current tenant, ignoring protected fields', function () {
        $owner = User::factory()->owner()->create();
        $sensor = Sensor::factory()->for($owner->tenant)->create();

        actingAsTenantUser($owner)
            ->postJson(route('api.rules.store', $sensor), rulePayload([
                'operator' => '<',
                'threshold' => -18.5,
                'duration_minutes' => 0,
                'tenant_id' => Tenant::factory()->create()->id,
                'sensor_id' => Sensor::factory()->create()->id,
                'state' => 'ALERTING',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.state', 'OK')
            ->assertJsonPath('data.threshold', -18.5);

        $this->assertDatabaseHas('alert_rules', [
            'tenant_id' => $owner->tenant_id,
            'sensor_id' => $sensor->id,
            'operator' => '<',
            'duration_minutes' => 0,
            'state' => 'OK',
            'effective_from' => null,
        ]);
    });

    it('rejects invalid input', function (string $field, mixed $value) {
        $owner = User::factory()->owner()->create();
        $sensor = Sensor::factory()->for($owner->tenant)->create();

        actingAsTenantUser($owner)
            ->postJson(route('api.rules.store', $sensor), rulePayload([$field => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseEmpty('alert_rules');
    })->with([
        'missing operator' => ['operator', null],
        'unknown operator' => ['operator', '>='],
        'missing threshold' => ['threshold', null],
        'threshold that is not a number' => ['threshold', 'warm'],
        'threshold with too many decimals' => ['threshold', 8.1234],
        'threshold too large' => ['threshold', 10000000],
        'missing duration' => ['duration_minutes', null],
        'negative duration' => ['duration_minutes', -1],
        'duration over a week' => ['duration_minutes', 10081],
        'fractional duration' => ['duration_minutes', 1.5],
    ]);
});

describe('changing a rule that is alerting', function () {
    beforeEach(function () {
        [$this->owner, $this->rule] = ownedRule(['duration_minutes' => 0]);
        recordReadings($this->rule, [0 => 9]);
        $this->travelTo(atMinute(60));
        actingAsTenantUser($this->owner);
    });

    it('ends the alert when the condition changes', function () {
        $this->putJson(route('api.rules.update', $this->rule), rulePayload(['threshold' => 10, 'duration_minutes' => 0]))
            ->assertOk()
            ->assertJsonPath('data.threshold', 10)
            ->assertJsonPath('data.state', 'RESOLVED');

        expect(alertTimes($this->rule))->toBe([[0, 0, 60]]);
        // The history keeps the condition that was in force.
        $this->assertDatabaseHas('alerts', ['threshold' => 8, 'state' => 'RESOLVED']);
    });

    it('applies the new condition only to readings taken from then on', function () {
        $this->putJson(route('api.rules.update', $this->rule), rulePayload(['threshold' => 10, 'duration_minutes' => 10]))->assertOk();

        // Late readings from before the change, and the first of a new episode.
        recordReadings($this->rule, [40 => 20, 55 => 20, 61 => 20, 70 => 20]);
        expect(alertTimes($this->rule))->toBe([[0, 0, 60]]);

        recordReadings($this->rule, [71 => 20]);
        expect(alertTimes($this->rule))->toBe([[0, 0, 60], [61, 71, null]]);
    });

    it('keeps the alert open when the condition stays the same', function () {
        $this->putJson(route('api.rules.update', $this->rule), rulePayload(['duration_minutes' => 0]))
            ->assertOk()
            ->assertJsonPath('data.state', 'ALERTING');

        expect(alertTimes($this->rule))->toBe([[0, 0, null]])
            ->and($this->rule->refresh()->effective_from)->toBeNull();
    });

    it('ends the alert and keeps the history when the rule is deleted', function () {
        $this->deleteJson(route('api.rules.destroy', $this->rule))->assertNoContent();

        $this->assertSoftDeleted($this->rule);
        expect(alertTimes($this->rule))->toBe([[0, 0, 60]])
            ->and($this->rule->refresh()->state)->toBe(AlertState::Resolved);

        recordReadings($this->rule, [61 => 20]);
        $this->assertDatabaseCount('alerts', 1);

        $this->getJson(route('api.alerts.index'))->assertJsonPath('meta.total', 1);
    });

    it('ends the alert and retires the rules when the sensor is deleted', function () {
        $this->deleteJson(route('api.sensors.destroy', $this->rule->sensor_id))->assertNoContent();

        $this->assertSoftDeleted($this->rule);
        expect(alertTimes($this->rule))->toBe([[0, 0, 60]]);
    });
});

it('never ends an alert before its trigger when the sensor clock is ahead', function () {
    [$owner, $rule] = ownedRule(['duration_minutes' => 0]);
    $this->travelTo(atMinute(0));
    recordReadings($rule, [3 => 9]);

    actingAsTenantUser($owner)->deleteJson(route('api.rules.destroy', $rule))->assertNoContent();

    $alert = $rule->alerts()->withoutGlobalScopes()->firstOrFail();
    expect($alert->ended_at->greaterThan($alert->triggered_at))->toBeTrue();
});
