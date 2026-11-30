<?php

namespace App\Policies;

use App\Models\User;

/**
 * Everyone in a tenant may view its alert history. Alerts are only written by
 * reading processing.
 */
class AlertPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }
}
