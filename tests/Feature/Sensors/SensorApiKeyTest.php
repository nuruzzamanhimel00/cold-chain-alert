<?php

use App\Models\Tenant;
use App\Models\User;

it('shows a new key once and stores only its hash', function () {
    $owner = User::factory()->owner()->create();

    $key = actingAsTenantUser($owner)
        ->postJson(route('api.sensor-api-key.store'))
        ->assertCreated()
        ->json('data.api_key');

    expect($key)->toStartWith('sk_')->toHaveLength(51)
        ->and($owner->tenant->refresh()->sensor_api_key_hash)->toBe(hash('sha256', $key))
        ->and($owner->tenant->toArray())->not->toHaveKey('sensor_api_key_hash');

    $this->assertDatabaseMissing('tenants', ['sensor_api_key_hash' => $key]);
});

it('replaces the previous key', function () {
    $owner = User::factory()->owner()->create();
    actingAsTenantUser($owner);

    $first = $this->postJson(route('api.sensor-api-key.store'))->json('data.api_key');
    $second = $this->postJson(route('api.sensor-api-key.store'))->json('data.api_key');

    expect($second)->not->toBe($first)
        ->and($owner->tenant->refresh()->sensor_api_key_hash)->toBe(hash('sha256', $second));
});

it('changes the key of the current tenant only', function () {
    $other = Tenant::factory()->create();

    actingAsTenantUser(User::factory()->owner()->create())
        ->postJson(route('api.sensor-api-key.store'))
        ->assertCreated();

    expect($other->refresh()->sensor_api_key_hash)->toBeNull();
});

it('returns 403 to staff', function () {
    $staff = User::factory()->create();

    actingAsTenantUser($staff)
        ->postJson(route('api.sensor-api-key.store'))
        ->assertForbidden();

    expect($staff->tenant->refresh()->sensor_api_key_hash)->toBeNull();
});
