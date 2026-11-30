<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\SensorReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $sensor_id
 * @property float $value
 * @property CarbonImmutable $recorded_at When the sensor took the reading (UTC).
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['value', 'recorded_at'])]
class SensorReading extends Model
{
    /** @use HasFactory<SensorReadingFactory> */
    use BelongsToTenant, HasFactory;

    /** Readings are never changed. */
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Sensor, $this> */
    public function sensor(): BelongsTo
    {
        return $this->belongsTo(Sensor::class);
    }
}
