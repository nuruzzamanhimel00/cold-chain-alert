<?php

namespace App\Services;

use App\Enums\AlertState;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\SensorReading;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every change to an alert goes through this class, so the rule's state always
 * matches its history. Callers hold the sensor's row lock.
 */
class AlertService
{
    /**
     * Record that a rule was broken for its full duration. An end time means a
     * late reading revealed an episode that is already over.
     */
    public function open(AlertRule $rule, CarbonImmutable $startedAt, SensorReading $trigger, ?CarbonImmutable $endedAt): Alert
    {
        $alert = $rule->alerts()->create([
            'sensor_id' => $rule->sensor_id,
            'state' => $endedAt === null ? AlertState::Alerting : AlertState::Resolved,
            'started_at' => $startedAt,
            'triggered_at' => $trigger->recorded_at,
            'ended_at' => $endedAt,
            'trigger_value' => $trigger->value,
            'operator' => $rule->operator,
            'threshold' => $rule->threshold,
            'duration_minutes' => $rule->duration_minutes,
        ]);

        $this->syncRuleState($rule->id);

        return $alert;
    }

    /**
     * End an alert. For one that is already resolved, this corrects its end time.
     */
    public function end(Alert $alert, CarbonImmutable $endedAt): void
    {
        $alert->update(['state' => AlertState::Resolved, 'ended_at' => $endedAt]);

        $this->syncRuleState($alert->alert_rule_id);
    }

    /**
     * Correct when the episode began, after late readings.
     */
    public function moveStart(Alert $alert, CarbonImmutable $startedAt): void
    {
        $alert->update(['started_at' => $startedAt]);
    }

    /**
     * The alert history of the current tenant, newest first.
     *
     * @param  array{from?: string|null, to?: string|null, sensor_id?: string|null, state?: string|null}  $filters
     * @return LengthAwarePaginator<int, Alert>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return Alert::query()
            ->with('sensor')
            ->when($filters['state'] ?? null, fn (Builder $query, string $state) => $query->where('state', $state))
            ->when($filters['sensor_id'] ?? null, fn (Builder $query, string $sensorId) => $query->whereHas(
                'sensor',
                fn (Builder $sensor) => $sensor->where('external_id', $sensorId),
            ))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where(
                'started_at', '>=', CarbonImmutable::parse($from)->utc(),
            ))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where(
                'started_at', '<=', $this->endOfRange($to),
            ))
            ->latest('started_at')
            ->latest('id')
            ->paginate();
    }

    /**
     * A date without a time includes the whole day (UTC).
     */
    private function endOfRange(string $to): CarbonImmutable
    {
        $end = CarbonImmutable::parse($to)->utc();

        return strlen($to) === strlen('2026-01-01') ? $end->endOfDay() : $end;
    }

    /**
     * A rule with alerts is alerting while one of them is open. This writes with
     * a query, so a model loaded earlier cannot keep an outdated state.
     */
    private function syncRuleState(int $ruleId): void
    {
        $isAlerting = Alert::query()
            ->where('alert_rule_id', $ruleId)
            ->where('state', AlertState::Alerting)
            ->exists();

        AlertRule::withTrashed()->whereKey($ruleId)->update([
            'state' => $isAlerting ? AlertState::Alerting : AlertState::Resolved,
        ]);
    }
}
