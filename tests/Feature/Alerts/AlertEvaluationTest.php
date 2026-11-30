<?php

use App\Enums\AlertOperator;
use App\Enums\AlertState;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Services\AlertEvaluator;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** A rule "value > 8", alerting after the given number of minutes. */
function ruleAbove8(int $duration = 10): AlertRule
{
    return AlertRule::factory()->create(['threshold' => 8, 'duration_minutes' => $duration]);
}

it('stays OK while readings are within the limit', function () {
    $rule = ruleAbove8(0);

    // A value equal to the threshold does not break the rule.
    recordReadings($rule, [0 => 5, 5 => 8]);

    expect(alertTimes($rule))->toBe([])
        ->and($rule->refresh()->state)->toBe(AlertState::Ok);
});

it('alerts on the first bad reading when the duration is 0', function () {
    $rule = ruleAbove8(0);

    recordReadings($rule, [3 => 9.4]);

    expect(alertTimes($rule))->toBe([[3, 3, null]])
        ->and($rule->refresh()->state)->toBe(AlertState::Alerting);
    $this->assertDatabaseHas('alerts', [
        'tenant_id' => $rule->tenant_id,
        'sensor_id' => $rule->sensor_id,
        'state' => 'ALERTING',
        'trigger_value' => 9.4,
        'threshold' => 8,
        'operator' => '>',
    ]);
});

it('alerts below the threshold for a "<" rule', function () {
    $rule = AlertRule::factory()->create([
        'operator' => AlertOperator::Below,
        'threshold' => 2,
        'duration_minutes' => 0,
    ]);

    recordReadings($rule, [0 => 2, 1 => 1.9, 2 => 2]);

    expect(alertTimes($rule))->toBe([[1, 1, 2]]);
});

it('compares the value as it is stored', function () {
    $rule = ruleAbove8(0);

    recordReadings($rule, [0 => 8.0004]);
    expect(alertTimes($rule))->toBe([]);

    recordReadings($rule, [1 => 8.001]);
    expect(alertTimes($rule))->toBe([[1, 1, null]]);
});

describe('duration', function () {
    it('alerts once the rule has been broken for the full duration', function () {
        $rule = ruleAbove8();

        recordReadings($rule, [0 => 8.5, 9 => 9]);
        expect(alertTimes($rule))->toBe([])
            ->and($rule->refresh()->state)->toBe(AlertState::Ok);

        recordReadings($rule, [10 => 9.4]);

        expect(alertTimes($rule))->toBe([[0, 10, null]])
            ->and($rule->refresh()->state)->toBe(AlertState::Alerting);
        $this->assertDatabaseHas('alerts', ['trigger_value' => 9.4]);
    });

    it('triggers on the first reading past the duration', function () {
        $rule = ruleAbove8();

        recordReadings($rule, [0 => 9, 25 => 9]);

        expect(alertTimes($rule))->toBe([[0, 25, null]]);
    });

    it('starts counting again after a good reading', function () {
        $rule = ruleAbove8();

        recordReadings($rule, [0 => 9, 5 => 7, 10 => 9, 19 => 9]);
        expect(alertTimes($rule))->toBe([]);

        recordReadings($rule, [20 => 9]);
        expect(alertTimes($rule))->toBe([[10, 20, null]]);
    });
});

describe('state changes', function () {
    it('does not alert again while already alerting', function () {
        $rule = ruleAbove8();

        recordReadings($rule, [0 => 9, 10 => 9.4, 15 => 12, 60 => 13]);

        expect(alertTimes($rule))->toBe([[0, 10, null]]);
        $this->assertDatabaseHas('alerts', ['trigger_value' => 9.4]);
    });

    it('resolves on the first reading back within the limit', function () {
        $rule = ruleAbove8();

        recordReadings($rule, [0 => 9, 10 => 9, 20 => 7, 25 => 6]);

        expect(alertTimes($rule))->toBe([[0, 10, 20]])
            ->and($rule->refresh()->state)->toBe(AlertState::Resolved);
    });

    it('raises a new alert for a new episode', function () {
        $rule = ruleAbove8();

        recordReadings($rule, [0 => 9, 10 => 9, 20 => 7, 30 => 9, 40 => 9]);

        expect(alertTimes($rule))->toBe([[0, 10, 20], [30, 40, null]])
            ->and($rule->refresh()->state)->toBe(AlertState::Alerting);
    });

    it('is not changed by a duplicate reading', function () {
        $rule = ruleAbove8();
        recordReadings($rule, [0 => 9, 10 => 9]);

        // Same timestamp, now within the limit.
        recordReadings($rule, [10 => 5]);

        expect(alertTimes($rule))->toBe([[0, 10, null]]);
        $this->assertDatabaseCount('sensor_readings', 2);
    });
});

describe('late readings', function () {
    it('applies them by their timestamp', function (array $readings, array $expected, AlertState $state) {
        $rule = ruleAbove8();

        recordReadings($rule, $readings);

        expect(alertTimes($rule))->toBe($expected)
            ->and($rule->refresh()->state)->toBe($state);
    })->with([
        'an earlier reading completes the duration' => [
            [10 => 9, 0 => 9],
            [[0, 10, null]],
            AlertState::Alerting,
        ],
        'an earlier bad reading moves the start back without a second alert' => [
            [5 => 9, 15 => 9, 0 => 9],
            [[0, 15, null]],
            AlertState::Alerting,
        ],
        'an episode that already ended is recorded as resolved' => [
            [20 => 7, 0 => 9, 10 => 9],
            [[0, 10, 20]],
            AlertState::Resolved,
        ],
        'an old good reading leaves a later open alert alone' => [
            [10 => 9, 20 => 9, 5 => 7],
            [[10, 20, null]],
            AlertState::Alerting,
        ],
        'an earlier good reading moves the end of a resolved alert' => [
            [0 => 9, 10 => 9, 30 => 7, 20 => 7],
            [[0, 10, 20]],
            AlertState::Resolved,
        ],
        'a good reading after the trigger resolves; the rest is too short to alert' => [
            [0 => 9, 10 => 9, 30 => 9, 20 => 7],
            [[0, 10, 20]],
            AlertState::Resolved,
        ],
        'the rest of a split episode alerts when it lasts long enough' => [
            [0 => 9, 10 => 9, 30 => 9, 20 => 7, 40 => 9],
            [[0, 10, 20], [30, 40, null]],
            AlertState::Alerting,
        ],
        'both sides of a split episode lasted the duration' => [
            [0 => 9, 10 => 9, 25 => 9, 40 => 9, 20 => 7],
            [[0, 10, 20], [25, 40, null]],
            AlertState::Alerting,
        ],
        'a sent alert is kept when the episode turns out shorter' => [
            [0 => 9, 15 => 9, 7 => 7],
            [[15, 15, null]],
            AlertState::Alerting,
        ],
        'the part before a late good reading lasted the duration too' => [
            [0 => 9, 15 => 9, 11 => 9, 12 => 7],
            [[0, 11, 12], [15, 15, null]],
            AlertState::Alerting,
        ],
        'bad readings inside a resolved episode change nothing' => [
            [0 => 9, 10 => 9, 20 => 7, 5 => 12, 15 => 12],
            [[0, 10, 20]],
            AlertState::Resolved,
        ],
    ]);

    it('records a late single bad reading with duration 0', function () {
        $rule = ruleAbove8(0);

        recordReadings($rule, [10 => 7, 5 => 9]);

        expect(alertTimes($rule))->toBe([[5, 5, 10]]);
    });

    /*
     * Random histories in random order. Whatever the order, every episode that
     * lasted the duration has exactly one alert, and no alert disagrees with the
     * readings about when its episode started and ended.
     */
    it('ends with the same episodes whatever the arrival order', function (int $seed) {
        $random = new Randomizer(new Mt19937($seed));
        $minutes = array_slice($random->shuffleArray(range(0, 90, 3)), 0, 14);

        $readings = [];
        foreach ($minutes as $minute) {
            $readings[$minute] = $random->getInt(1, 10) <= 7 ? 9 : 7;
        }

        $rule = ruleAbove8();
        recordReadings($rule, $readings);

        // The episodes as read from the complete history, in time order.
        ksort($readings);
        $episodes = [];
        $start = $last = null;
        foreach ($readings as $minute => $value) {
            if ($value > 8) {
                $start ??= $minute;
                $last = $minute;
            } elseif ($start !== null) {
                $episodes[] = ['times' => [$start, $minute], 'lasted' => $last - $start >= 10];
                $start = null;
            }
        }
        if ($start !== null) {
            $episodes[] = ['times' => [$start, null], 'lasted' => $last - $start >= 10];
        }

        $alerts = array_map(fn (array $times) => [$times[0], $times[2]], alertTimes($rule));
        $all = array_column($episodes, 'times');
        $required = array_column(array_filter($episodes, fn (array $episode) => $episode['lasted']), 'times');

        foreach ($required as $times) {
            expect($alerts)->toContain($times);
        }
        foreach ($alerts as $times) {
            expect($all)->toContain($times);
        }
        expect($alerts)->toHaveCount(count(array_unique($alerts, SORT_REGULAR)))
            ->and(Alert::withoutGlobalScopes()->where('state', 'ALERTING')->count())->toBeLessThanOrEqual(1);
    })->with(range(1, 60));
});

describe('which rules apply', function () {
    it('evaluates every rule of the sensor on its own', function () {
        $low = ruleAbove8(0);
        $high = AlertRule::factory()->create([
            'sensor_id' => $low->sensor_id,
            'threshold' => 12,
            'duration_minutes' => 0,
        ]);

        recordReadings($low, [0 => 10]);

        expect(alertTimes($low))->toBe([[0, 0, null]])
            ->and(alertTimes($high))->toBe([]);
    });

    it('ignores rules of other sensors, including those of other tenants', function () {
        $rule = ruleAbove8(0);
        $sibling = AlertRule::factory()
            ->for(Sensor::factory()->state(['tenant_id' => $rule->tenant_id]))
            ->create(['duration_minutes' => 0]);
        $foreign = ruleAbove8(0);

        recordReadings($rule, [0 => 20]);

        expect(alertTimes($sibling))->toBe([])
            ->and(alertTimes($foreign))->toBe([]);
        $this->assertDatabaseCount('alerts', 1);
    });
});

it('raises the alert for a reading received over the API', function () {
    $sensor = sensorWithApiKey();
    $rule = AlertRule::factory()->for($sensor)->create(['duration_minutes' => 0]);

    $this->postJson(route('api.readings.store'), [
        'sensor_id' => 'fridge-01',
        'value' => 9.2,
        'timestamp' => now()->toIso8601ZuluString(),
    ], ['X-API-Key' => 'sk_test'])->assertAccepted();

    $this->assertDatabaseHas('alerts', ['tenant_id' => $sensor->tenant_id, 'alert_rule_id' => $rule->id]);
});

it('stores nothing when evaluation fails, so a retry cannot lose the alert', function () {
    $rule = ruleAbove8(0);
    $this->mock(AlertEvaluator::class)->shouldReceive('evaluate')->andThrow(new RuntimeException('boom'));

    expect(fn () => recordReadings($rule, [0 => 9]))->toThrow(RuntimeException::class);

    $this->assertDatabaseEmpty('sensor_readings');
    expect($rule->sensor()->withoutGlobalScopes()->first()->last_reading_at)->toBeNull();
});
