<?php

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('only owners may manage users', function (UserRole $role, bool $allowed) {
    $actor = User::factory()->create(['role' => $role]);
    $colleague = User::factory()->for($actor->tenant)->create();
    $gate = Gate::forUser($actor);

    expect([
        'viewAny' => $gate->allows('viewAny', User::class),
        'create' => $gate->allows('create', User::class),
        'view' => $gate->allows('view', $colleague),
        'update' => $gate->allows('update', $colleague),
        'delete' => $gate->allows('delete', $colleague),
    ])->each->toBe($allowed);
})->with([
    'owner' => [UserRole::Owner, true],
    'staff' => [UserRole::Staff, false],
]);

test('users of another tenant are denied as not found', function (string $ability) {
    $owner = User::factory()->owner()->create();
    $outsider = User::factory()->for(Tenant::factory())->create();

    expect(Gate::forUser($owner)->inspect($ability, $outsider)->status())->toBe(404);
})->with(['view', 'update', 'delete']);

test('owners may update but not delete their own account', function () {
    $owner = User::factory()->owner()->create();

    expect(Gate::forUser($owner)->allows('update', $owner))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('delete', $owner))->toBeFalse();
});
