<?php

use App\Models\User;

it('issues a token that can call the dashboard API', function () {
    $user = User::factory()->owner()->create();

    $response = $this->postJson(route('api.login'), ['email' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.role', 'owner')
        ->assertJsonPath('data.tenant_id', $user->tenant_id)
        ->assertJsonMissingPath('data.password');

    $this->withToken($response->json('token'))
        ->withHeader('X-Tenant-ID', (string) $user->tenant_id)
        ->getJson(route('api.me'))
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.tenant.name', $user->tenant->name);
});

it('returns the same error for a wrong password and an unknown email', function (string $email, string $password) {
    User::factory()->create(['email' => 'owner@pharmacy.test']);

    $this->postJson(route('api.login'), ['email' => $email, 'password' => $password])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', __('auth.failed'));

    $this->assertDatabaseCount('personal_access_tokens', 0);
})->with([
    'wrong password' => ['owner@pharmacy.test', 'wrong-password'],
    'unknown email' => ['nobody@pharmacy.test', 'password'],
]);

it('returns 422 when credentials are missing', function () {
    $this->postJson(route('api.login'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

it('returns 429 after five login attempts in a minute', function () {
    $credentials = ['email' => 'nobody@pharmacy.test', 'password' => 'wrong-password'];

    foreach (range(1, 5) as $attempt) {
        $this->postJson(route('api.login'), $credentials)->assertUnprocessable();
    }

    $this->postJson(route('api.login'), $credentials)
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});

it('returns 401 without a token', function () {
    $this->withHeader('X-Tenant-ID', '1')
        ->getJson(route('api.me'))
        ->assertUnauthorized();
});

it('returns 401 for an expired token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('api')->plainTextToken;

    $this->travel(8)->days();

    $this->withToken($token)
        ->withHeader('X-Tenant-ID', (string) $user->tenant_id)
        ->getJson(route('api.me'))
        ->assertUnauthorized();
});

it('revokes the token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('api')->plainTextToken;

    $this->withToken($token)->postJson(route('api.logout'))->assertNoContent();

    $this->assertDatabaseCount('personal_access_tokens', 0);

    // The guard caches the user between requests within one test.
    $this->app['auth']->forgetGuards();

    $this->withToken($token)
        ->withHeader('X-Tenant-ID', (string) $user->tenant_id)
        ->getJson(route('api.me'))
        ->assertUnauthorized();
});
