<?php

namespace App\Policies;

use App\Models\Sensor;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Everyone in a tenant may view its sensors; only owners manage them.
 */
class SensorPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Sensor $sensor): Response
    {
        return $user->tenant_id === $sensor->tenant_id ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function update(User $user, Sensor $sensor): Response
    {
        return $this->manage($user, $sensor);
    }

    public function delete(User $user, Sensor $sensor): Response
    {
        return $this->manage($user, $sensor);
    }

    private function manage(User $user, Sensor $sensor): Response
    {
        $response = $this->view($user, $sensor);

        if ($response->denied()) {
            return $response;
        }

        return $user->isOwner() ? Response::allow() : Response::deny();
    }
}
