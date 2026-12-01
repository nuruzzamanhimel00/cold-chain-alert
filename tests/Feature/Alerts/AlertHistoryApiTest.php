<?php

use App\Enums\UserRole;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\GeneralSetting;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** An alert of the tenant that started at the given time. */
function alertFor(Tenant $tenant, string $startedAt, array $sensor = [], bool $resolved = false): Alert
{
    $factory = Alert::factory()->for(
        AlertRule::factory()->for(Sensor::factory()->for($tenant)->create($sensor)),
        'rule',
    );

    return ($resolved ? $factory->resolved() : $factory)->create(['started_at' => Carbon::parse($startedAt)->toImmutable()]);
}

it('lists the alert history, newest first, with the sensor', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);
    alertFor($user->tenant, '2026-11-20 08:00:00', resolved: true);
    $newest = alertFor($user->tenant, '2026-11-26 19:05:00', ['external_id' => 'fridge-01', 'name' => 'Vaccine fridge']);

    actingAsTenantUser($user)
        ->getJson(route('api.alerts.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0', [
            'id' => $newest->id,
            'state' => 'ALERTING',
            'started_at' => '2026-11-26T19:05:00Z',
            'triggered_at' => '2026-11-26T19:05:00Z',
            'ended_at' => null,
            'trigger_value' => 9.4,
            'rule_id' => $newest->alert_rule_id,
            'operator' => '>',
            'threshold' => 8,
            'duration_minutes' => 10,
            'sensor' => [
                'id' => $newest->sensor_id,
                'sensor_id' => 'fridge-01',
                'name' => 'Vaccine fridge',
                'unit' => '°C',
            ],
        ])
        ->assertJsonPath('data.1.ended_at', '2026-11-20T08:30:00Z');
})->with([
    'owner' => UserRole::Owner,
    'staff' => UserRole::Staff,
]);

it('keeps showing alerts of a deleted sensor', function () {
    $user = User::factory()->create();
    $alert = alertFor($user->tenant, '2026-11-26 19:05:00');
    $alert->sensor()->withoutGlobalScope('tenant')->firstOrFail()->forceFill(['deleted_at' => now()])->save();

    actingAsTenantUser($user)
        ->getJson(route('api.alerts.index'))
        ->assertJsonPath('data.0.sensor.id', $alert->sensor_id);
});

it('filters the history', function (array $filters, array $expected) {
    $user = User::factory()->create();
    // The days below are UTC days.
    GeneralSetting::factory()->create(['tenant_id' => $user->tenant_id, 'timezone' => 'UTC']);
    alertFor($user->tenant, '2026-11-24 23:59:59', ['external_id' => 'freezer'], resolved: true);
    alertFor($user->tenant, '2026-11-25 00:00:00', ['external_id' => 'fridge'], resolved: true);
    alertFor($user->tenant, '2026-11-26 23:59:59', ['external_id' => 'cellar']);

    $response = actingAsTenantUser($user)->getJson(route('api.alerts.index', $filters))->assertOk();

    expect($response->json('data.*.sensor.sensor_id'))->toBe($expected);
})->with([
    'state alerting' => [['state' => 'ALERTING'], ['cellar']],
    'state resolved' => [['state' => 'RESOLVED'], ['fridge', 'freezer']],
    'sensor' => [['sensor_id' => 'fridge'], ['fridge']],
    'unknown sensor' => [['sensor_id' => 'nothing'], []],
    'from a date' => [['from' => '2026-11-25'], ['cellar', 'fridge']],
    'to a date includes the whole day' => [['to' => '2026-11-26'], ['cellar', 'fridge', 'freezer']],
    'one day' => [['from' => '2026-11-25', 'to' => '2026-11-25'], ['fridge']],
    'between two instants in another time zone' => [
        ['from' => '2026-11-25T06:00:00+06:00', 'to' => '2026-11-27T05:59:58+06:00'],
        ['fridge'],
    ],
    'combined' => [['state' => 'RESOLVED', 'sensor_id' => 'cellar'], []],
    'empty values' => [['state' => '', 'sensor_id' => '', 'from' => '', 'to' => ''], ['cellar', 'fridge', 'freezer']],
]);

it('rejects invalid filters', function (array $filters, string $field) {
    actingAsTenantUser(User::factory()->create())
        ->getJson(route('api.alerts.index', $filters))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'a state alerts cannot have' => [['state' => 'OK'], 'state'],
    'unknown state' => [['state' => 'broken'], 'state'],
    'invalid date' => [['from' => 'soon-ish'], 'from'],
    'range that ends before it starts' => [['from' => '2026-11-26', 'to' => '2026-11-25'], 'to'],
]);

it('never shows alerts of another tenant', function () {
    $user = User::factory()->owner()->create();
    alertFor(Tenant::factory()->create(), '2026-11-26 19:05:00', ['external_id' => 'foreign-fridge']);
    actingAsTenantUser($user);

    $this->getJson(route('api.alerts.index'))->assertJsonPath('meta.total', 0);
    $this->getJson(route('api.alerts.index', ['sensor_id' => 'foreign-fridge']))->assertJsonPath('meta.total', 0);
});

it('paginates and keeps the filters in the page links', function () {
    $user = User::factory()->create();
    $rule = AlertRule::factory()->for(Sensor::factory()->for($user->tenant))->create();
    Alert::factory()->count(17)->for($rule, 'rule')->resolved()
        ->state(new Sequence(fn (Sequence $sequence) => ['started_at' => atMinute($sequence->index * 60)]))
        ->create();

    $response = actingAsTenantUser($user)
        ->getJson(route('api.alerts.index', ['state' => 'RESOLVED']))
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.total', 17);

    expect($response->json('links.next'))->toContain('state=RESOLVED')->toContain('page=2');
});

it('uses the same number of queries for any number of alerts', function () {
    $user = User::factory()->create();
    actingAsTenantUser($user);
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(route('api.alerts.index'))->assertOk();

        return count(DB::getQueryLog());
    };

    alertFor($user->tenant, '2026-11-26 19:05:00');
    $withOne = $countQueries();

    foreach (range(1, 5) as $hour) {
        alertFor($user->tenant, "2026-11-25 0{$hour}:00:00");
    }

    expect($countQueries())->toBe($withOne);
});

it('returns 401 without authentication', function () {
    $this->getJson(route('api.alerts.index'))->assertUnauthorized();
});
