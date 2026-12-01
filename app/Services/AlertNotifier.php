<?php

namespace App\Services;

use App\Enums\AlertEmailType;
use App\Enums\AlertState;
use App\Exceptions\MailDeliveryFailed;
use App\Jobs\SendAlertEmail;
use App\Mail\AlertMail;
use App\Models\Alert;
use App\Models\Sensor;
use App\Models\SensorReading;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Emails a company's users about its alerts: when one opens, while further
 * readings keep breaking the limit, and once when it is resolved.
 *
 * Jobs are queued in the transaction that changes the alert. The database queue
 * stores them with it, so neither is saved without the other.
 */
class AlertNotifier
{
    /** An older reading says nothing about the sensor now, so it reminds of nothing. */
    private const REMINDER_FRESH_MINUTES = 15;

    public function __construct(
        private MailSettingService $mailSettings,
        private GeneralSettingService $generalSettings,
        private TenantMailer $mailer,
    ) {}

    public function opened(Alert $alert): void
    {
        $this->queue($alert, AlertEmailType::Opened, $alert->trigger_value, $alert->triggered_at);
    }

    /**
     * A further reading broke the limit of an alert. Late and old readings are
     * ignored, and the company's minimum time between emails is respected.
     */
    public function stillAlerting(Alert $alert, Sensor $sensor, SensorReading $reading): void
    {
        $isNews = $alert->state === AlertState::Alerting
            && $reading->recorded_at->greaterThan($alert->triggered_at)
            && $sensor->last_reading_at?->equalTo($reading->recorded_at)
            && $reading->recorded_at->greaterThanOrEqualTo(now()->subMinutes(self::REMINDER_FRESH_MINUTES));

        if (! $isNews) {
            return;
        }

        $interval = $this->mailSettings->current()->repeat_interval_minutes;

        if ($interval > 0 && $alert->notified_at?->greaterThan(now()->subMinutes($interval))) {
            return;
        }

        $this->queue($alert, AlertEmailType::Reminder, $reading->value, $reading->recorded_at);
    }

    /**
     * An open alert ended. There is no value when a change to the rule ended it.
     */
    public function resolved(Alert $alert, ?float $value, CarbonImmutable $endedAt): void
    {
        $this->queue($alert, AlertEmailType::Resolved, $value, $endedAt);
    }

    /**
     * Send one queued email, unless it no longer applies.
     *
     * @throws MailDeliveryFailed
     */
    public function deliver(int $alertId, int $userId, AlertEmailType $type, ?float $value, CarbonImmutable $occurredAt): void
    {
        $alert = Alert::query()->with('sensor')->find($alertId);
        $user = User::inCurrentTenant()->find($userId);
        $setting = $this->mailSettings->current();

        // The user or the choice of recipients may have changed meanwhile.
        if ($alert === null || $user === null || ! $setting->recipients->includes($user->role)) {
            return;
        }

        if ($type === AlertEmailType::Reminder && ($alert->state !== AlertState::Alerting
            || $occurredAt->lessThan(now()->subMinutes(self::REMINDER_FRESH_MINUTES)))) {
            return;
        }

        $this->mailer->send(
            $user->email,
            new AlertMail($alert, $type, $value, $occurredAt, $this->generalSettings->forMail()),
            $setting,
        );
    }

    /**
     * One job for each recipient, so a failure for one does not repeat the
     * email to the others.
     */
    private function queue(Alert $alert, AlertEmailType $type, ?float $value, CarbonImmutable $occurredAt): void
    {
        $recipients = User::inCurrentTenant()
            ->whereIn('role', $this->mailSettings->current()->recipients->roles())
            ->pluck('id');

        foreach ($recipients as $userId) {
            SendAlertEmail::dispatch($alert->id, $userId, $type, $value, $occurredAt);
        }

        if ($type !== AlertEmailType::Resolved) {
            $alert->forceFill(['notified_at' => now()])->save();
        }
    }
}
