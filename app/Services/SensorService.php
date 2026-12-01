<?php

namespace App\Services;

use App\Models\Sensor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * Sensor queries are limited to the current tenant by the model's global scope.
 */
class SensorService
{
    public function __construct(
        private AlertRuleService $alertRuleService,
        private AlertEvaluator $alertEvaluator,
    ) {}

    /**
     * @param  bool  $withRules  also load each sensor's rules and how soon they may alert
     * @return LengthAwarePaginator<int, Sensor>
     */
    public function paginate(bool $withRules = false): LengthAwarePaginator
    {
        $sensors = Sensor::query()
            ->when($withRules, fn (Builder $query) => $query->with([
                'alertRules' => fn (Relation $rules) => $rules->orderBy('id'),
            ]))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate();

        if ($withRules) {
            foreach ($sensors->items() as $sensor) {
                $this->countDown($sensor);
            }
        }

        return $sensors;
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
     * Tell each rule how long until it may alert, while readings are breaking it.
     */
    private function countDown(Sensor $sensor): void
    {
        foreach ($sensor->alertRules as $rule) {
            $since = $this->alertEvaluator->pendingSince($sensor, $rule);

            if ($since !== null) {
                $remaining = now()->diffInSeconds($since->addMinutes($rule->duration_minutes));
                $rule->secondsUntilAlert = max(0, (int) ceil($remaining));
            }
        }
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
