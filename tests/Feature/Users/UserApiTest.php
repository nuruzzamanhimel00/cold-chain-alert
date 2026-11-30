<?php

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function userPayload(array $overrides = []): array
{
    return [
        'name' => 'Nadia Rahman',
        'email' => 'nadia@pharmacy.test',
        'role' => 'staff',
        'password' => 'secret-password',
        ...$overrides,
    ];
}

dataset('user endpoints', [
    'list' => ['getJson', 'api.users.index', false],
    'create' => ['postJson', 'api.users.store', false],
    'show' => ['getJson', 'api.users.show', true],
    'update' => ['putJson', 'api.users.update', true],
    'delete' => ['deleteJson', 'api.users.destroy', true],
]);

describe('access', function () {
    it('returns 401 without authentication', function () {
        $this->getJson(route('api.users.index'))->assertUnauthorized();
    });

    it('returns 403 to staff', function (string $method, string $route, bool $targetsUser) {
        $staff = User::factory()->create();
        $colleague = User::factory()->for($staff->tenant)->create();

        actingAsTenantUser($staff)
            ->{$method}(route($route, $targetsUser ? $colleague : []))
            ->assertForbidden();

        $this->assertDatabaseCount('users', 2);
    })->with('user endpoints');

    it('returns 404 for a user of another tenant', function (UserRole $role, string $method) {
        $actor = User::factory()->create(['role' => $role]);
        $outsider = User::factory()->create(['name' => 'Outsider']);
        $route = ['getJson' => 'api.users.show', 'putJson' => 'api.users.update', 'deleteJson' => 'api.users.destroy'][$method];

        actingAsTenantUser($actor)
            ->{$method}(route($route, $outsider), userPayload())
            ->assertNotFound()
            ->assertJsonPath('message', 'Resource not found.');

        expect($outsider->refresh()->name)->toBe('Outsider');
    })->with([
        'owner' => UserRole::Owner,
        'staff' => UserRole::Staff,
    ])->with(['getJson', 'putJson', 'deleteJson']);

    it('returns 404 for a non-numeric user ID', function () {
        $owner = User::factory()->owner()->create();

        actingAsTenantUser($owner)
            ->getJson("api/users/{$owner->id}abc")
            ->assertNotFound();
    });

    it('shows the users page to owners only', function () {
        $this->actingAs(User::factory()->owner()->create())
            ->get(route('users'))
            ->assertInertia(fn (Assert $page) => $page->component('users/index'));

        $this->actingAs(User::factory()->create())
            ->get(route('users'))
            ->assertForbidden();
    });
});

describe('listing', function () {
    it('returns only the current tenant users, paginated', function () {
        $owner = User::factory()->owner()->create(['name' => 'Aaron']);
        User::factory()->count(16)->for($owner->tenant)->create(['name' => 'Member']);
        User::factory()->count(3)->create(['name' => 'Aaa Outsider']);

        actingAsTenantUser($owner)
            ->getJson(route('api.users.index'))
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 17)
            ->assertJsonPath('data.0.name', 'Aaron')
            ->assertJsonMissingPath('data.0.password');

        $this->getJson(route('api.users.index', ['page' => 2]))->assertJsonCount(2, 'data');
    });
});

describe('creating', function () {
    it('creates a user in the current tenant', function () {
        $owner = User::factory()->owner()->create();

        actingAsTenantUser($owner)
            ->postJson(route('api.users.store'), userPayload([
                'role' => 'owner',
                'tenant_id' => Tenant::factory()->create()->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.role', 'owner')
            ->assertJsonPath('data.tenant_id', $owner->tenant_id)
            ->assertJsonMissingPath('data.password');

        $user = User::firstWhere('email', 'nadia@pharmacy.test');

        expect($user->tenant_id)->toBe($owner->tenant_id)
            ->and(Hash::check('secret-password', $user->password))->toBeTrue();
    });

    it('requires a name, email, role and password', function () {
        actingAsTenantUser(User::factory()->owner()->create())
            ->postJson(route('api.users.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'role', 'password']);
    });

    it('rejects invalid input', function (string $field, string $value) {
        actingAsTenantUser(User::factory()->owner()->create())
            ->postJson(route('api.users.store'), userPayload([$field => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('users', 1);
    })->with([
        'unknown role' => ['role', 'admin'],
        'malformed email' => ['email', 'not-an-email'],
        'short password' => ['password', 'short'],
    ]);

    it('does not reveal that another tenant uses an email address', function () {
        User::factory()->create(['email' => 'nadia@pharmacy.test']);

        actingAsTenantUser(User::factory()->owner()->create())
            ->postJson(route('api.users.store'), userPayload())
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'This email address cannot be used.');
    });
});

describe('updating', function () {
    it('updates a user and keeps the password when none is given', function () {
        $owner = User::factory()->owner()->create();
        $user = User::factory()->for($owner->tenant)->create();
        $password = $user->password;

        actingAsTenantUser($owner)
            ->putJson(route('api.users.update', $user), userPayload(['role' => 'owner', 'password' => '']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Nadia Rahman')
            ->assertJsonPath('data.role', 'owner');

        expect($user->refresh()->password)->toBe($password)
            ->and($user->email)->toBe('nadia@pharmacy.test');
    });

    it('changes the password and revokes the user tokens', function () {
        $owner = User::factory()->owner()->create();
        $user = User::factory()->for($owner->tenant)->create();
        $user->createToken('api');

        actingAsTenantUser($owner)
            ->putJson(route('api.users.update', $user), userPayload(['password' => 'a-new-password']))
            ->assertOk();

        expect(Hash::check('a-new-password', $user->refresh()->password))->toBeTrue()
            ->and($user->tokens()->count())->toBe(0);
    });

    it('keeps owners signed in to the web app after they change their own password', function () {
        $owner = User::factory()->owner()->create();
        $this->withHeaders(['Referer' => config('app.url'), 'X-Tenant-ID' => (string) $owner->tenant_id]);
        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password']);
        $this->getJson(route('api.me'))->assertOk();

        $this->putJson(route('api.users.update', $owner), userPayload([
            'email' => $owner->email,
            'role' => 'owner',
            'password' => 'a-new-password',
        ]))->assertOk();

        // Reload the user from the session, as the next real request would.
        $this->app['auth']->forgetGuards();

        $this->getJson(route('api.me'))->assertOk();
    });

    it('lets owners keep their own email while editing themselves', function () {
        $owner = User::factory()->owner()->create();

        actingAsTenantUser($owner)
            ->putJson(route('api.users.update', $owner), userPayload(['email' => $owner->email, 'role' => 'owner']))
            ->assertOk();
    });

    it('does not let owners change their own role', function () {
        $owner = User::factory()->owner()->create();
        User::factory()->owner()->for($owner->tenant)->create();

        actingAsTenantUser($owner)
            ->putJson(route('api.users.update', $owner), userPayload(['email' => $owner->email, 'role' => 'staff']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'You cannot change your own role.');

        expect($owner->refresh()->role)->toBe(UserRole::Owner);
    });
});

describe('deleting', function () {
    it('deletes a user and their tokens', function () {
        $owner = User::factory()->owner()->create();
        $user = User::factory()->for($owner->tenant)->create();
        $user->createToken('api');

        actingAsTenantUser($owner)
            ->deleteJson(route('api.users.destroy', $user))
            ->assertNoContent();

        $this->assertModelMissing($user);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    });

    it('does not let owners delete themselves', function () {
        $owner = User::factory()->owner()->create();

        actingAsTenantUser($owner)
            ->deleteJson(route('api.users.destroy', $owner))
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot delete your own account.');

        $this->assertModelExists($owner);
    });
});
