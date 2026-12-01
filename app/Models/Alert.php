<?php

namespace App\Models;

use App\Enums\AlertOperator;
use App\Enums\AlertState;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\AlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One period in which a rule was broken.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $alert_rule_id
 * @property int $sensor_id
 * @property AlertState $state
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $triggered_at
 * @property CarbonImmutable|null $ended_at
 * @property float $trigger_value
 * @property CarbonImmutable|null $notified_at When the company was last emailed that it is open.
 * @property AlertOperator $operator
 * @property float $threshold
 * @property int $duration_minutes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'sensor_id', 'state', 'started_at', 'triggered_at', 'ended_at',
    'trigger_value', 'operator', 'threshold', 'duration_minutes',
])]
class Alert extends Model
{
    /** @use HasFactory<AlertFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => AlertState::class,
            'started_at' => 'datetime',
            'triggered_at' => 'datetime',
            'ended_at' => 'datetime',
            'trigger_value' => 'float',
            'notified_at' => 'datetime',
            'operator' => AlertOperator::class,
            'threshold' => 'float',
            'duration_minutes' => 'integer',
        ];
    }

    /** @return BelongsTo<AlertRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }

    /**
     * The history keeps showing sensors that were deleted later.
     *
     * @return BelongsTo<Sensor, $this>
     */
    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class)->withTrashed();
    }

    /**
     * Whether the time falls between the start and the end of this alert.
     */
    public function covers(CarbonImmutable $time): bool
    {
        return $time->greaterThanOrEqualTo($this->started_at)
            && ($this->ended_at === null || $time->lessThan($this->ended_at));
    }
}
