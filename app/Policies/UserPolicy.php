<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Only owners manage users, and only those of their own tenant.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isOwner();
    }

    public function create(User $actor): bool
    {
        return $actor->isOwner();
    }

    public function view(User $actor, User $user): Response
    {
        return $this->manage($actor, $user);
    }

    public function update(User $actor, User $user): Response
    {
        return $this->manage($actor, $user);
    }

    public function delete(User $actor, User $user): Response
    {
        $response = $this->manage($actor, $user);

        if ($response->allowed() && $actor->is($user)) {
            return Response::deny('You cannot delete your own account.');
        }

        return $response;
    }

    private function manage(User $actor, User $user): Response
    {
        if ($actor->tenant_id !== $user->tenant_id) {
            return Response::denyAsNotFound();
        }

        return $actor->isOwner() ? Response::allow() : Response::deny();
    }
}
