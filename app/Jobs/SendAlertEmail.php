<?php

namespace App\Jobs;

use App\Enums\AlertEmailType;
use App\Services\AlertNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;

/**
 * Sends one alert email to one user. Laravel's context carries the tenant to the
 * worker.
 */
#[Timeout(60)]
class SendAlertEmail implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public function __construct(
        public int $alertId,
        public int $userId,
        public AlertEmailType $type,
        public ?float $value,
        public CarbonImmutable $occurredAt,
    ) {
        $isReminder = $type === AlertEmailType::Reminder;

        // A reminder is not worth repeating: the next reading brings a new one.
        $this->tries = $isReminder ? 1 : 5;
        $this->onQueue($isReminder ? 'mail-reminders' : 'mail');
    }

    /**
     * Seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(AlertNotifier $notifier): void
    {
        $notifier->deliver($this->alertId, $this->userId, $this->type, $this->value, $this->occurredAt);
    }
}
