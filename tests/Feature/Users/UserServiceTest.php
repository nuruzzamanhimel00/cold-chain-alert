<?php

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Validation\ValidationException;

// The HTTP layer already stops owners from demoting or deleting themselves.
// These cases cover an actor who lost ownership while their request was running.

it('refuses to demote the only owner', function () {
    $owner = User::factory()->owner()->create();
    $actor = User::factory()->for($owner->tenant)->create();
    $data = ['name' => $owner->name, 'email' => $owner->email, 'role' => 'staff'];

    expect(fn () => Tenant::runAs($owner->tenant_id, fn () => app(UserService::class)->update($actor, $owner, $data)))
        ->toThrow(ValidationException::class, 'The company needs at least one owner.');

    expect($owner->refresh()->role)->toBe(UserRole::Owner);
});

it('refuses to delete the only owner, even when other tenants have owners', function () {
    $owner = User::factory()->owner()->create();
    User::factory()->owner()->create();

    expect(fn () => Tenant::runAs($owner->tenant_id, fn () => app(UserService::class)->delete($owner)))
        ->toThrow(ValidationException::class, 'The company needs at least one owner.');

    $this->assertModelExists($owner);
});
