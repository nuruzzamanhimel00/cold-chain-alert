<?php

namespace App\Services;

use App\Models\Sensor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Sensor queries are limited to the current tenant by the model's global scope.
 */
class SensorService
{
    public function __construct(private AlertRuleService $alertRuleService) {}

    /**
     * @return LengthAwarePaginator<int, Sensor>
     */
    public function paginate(): LengthAwarePaginator
    {
        return Sensor::query()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Sensor
    {
        return Sensor::create($this->attributes($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Sensor $sensor, array $data): Sensor
    {
        $sensor->update($this->attributes($data));

        return $sensor;
    }

    /**
     * Soft delete, so the sensor's history stays available. Its rules are
     * retired and open alerts end.
     */
    public function delete(Sensor $sensor): void
    {
        DB::transaction(function () use ($sensor): void {
            // The same lock reading processing takes.
            Sensor::query()->lockForUpdate()->findOrFail($sensor->id);

            $this->alertRuleService->deleteAllFor($sensor);
            $sensor->delete();
        }, attempts: 3);
    }

    /**
     * The API calls the device ID `sensor_id`; the table calls it `external_id`.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'external_id' => $data['sensor_id'],
            'name' => $data['name'],
            'location' => $data['location'],
            'unit' => $data['unit'] ?? Sensor::DEFAULT_UNIT,
            'offline_after_minutes' => $data['offline_after_minutes'],
        ];
    }
}
