<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebhookEndpoint;
use Illuminate\Auth\Access\Response;

/**
 * Only owners work with webhook endpoints.
 */
class WebhookEndpointPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner();
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function view(User $user, WebhookEndpoint $endpoint): Response
    {
        return $this->manage($user, $endpoint);
    }

    public function update(User $user, WebhookEndpoint $endpoint): Response
    {
        return $this->manage($user, $endpoint);
    }

    public function delete(User $user, WebhookEndpoint $endpoint): Response
    {
        return $this->manage($user, $endpoint);
    }

    private function manage(User $user, WebhookEndpoint $endpoint): Response
    {
        if ($user->tenant_id !== $endpoint->tenant_id) {
            return Response::denyAsNotFound();
        }

        return $user->isOwner() ? Response::allow() : Response::deny();
    }
}
