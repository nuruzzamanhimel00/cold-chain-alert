<?php

namespace App\Mail;

use App\Enums\AlertEmailType;
use App\Enums\AlertOperator;
use App\Models\Alert;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells a user that a sensor's alert is open or resolved. Not queued itself:
 * SendAlertEmail sends it through the company's mailer.
 */
class AlertMail extends Mailable
{
    /**
     * @param  float|null  $value  the reading, or null when a rule change ended the alert
     * @param  CarbonImmutable  $occurredAt  when the reading was taken or the alert ended
     * @param  array{name: string, contact_email: string|null, timezone: string}  $company
     */
    public function __construct(
        private Alert $alert,
        private AlertEmailType $type,
        private ?float $value,
        private CarbonImmutable $occurredAt,
        private array $company,
    ) {}

    public function envelope(): Envelope
    {
        $sensor = $this->alert->sensor->name;

        $subject = match (true) {
            $this->isAlerting() => "[ALERTING] {$sensor}: {$this->reading()} (limit {$this->limit()})",
            $this->value === null => "[RESOLVED] {$sensor}: alert closed",
            default => "[RESOLVED] {$sensor}: back within its limit",
        };

        return new Envelope(
            replyTo: $this->company['contact_email'] === null ? [] : [new Address($this->company['contact_email'])],
            subject: $subject,
        );
    }

    public function content(): Content
    {
        $sensor = $this->alert->sensor->name;

        return new Content(
            view: 'mail.alert',
            text: 'mail.alert-text',
            with: [
                'company' => $this->company,
                'alerting' => $this->isAlerting(),
                'status' => $this->isAlerting() ? 'ALERTING' : 'RESOLVED',
                'headline' => match (true) {
                    $this->type === AlertEmailType::Opened => "{$sensor} is {$this->limit()}",
                    $this->type === AlertEmailType::Reminder => "{$sensor} is still {$this->limit()}",
                    $this->value === null => "The alert of {$sensor} was closed",
                    default => "{$sensor} is back within its limit",
                },
                'advice' => match (true) {
                    $this->isAlerting() => 'Please check the equipment and the goods stored in it now.',
                    $this->value === null => 'Its rule was changed or removed. Check the sensor if you did not expect this.',
                    default => 'No further action is needed. You may want to check what caused it.',
                },
                'reading' => $this->value === null ? null : $this->reading(),
                'details' => $this->details(),
                'link' => route('alerts'),
            ],
        );
    }

    /**
     * @return array<string, string>
     */
    private function details(): array
    {
        $alert = $this->alert;
        $minutes = $alert->duration_minutes;

        $details = [
            'Sensor' => "{$alert->sensor->name} ({$alert->sensor->external_id})",
            'Location' => $alert->sensor->location,
            'Rule' => "Alert when the value is {$this->limit()}".($minutes === 0 ? '' : " for {$minutes} min"),
            'Alert started' => $this->time($alert->started_at),
            'Alert raised' => $this->time($alert->triggered_at),
        ];

        if ($this->isAlerting()) {
            $details['This reading'] = $this->time($this->occurredAt);

            // A rule without a duration alerts at once, when there is no span yet.
            if ($this->occurredAt->greaterThan($alert->started_at)) {
                $details['Outside the limit for'] = $this->span($this->occurredAt);
            }
        } else {
            $details['Resolved'] = $this->time($this->occurredAt);
            $details['Lasted'] = $this->span($this->occurredAt);
        }

        return $details;
    }

    private function isAlerting(): bool
    {
        return $this->type !== AlertEmailType::Resolved;
    }

    private function reading(): string
    {
        return "{$this->value} {$this->alert->sensor->unit}";
    }

    private function limit(): string
    {
        $side = $this->alert->operator === AlertOperator::Above ? 'above' : 'below';

        return "{$side} {$this->alert->threshold} {$this->alert->sensor->unit}";
    }

    private function time(CarbonImmutable $time): string
    {
        return $time->setTimezone($this->company['timezone'])->format('j M Y, g:i:s A');
    }

    private function span(CarbonImmutable $until): string
    {
        return $this->alert->started_at->diffForHumans($until, ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]);
    }
}
