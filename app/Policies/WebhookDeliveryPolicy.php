<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Auth\Access\Response;

/**
 * Everyone in a tenant may read its delivery log; only owners re-send.
 */
class WebhookDeliveryPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function resend(User $user, WebhookDelivery $delivery): Response
    {
        if ($user->tenant_id !== $delivery->tenant_id) {
            return Response::denyAsNotFound();
        }

        return $user->isOwner() ? Response::allow() : Response::deny();
    }
}
