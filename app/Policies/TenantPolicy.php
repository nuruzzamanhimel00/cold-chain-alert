<?php

namespace App\Policies;

use App\Models\User;

/**
 * Abilities on the signed-in user's own company.
 */
class TenantPolicy
{
    public function generateSensorApiKey(User $user): bool
    {
        return $user->isOwner();
    }

    public function manageSettings(User $user): bool
    {
        return $user->isOwner();
    }
}
