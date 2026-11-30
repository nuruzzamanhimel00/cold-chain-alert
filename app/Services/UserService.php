<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserService
{
    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(): LengthAwarePaginator
    {
        return User::inCurrentTenant()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate();
    }

    /**
     * Create a user in the current tenant.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        $user = new User(Arr::only($data, ['name', 'email', 'password']));
        $user->tenant_id = Tenant::currentId();
        $user->role = UserRole::from($data['role']);
        $user->save();

        return $user;
    }

    /**
     * Update a user. A new password signs the user out of the API.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(User $actor, User $user, array $data): User
    {
        $role = UserRole::from($data['role']);

        if ($actor->is($user)) {
            if ($role !== $actor->role) {
                throw ValidationException::withMessages(['role' => 'You cannot change your own role.']);
            }

            // Changing the signed-in instance keeps the actor's own session valid.
            $user = $actor;
        }

        return DB::transaction(function () use ($user, $role, $data) {
            if ($role !== UserRole::Owner) {
                $this->ensureAnotherOwnerExists($user);
            }

            $user->fill(Arr::only($data, ['name', 'email']));
            $user->role = $role;

            if (filled($data['password'] ?? null)) {
                $user->password = $data['password'];
                $user->tokens()->delete();
            }

            $user->save();

            return $user;
        }, attempts: 3);
    }

    /**
     * Delete a user together with their API tokens.
     *
     * @throws ValidationException
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->ensureAnotherOwnerExists($user);

            $user->tokens()->delete();
            $user->delete();
        }, attempts: 3);
    }

    /**
     * Require an owner other than the given user to remain.
     *
     * The owner rows stay locked until the transaction ends, so two owners
     * cannot demote or delete each other at the same time.
     *
     * @throws ValidationException
     */
    private function ensureAnotherOwnerExists(User $user): void
    {
        $ownerIds = User::inCurrentTenant()
            ->where('role', UserRole::Owner)
            ->lockForUpdate()
            ->pluck('id');

        if ($ownerIds->diff([$user->id])->isEmpty()) {
            throw ValidationException::withMessages(['role' => 'The company needs at least one owner.']);
        }
    }
}
