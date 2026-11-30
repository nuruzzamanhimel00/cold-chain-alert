<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\SensorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
        ];
    }
}
