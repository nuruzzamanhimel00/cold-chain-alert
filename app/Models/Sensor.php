<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\SensorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $external_id The ID the device sends with its readings.
 * @property string $name
 * @property string $location
 * @property string $unit
 * @property int $offline_after_minutes
 * @property CarbonImmutable|null $last_reading_at Timestamp of the newest reading.
 * @property float|null $last_reading_value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['external_id', 'name', 'location', 'unit', 'offline_after_minutes'])]
class Sensor extends Model
{
    /** @use HasFactory<SensorFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    public const DEFAULT_UNIT = '°C';

    /** @var array<string, mixed> */
    protected $attributes = [
        'unit' => self::DEFAULT_UNIT,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'offline_after_minutes' => 'integer',
            'last_reading_at' => 'datetime',
            'last_reading_value' => 'float',
        ];
    }

    /** @return HasMany<SensorReading, $this> */
    public function readings(): HasMany
    {
        return $this->hasMany(SensorReading::class);
    }

    /** @return HasMany<AlertRule, $this> */
    public function alertRules(): HasMany
    {
        return $this->hasMany(AlertRule::class);
    }

    /**
     * A sensor is online while its newest reading is within its offline limit.
     */
    public function isOnline(): bool
    {
        return $this->last_reading_at !== null
            && $this->last_reading_at->greaterThan(now()->subMinutes($this->offline_after_minutes));
    }
}
