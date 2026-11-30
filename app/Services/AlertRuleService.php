<?php

namespace App\Services;

use App\Enums\AlertState;
use App\Models\AlertRule;
use App\Models\Sensor;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Alert rule queries are limited to the current tenant by the model's global scope.
 */
class AlertRuleService
{
    public function __construct(private AlertService $alertService) {}

    /**
     * @return LengthAwarePaginator<int, AlertRule>
     */
    public function paginate(Sensor $sensor): LengthAwarePaginator
    {
        return $sensor->alertRules()->orderBy('id')->paginate();
    }

    /**
     * A new rule starts as OK and is evaluated when the next reading arrives.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Sensor $sensor, array $data): AlertRule
    {
        return $sensor->alertRules()->create($data);
    }

    /**
     * Changing the condition ends an open alert, and the new condition counts
     * only readings taken from now on.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(AlertRule $rule, array $data): AlertRule
    {
        return $this->whileSensorIsLocked($rule, function (AlertRule $rule) use ($data): void {
            $rule->fill($data);

            if (! $rule->isDirty(['operator', 'threshold', 'duration_minutes'])) {
                return;
            }

            $endedAt = $this->endOpenAlert($rule);

            // Not before the end of an earlier alert, which the new condition must not touch.
            $now = CarbonImmutable::now()->startOfSecond();
            $rule->effective_from = $endedAt === null ? $now : $now->max($endedAt);
            $rule->save();
        });
    }

    /**
     * Soft delete, so the alert history stays available.
     */
    public function delete(AlertRule $rule): void
    {
        $this->whileSensorIsLocked($rule, function (AlertRule $rule): void {
            $this->endOpenAlert($rule);
            $rule->delete();
        });
    }

    /**
     * Retire the rules of a sensor that is being deleted. The caller holds the
     * sensor's row lock.
     */
    public function deleteAllFor(Sensor $sensor): void
    {
        foreach ($sensor->alertRules()->get() as $rule) {
            $this->endOpenAlert($rule);
            $rule->delete();
        }
    }

    /**
     * End the rule's open alert, if any.
     *
     * @return CarbonImmutable|null the end time of the rule's latest alert
     */
    private function endOpenAlert(AlertRule $rule): ?CarbonImmutable
    {
        $open = $rule->alerts()->where('state', AlertState::Alerting)->first();

        if ($open !== null) {
            // A sensor clock may be slightly ahead, so never end before the trigger.
            $this->alertService->end($open, CarbonImmutable::now()->startOfSecond()->max($open->triggered_at->addSecond()));
        }

        return $rule->alerts()->latest('ended_at')->first()?->ended_at;
    }

    /**
     * Rules change under the same lock as reading processing, so a rule never
     * changes while a reading is being evaluated against it.
     *
     * @param  Closure(AlertRule): void  $change
     */
    private function whileSensorIsLocked(AlertRule $rule, Closure $change): AlertRule
    {
        return DB::transaction(function () use ($rule, $change): AlertRule {
            Sensor::query()->lockForUpdate()->findOrFail($rule->sensor_id);

            // Read again: the state may have changed before the lock was granted.
            $current = AlertRule::query()->findOrFail($rule->id);
            $change($current);

            // Ending an alert changes the stored state of the rule.
            return $current->refresh();
        }, attempts: 3);
    }
}
