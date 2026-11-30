<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $webhook_delivery_id
 * @property int $attempt
 * @property DeliveryStatus $status
 * @property int|null $response_code Null when no response arrived.
 * @property string|null $error
 * @property CarbonImmutable|null $next_retry_at
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['attempt', 'status', 'response_code', 'error', 'next_retry_at'])]
class WebhookDeliveryAttempt extends Model
{
    use BelongsToTenant;

    /** Attempts are never changed. */
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'status' => DeliveryStatus::class,
            'response_code' => 'integer',
            'next_retry_at' => 'datetime',
        ];
    }
}
