<?php

namespace App\Services;

use App\Enums\AlertState;
use App\Enums\WebhookEvent;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\SensorReading;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every change to an alert goes through this class, so the rule's state always
 * matches its history and each state change is announced once. Callers hold the
 * sensor's row lock.
 */
class AlertService
{
    public function __construct(
        private WebhookPublisher $webhooks,
        private GeneralSettingService $settingService,
        private AlertNotifier $notifier,
    ) {}

    /**
     * Record that a rule was broken for its full duration. A reading that ended
     * the episode means a late reading revealed one that is already over.
     */
    public function open(AlertRule $rule, CarbonImmutable $startedAt, SensorReading $trigger, ?SensorReading $endedBy): Alert
    {
        $alert = $rule->alerts()->create([
            'sensor_id' => $rule->sensor_id,
            'state' => $endedBy === null ? AlertState::Alerting : AlertState::Resolved,
            'started_at' => $startedAt,
            'triggered_at' => $trigger->recorded_at,
            'ended_at' => $endedBy?->recorded_at,
            'trigger_value' => $trigger->value,
            'operator' => $rule->operator,
            'threshold' => $rule->threshold,
            'duration_minutes' => $rule->duration_minutes,
        ]);

        $this->syncRuleState($rule->id);
        $this->announce(WebhookEvent::AlertTriggered, $alert, $alert->trigger_value, $alert->triggered_at);

        if ($endedBy !== null) {
            $this->announce(WebhookEvent::AlertResolved, $alert, $endedBy->value, $endedBy->recorded_at);
        } else {
            // An alert that is already over was never open for the users.
            $this->notifier->opened($alert);
        }

        return $alert;
    }

    /**
     * A further reading broke the limit of an alert.
     */
    public function remind(Alert $alert, Sensor $sensor, SensorReading $reading): void
    {
        $this->notifier->stillAlerting($alert, $sensor, $reading);
    }

    /**
     * End an alert. For one that is already resolved, this only corrects its end
     * time. There is no value when a change to the rule ends it.
     */
    public function end(Alert $alert, CarbonImmutable $endedAt, ?float $value = null): void
    {
        $wasOpen = $alert->state === AlertState::Alerting;

        $alert->update(['state' => AlertState::Resolved, 'ended_at' => $endedAt]);
        $this->syncRuleState($alert->alert_rule_id);

        if ($wasOpen) {
            $this->announce(WebhookEvent::AlertResolved, $alert, $value, $endedAt);
            $this->notifier->resolved($alert, $value, $endedAt);
        }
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
        // Dates and times without an offset are meant in the company's timezone.
        $zone = $this->settingService->current()->timezoneOrDefault();

        return Alert::query()
            ->with('sensor')
            ->when($filters['state'] ?? null, fn (Builder $query, string $state) => $query->where('state', $state))
            ->when($filters['sensor_id'] ?? null, fn (Builder $query, string $sensorId) => $query->whereHas(
                'sensor',
                fn (Builder $sensor) => $sensor->where('external_id', $sensorId),
            ))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where(
                'started_at', '>=', CarbonImmutable::parse($from, $zone)->utc(),
            ))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where(
                'started_at', '<=', $this->endOfRange($to, $zone),
            ))
            ->latest('started_at')
            ->latest('id')
            ->paginate();
    }

    private function announce(WebhookEvent $event, Alert $alert, ?float $value, CarbonImmutable $occurredAt): void
    {
        $this->webhooks->publish($event, [
            'sensor_id' => $alert->sensor->external_id,
            'rule_id' => $alert->alert_rule_id,
            'alert_id' => $alert->id,
            'value' => $value,
            'operator' => $alert->operator,
            'threshold' => $alert->threshold,
            'duration_minutes' => $alert->duration_minutes,
            // Deliveries may arrive out of order; this says when it happened.
            'occurred_at' => $occurredAt->toIso8601ZuluString(),
        ]);
    }

    /**
     * A date without a time includes that whole day.
     */
    private function endOfRange(string $to, string $zone): CarbonImmutable
    {
        $end = CarbonImmutable::parse($to, $zone);

        return (strlen($to) === strlen('2026-01-01') ? $end->endOfDay() : $end)->utc();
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
