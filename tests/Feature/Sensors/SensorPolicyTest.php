<?php

use App\Enums\UserRole;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('every role views sensors but only owners manage them', function (UserRole $role, bool $manages) {
    $user = User::factory()->create(['role' => $role]);
    $sensor = Sensor::factory()->for($user->tenant)->create();
    $gate = Gate::forUser($user);

    expect([
        'viewAny' => $gate->allows('viewAny', Sensor::class),
        'view' => $gate->allows('view', $sensor),
        'create' => $gate->allows('create', Sensor::class),
        'update' => $gate->allows('update', $sensor),
        'delete' => $gate->allows('delete', $sensor),
        'generate API key' => $gate->allows('generateSensorApiKey', Tenant::class),
    ])->toBe([
        'viewAny' => true,
        'view' => true,
        'create' => $manages,
        'update' => $manages,
        'delete' => $manages,
        'generate API key' => $manages,
    ]);
})->with([
    'owner' => [UserRole::Owner, true],
    'staff' => [UserRole::Staff, false],
]);

test('sensors of another tenant are denied as not found', function (string $ability) {
    $owner = User::factory()->owner()->create();
    $foreign = Sensor::factory()->create();

    expect(Gate::forUser($owner)->inspect($ability, $foreign)->status())->toBe(404);
})->with(['view', 'update', 'delete']);
