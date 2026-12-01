<?php

namespace App\Services;

use App\Jobs\ProcessReading;
use App\Models\Sensor;
use App\Models\SensorReading;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Reading queries are limited to the current tenant by the models' global scope.
 */
class ReadingService
{
    public function __construct(private AlertEvaluator $alertEvaluator) {}

    /**
     * Queue a validated reading, so the sensor gets its answer quickly.
     *
     * A reading without a timestamp is dated here, not in the job, so waiting in
     * the queue or retrying cannot change its time.
     *
     * @param  array<string, mixed>  $data
     */
    public function accept(array $data): void
    {
        ProcessReading::dispatch(
            Sensor::query()->where('external_id', $data['sensor_id'])->firstOrFail(['id'])->id,
            (float) $data['value'],
            CarbonImmutable::parse($data['timestamp'] ?? now())->utc()->startOfSecond(),
        );
    }

    /**
     * Store a reading and apply it to the alert rules, all or nothing. Running
     * this again for the same sensor and timestamp changes nothing.
     */
    public function record(int $sensorId, float $value, CarbonImmutable $recordedAt): void
    {
        DB::transaction(function () use ($sensorId, $value, $recordedAt): void {
            // The row lock makes the readings of one sensor run one at a time.
            $sensor = Sensor::query()->lockForUpdate()->find($sensorId);

            // The sensor was deleted after the reading was accepted.
            if ($sensor === null) {
                return;
            }

            try {
                // Rounded as the column stores it, so rules see the stored value.
                $reading = $sensor->readings()->create(['value' => round($value, 3), 'recorded_at' => $recordedAt]);
            } catch (UniqueConstraintViolationException) {
                // A duplicate reading: the first one wins.
                return;
            }

            $this->updateLatestReading($sensor, $reading);
            $this->alertEvaluator->evaluate($sensor, $reading);
        }, attempts: 3);
    }

    /**
     * The newest readings come first. There is no total count, because counting
     * a long history on every page would be slow.
     *
     * @return Paginator<int, SensorReading>
     */
    public function paginateFor(Sensor $sensor): Paginator
    {
        return $sensor->readings()->latest('recorded_at')->simplePaginate();
    }

    /**
     * Readings may arrive out of order, so only a newer timestamp replaces the
     * latest reading.
     */
    private function updateLatestReading(Sensor $sensor, SensorReading $reading): void
    {
        if ($sensor->last_reading_at?->greaterThan($reading->recorded_at)) {
            return;
        }

        $sensor->forceFill([
            'last_reading_at' => $reading->recorded_at,
            'last_reading_value' => $reading->value,
        ]);

        // A reported outage ends only when the sensor is back online. A reading
        // sent late from the silent period does not end it.
        if ($sensor->isOnline()) {
            $sensor->offline_since = null;
        }

        $sensor->save();
    }
}
