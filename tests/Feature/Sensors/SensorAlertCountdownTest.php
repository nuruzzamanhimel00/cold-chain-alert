<?php

use App\Enums\AlertState;
use App\Models\AlertRule;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AlertRuleService;

beforeEach(function () {
    // Above 8 for 10 minutes.
    $this->rule = AlertRule::factory()->create();
    $this->owner = User::factory()->owner()->create(['tenant_id' => $this->rule->tenant_id]);
});

/**
 * The first rule of the first sensor in the list, as an owner sees it.
 *
 * @return array<string, mixed>
 */
function listedRule(User $owner): array
{
    return actingAsTenantUser($owner)
        ->getJson(route('api.sensors.index'))
        ->assertOk()
        ->json('data.0.alert_rules.0');
}

it('counts down from the first reading of the current breaking run', function () {
    recordReadings($this->rule, [0 => 9, 1 => 5, 2 => 9, 4 => 9]);
    $this->travelTo(atMinute(5));

    expect(listedRule($this->owner))->toBe([
        'id' => $this->rule->id,
        'operator' => '>',
        'threshold' => 8,
        'duration_minutes' => 10,
        'state' => AlertState::Ok->value,
        'seconds_until_alert' => 7 * 60,
    ]);
});

it('shows zero once the time has passed without a further reading', function () {
    recordReadings($this->rule, [0 => 9]);
    $this->travelTo(atMinute(30));

    expect(listedRule($this->owner)['seconds_until_alert'])->toBe(0);
});

it('has no countdown without a pending run', function (array $readings, AlertState $state) {
    recordReadings($this->rule, $readings);
    $this->travelTo(atMinute(15));

    expect(listedRule($this->owner))
        ->seconds_until_alert->toBeNull()
        ->state->toBe($state->value);
})->with([
    'no readings' => [[], AlertState::Ok],
    'newest within the limit' => [[0 => 9, 2 => 8], AlertState::Ok],
    'alert open' => [[0 => 9, 10 => 9], AlertState::Alerting],
    'alert resolved' => [[0 => 9, 10 => 9, 11 => 5], AlertState::Resolved],
]);

it('ignores readings taken before the rule last changed', function () {
    recordReadings($this->rule, [0 => 9]);
    $this->travelTo(atMinute(3));
    Tenant::runAs($this->rule->tenant_id, fn () => app(AlertRuleService::class)->update($this->rule, ['threshold' => 7]));

    expect(listedRule($this->owner)['seconds_until_alert'])->toBeNull();

    recordReadings($this->rule->refresh(), [4 => 9]);
    $this->travelTo(atMinute(5));

    expect(listedRule($this->owner)['seconds_until_alert'])->toBe(9 * 60);
});

it('does not send rules to staff', function () {
    $staff = User::factory()->create(['tenant_id' => $this->rule->tenant_id]);
    recordReadings($this->rule, [0 => 9]);

    actingAsTenantUser($staff)
        ->getJson(route('api.sensors.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonMissingPath('data.0.alert_rules');
});
