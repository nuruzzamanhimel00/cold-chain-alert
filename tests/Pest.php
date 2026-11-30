<?php

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DnsResolver;
use App\Services\ReadingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Authenticate as the user on the dashboard API, including their tenant header.
 */
function actingAsTenantUser(User $user): TestCase
{
    Sanctum::actingAs($user);

    return test()->withHeader('X-Tenant-ID', (string) $user->tenant_id);
}

/**
 * The test time that is the given number of minutes after 10:00.
 */
function atMinute(int $minute): CarbonImmutable
{
    return CarbonImmutable::parse('2026-11-26T10:00:00Z')->addMinutes($minute);
}

/**
 * Process readings of a rule's sensor in the order given, as [minute => value].
 *
 * @param  array<int, int|float>  $readings
 */
function recordReadings(AlertRule $rule, array $readings): void
{
    Tenant::runAs($rule->tenant_id, function () use ($rule, $readings): void {
        foreach ($readings as $minute => $value) {
            app(ReadingService::class)->record($rule->sensor_id, $value, atMinute($minute));
        }
    });
}

/**
 * A rule's alerts, oldest first, as [start, trigger, end] minutes after 10:00.
 *
 * @return list<array{int, int, int|null}>
 */
function alertTimes(AlertRule $rule): array
{
    $minute = fn (CarbonImmutable $time): int => (int) atMinute(0)->diffInMinutes($time);

    return Alert::withoutGlobalScopes()
        ->where('alert_rule_id', $rule->id)
        ->orderBy('started_at')
        ->get()
        ->map(fn (Alert $alert) => [
            $minute($alert->started_at),
            $minute($alert->triggered_at),
            $alert->ended_at === null ? null : $minute($alert->ended_at),
        ])
        ->all();
}

/**
 * Resolve every host name to the given addresses, so tests never use the network.
 *
 * @param  list<string>  ...$answers  one list per lookup; the last repeats
 */
function fakeDns(array ...$answers): void
{
    $answers = $answers === [] ? [['93.184.215.14']] : $answers;

    test()->mock(DnsResolver::class)->shouldReceive('addresses')->andReturnValues($answers);
}

/**
 * A sensor whose tenant sends readings with the given API key.
 */
function sensorWithApiKey(string $key = 'sk_test', string $sensorId = 'fridge-01'): Sensor
{
    return Sensor::factory()
        ->for(Tenant::factory()->withSensorApiKey($key))
        ->create(['external_id' => $sensorId]);
}
