<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Hash;

it('lets a demo account sign in with the demo password', function (string $email, string $role, string $company) {
    $this->seed(DatabaseSeeder::class);

    $response = $this->postJson(route('api.login'), ['email' => $email, 'password' => '12345678'])
        ->assertOk()
        ->assertJsonPath('data.role', $role);

    $this->withToken($response->json('token'))
        ->withHeader('X-Tenant-ID', (string) $response->json('data.tenant_id'))
        ->getJson(route('api.me'))
        ->assertOk()
        ->assertJsonPath('data.tenant.name', $company);
})->with([
    'pharmacy owner' => ['owner@pharmacy.test', 'owner', 'Demo Pharmacy'],
    'pharmacy staff' => ['staff@pharmacy.test', 'staff', 'Demo Pharmacy'],
    'foods owner' => ['owner@foods.test', 'owner', 'Demo Foods'],
    'foods staff' => ['staff@foods.test', 'staff', 'Demo Foods'],
]);

it('adds nothing when seeded again', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('tenants', 2);
    $this->assertDatabaseCount('users', 4);
    $this->assertDatabaseCount('sensors', 2);
    $this->assertDatabaseCount('alert_rules', 2);
});

it('resets the password and role of an existing demo account only', function () {
    $demo = User::factory()->owner()->create(['name' => 'Rahim', 'email' => 'staff@pharmacy.test']);
    $other = User::factory()->create();
    $tenantId = $demo->tenant_id;

    $this->seed(UserSeeder::class);

    expect($demo->refresh())
        ->name->toBe('Rahim')
        ->role->toBe(UserRole::Staff)
        ->tenant_id->toBe($tenantId)
        ->and(Hash::check('12345678', $demo->password))->toBeTrue()
        ->and(Hash::check('password', $other->refresh()->password))->toBeTrue();
});

it('seeds nothing in production', function (string $seeder) {
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--class' => $seeder, '--force' => true])->assertSuccessful();

    $this->assertDatabaseCount('tenants', 0);
    $this->assertDatabaseCount('users', 0);
})->with([DatabaseSeeder::class, UserSeeder::class]);
