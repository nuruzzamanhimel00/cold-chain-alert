<?php

namespace App\Services;

use App\Enums\AlertState;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\SensorReading;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Applies readings to alert rules by their timestamps, so the order in which
 * they arrive does not matter.
 *
 * An episode is a run of consecutive readings that break a rule, between two
 * readings that do not. A rule alerts once per episode, when the episode has
 * lasted the rule's duration. Readings are searched with single row queries;
 * a history is never loaded into memory.
 *
 * An alert that was raised is never withdrawn, even if a late reading shows
 * that its episode was shorter than it looked.
 */
class AlertEvaluator
{
    public function __construct(private AlertService $alertService) {}

    /**
     * Apply a newly stored reading to the rules of its sensor.
     *
     * Call this in the transaction that stored the reading, while the sensor's
     * row is locked.
     */
    public function evaluate(Sensor $sensor, SensorReading $reading): void
    {
        foreach ($sensor->alertRules()->get() as $rule) {
            if (! $rule->appliesAt($reading->recorded_at)) {
                continue;
            }

            if ($rule->isBrokenBy($reading->value)) {
                $this->handleBadReading($sensor, $rule, $reading);
            } else {
                $this->handleGoodReading($sensor, $rule, $reading);
            }
        }
    }

    /**
     * Since when the newest readings have been breaking a rule that has not
     * alerted for them. Null when there is no such run.
     */
    public function pendingSince(Sensor $sensor, AlertRule $rule): ?CarbonImmutable
    {
        $latest = $sensor->last_reading_at;
        $value = $sensor->last_reading_value;

        // Decided from the loaded models, so most rules need no query.
        if ($rule->state === AlertState::Alerting || $latest === null || $value === null
            || ! $rule->appliesAt($latest) || ! $rule->isBrokenBy($value)) {
            return null;
        }

        $lastGood = $this->readings($sensor, $rule)
            ->where('value', $rule->operator->withinLimitComparison(), $rule->threshold)
            ->latest('recorded_at')
            ->first()?->recorded_at;

        return $this->readings($sensor, $rule)
            ->when($lastGood, fn ($query) => $query->where('recorded_at', '>', $lastGood))
            ->oldest('recorded_at')
            ->first()?->recorded_at;
    }

    private function handleBadReading(Sensor $sensor, AlertRule $rule, SensorReading $reading): void
    {
        $alert = $this->alertCovering($rule, $reading->recorded_at);

        // Further bad readings of an episode that already alerted change nothing;
        // the users may be reminded that it is still open.
        if ($alert !== null) {
            $this->alertService->remind($alert, $sensor, $reading);

            return;
        }

        $this->evaluateEpisode($sensor, $rule, $reading->recorded_at);
    }

    /**
     * A good reading inside an alert's period splits that episode in two. The
     * alert stays with the side holding the reading that triggered it.
     */
    private function handleGoodReading(Sensor $sensor, AlertRule $rule, SensorReading $reading): void
    {
        $time = $reading->recorded_at;
        $alert = $this->alertCovering($rule, $time);

        if ($alert === null) {
            return;
        }

        if ($time->greaterThan($alert->triggered_at)) {
            // The usual case: the value is back within the limit.
            $this->alertService->end($alert, $time, $reading->value);
            $otherSide = $this->readings($sensor, $rule)->where('recorded_at', '>', $time)->oldest('recorded_at');
        } else {
            // A late reading from before the trigger.
            $this->alertService->moveStart($alert, $this->readings($sensor, $rule)
                ->where('recorded_at', '>', $time)->oldest('recorded_at')
                ->firstOrFail()->recorded_at);
            $otherSide = $this->readings($sensor, $rule)->where('recorded_at', '<', $time)->latest('recorded_at');
        }

        $neighbour = $otherSide->first();

        if ($neighbour !== null && $rule->isBrokenBy($neighbour->value)) {
            $this->evaluateEpisode($sensor, $rule, $neighbour->recorded_at);
        }
    }

    /**
     * Raise an alert for the episode containing the given bad reading, if it has
     * lasted long enough and has not alerted yet.
     */
    private function evaluateEpisode(Sensor $sensor, AlertRule $rule, CarbonImmutable $time): void
    {
        $withinLimit = fn () => $this->readings($sensor, $rule)
            ->where('value', $rule->operator->withinLimitComparison(), $rule->threshold);

        // The good readings on both sides mark where the episode begins and ends.
        $before = $withinLimit()->where('recorded_at', '<', $time)->latest('recorded_at')->first()?->recorded_at;
        $endedBy = $withinLimit()->where('recorded_at', '>', $time)->oldest('recorded_at')->first();
        $after = $endedBy?->recorded_at;

        $episode = fn () => $this->readings($sensor, $rule)
            ->when($before, fn ($query) => $query->where('recorded_at', '>', $before))
            ->when($after, fn ($query) => $query->where('recorded_at', '<', $after))
            ->oldest('recorded_at');

        $startedAt = $episode()->firstOrFail()->recorded_at;

        $existing = $rule->alerts()
            ->where('started_at', '>=', $startedAt)
            ->when($after, fn ($query) => $query->where('started_at', '<', $after))
            ->first();

        if ($existing !== null) {
            // A late reading shows that the episode began earlier.
            $this->alertService->moveStart($existing, $startedAt);

            return;
        }

        $trigger = $episode()
            ->where('recorded_at', '>=', $startedAt->addMinutes($rule->duration_minutes))
            ->first();

        if ($trigger !== null) {
            $this->alertService->open($rule, $startedAt, $trigger, $endedBy);
        }
    }

    /**
     * The alert whose period includes the time. Periods never overlap, so only
     * the last one to start before it can.
     */
    private function alertCovering(AlertRule $rule, CarbonImmutable $time): ?Alert
    {
        $alert = $rule->alerts()->where('started_at', '<=', $time)->latest('started_at')->first();

        return $alert?->covers($time) ? $alert : null;
    }

    /**
     * The readings that count for a rule. Only indexed columns are selected.
     *
     * The index is named because MySQL otherwise searches for an earlier
     * reading by walking every sensor's readings backwards.
     *
     * @return HasMany<SensorReading, Sensor>
     */
    private function readings(Sensor $sensor, AlertRule $rule): HasMany
    {
        return $sensor->readings()
            ->forceIndex('sensor_readings_evaluation_index')
            ->select(['recorded_at', 'value'])
            ->when($rule->effective_from, fn ($query, $from) => $query->where('recorded_at', '>=', $from));
    }
}
