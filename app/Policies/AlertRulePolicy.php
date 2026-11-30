<?php

namespace App\Policies;

use App\Models\AlertRule;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Only owners work with alert rules.
 */
class AlertRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner();
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, AlertRule $rule): Response
    {
        return $this->manage($user, $rule);
    }

    public function delete(User $user, AlertRule $rule): Response
    {
        return $this->manage($user, $rule);
    }

    private function manage(User $user, AlertRule $rule): Response
    {
        if ($user->tenant_id !== $rule->tenant_id) {
            return Response::denyAsNotFound();
        }

        return $user->isOwner() ? Response::allow() : Response::deny();
    }
}
