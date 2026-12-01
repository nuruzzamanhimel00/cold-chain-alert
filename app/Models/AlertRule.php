<?php

namespace App\Models;

use App\Enums\AlertOperator;
use App\Enums\AlertState;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\AlertRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $sensor_id
 * @property AlertOperator $operator
 * @property float $threshold
 * @property int $duration_minutes 0 alerts on the first bad reading.
 * @property AlertState $state
 * @property CarbonImmutable|null $effective_from
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable(['operator', 'threshold', 'duration_minutes'])]
class AlertRule extends Model
{
    /** @use HasFactory<AlertRuleFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    /**
     * Seconds until a further breaking reading raises the alert, or null while
     * none is pending. Filled for the sensor list; not stored.
     */
    public ?int $secondsUntilAlert = null;

    /** @var array<string, mixed> */
    protected $attributes = [
        'state' => AlertState::Ok->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'operator' => AlertOperator::class,
            'threshold' => 'float',
            'duration_minutes' => 'integer',
            'state' => AlertState::class,
            'effective_from' => 'datetime',
        ];
    }

    /** @return BelongsTo<Sensor, $this> */
    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class);
    }

    /** @return HasMany<Alert, $this> */
    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    /**
     * Whether a reading taken at this time counts for the rule.
     */
    public function appliesAt(CarbonImmutable $time): bool
    {
        return $this->effective_from === null || $time->greaterThanOrEqualTo($this->effective_from);
    }

    public function isBrokenBy(float $value): bool
    {
        return $this->operator->isBroken($value, $this->threshold);
    }
}
