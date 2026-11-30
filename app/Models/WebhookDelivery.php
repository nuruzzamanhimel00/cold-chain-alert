<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEvent;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\WebhookDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One event on its way to one endpoint.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $webhook_endpoint_id
 * @property string $event_id
 * @property WebhookEvent $event_type
 * @property string $payload The exact request body.
 * @property DeliveryStatus $status
 * @property int $attempt_count
 * @property int $max_attempts
 * @property CarbonImmutable|null $next_retry_at
 * @property CarbonImmutable|null $delivered_at
 * @property string|null $lock_token
 * @property CarbonImmutable|null $locked_until
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'event_id', 'event_type', 'payload', 'status', 'attempt_count', 'max_attempts',
    'next_retry_at', 'delivered_at', 'lock_token', 'locked_until',
])]
#[Hidden(['lock_token'])]
class WebhookDelivery extends Model
{
    /** @use HasFactory<WebhookDeliveryFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => WebhookEvent::class,
            'status' => DeliveryStatus::class,
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'next_retry_at' => 'datetime',
            'delivered_at' => 'datetime',
            'locked_until' => 'datetime',
        ];
    }

    /**
     * The log keeps showing endpoints that were deleted later.
     *
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id')->withTrashed();
    }

    /** @return HasMany<WebhookDeliveryAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(WebhookDeliveryAttempt::class)->orderBy('attempt');
    }

    /**
     * Pending deliveries whose time has come and that no job holds.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function due(Builder $query): void
    {
        $query->where('status', DeliveryStatus::Pending)
            ->where('next_retry_at', '<=', now())
            ->where(fn (Builder $query) => $query
                ->whereNull('locked_until')
                ->orWhere('locked_until', '<=', now()));
    }

    /**
     * Whether a job is queued for this delivery or sending it.
     */
    public function isInFlight(): bool
    {
        return $this->status === DeliveryStatus::Pending && (bool) $this->locked_until?->isFuture();
    }
}
