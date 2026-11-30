<?php

use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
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
 * A sensor whose tenant sends readings with the given API key.
 */
function sensorWithApiKey(string $key = 'sk_test', string $sensorId = 'fridge-01'): Sensor
{
    return Sensor::factory()
        ->for(Tenant::factory()->withSensorApiKey($key))
        ->create(['external_id' => $sensorId]);
}
