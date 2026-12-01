<?php

use App\Enums\AlertEmailType;
use App\Enums\MailRecipients;
use App\Jobs\SendAlertEmail;
use App\Mail\AlertMail;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\GeneralSetting;
use App\Models\MailSetting;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AlertNotifier;
use App\Services\AlertRuleService;
use App\Services\ReadingService;
use App\Services\SensorService;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    // Above 8, immediately, so one reading opens an alert.
    $sensor = Sensor::factory()->create(['name' => 'Cold room', 'external_id' => 'cold-room-01', 'location' => 'Basement']);
    $this->rule = AlertRule::factory()->create(['sensor_id' => $sensor->id, 'duration_minutes' => 0]);
    $this->owner = User::factory()->owner()->create(['tenant_id' => $this->rule->tenant_id]);
});

/**
 * Process a reading taken now, then let a minute pass.
 */
function readNow(AlertRule $rule, float $value): void
{
    Tenant::runAs($rule->tenant_id, fn () => app(ReadingService::class)->record(
        $rule->sensor_id, $value, CarbonImmutable::now()->startOfSecond(),
    ));
    test()->travel(1)->minutes();
}

/**
 * The queued emails in order, such as "opened 13".
 *
 * @return list<string>
 */
function queuedEmails(): array
{
    return Queue::pushed(SendAlertEmail::class)
        ->map(fn (SendAlertEmail $job) => trim("{$job->type->value} {$job->value}"))
        ->values()
        ->all();
}

function mailChoices(AlertRule $rule, array $values): void
{
    MailSetting::factory()->create(['tenant_id' => $rule->tenant_id, ...$values]);
}

describe('when emails are queued', function () {
    beforeEach(fn () => Queue::fake());

    it('emails each time the value is bad and once when it is back', function () {
        // The sequence asked for: resolved, alerting, alerting, resolved, resolved, alerting.
        foreach ([4.5, 13, 14, 4.5, 4, 15] as $value) {
            readNow($this->rule, $value);
        }

        expect(queuedEmails())->toBe(['opened 13', 'reminder 14', 'resolved 4.5', 'opened 15']);
    });

    it('waits for the duration of the rule before the first email', function () {
        $this->rule->update(['duration_minutes' => 2]);

        readNow($this->rule, 13);
        readNow($this->rule, 13);
        expect(queuedEmails())->toBe([]);

        readNow($this->rule, 14);
        expect(queuedEmails())->toBe(['opened 14']);
    });

    it('leaves the chosen time between emails about an open alert', function () {
        mailChoices($this->rule, ['repeat_interval_minutes' => 5]);

        readNow($this->rule, 13);          // minute 0
        $this->travel(2)->minutes();
        readNow($this->rule, 14);          // minute 3
        $this->travel(1)->minutes();
        readNow($this->rule, 15);          // minute 5
        readNow($this->rule, 16);          // minute 6
        readNow($this->rule, 4);

        expect(queuedEmails())->toBe(['opened 13', 'reminder 15', 'resolved 4']);
    });

    it('sends no reminder for a reading that is old or not the newest', function () {
        readNow($this->rule, 13);
        $this->travel(30)->minutes();
        $record = fn (float $value, CarbonImmutable $time) => Tenant::runAs(
            $this->rule->tenant_id,
            fn () => app(ReadingService::class)->record($this->rule->sensor_id, $value, $time),
        );

        // Stored on the device while it was offline: newer than before, but old.
        $record(14, CarbonImmutable::now()->subMinutes(20)->startOfSecond());
        $record(15, CarbonImmutable::now()->startOfSecond());
        // Arrives late, before the reading above.
        $record(16, CarbonImmutable::now()->subMinutes(5)->startOfSecond());

        expect(queuedEmails())->toBe(['opened 13', 'reminder 15']);
    });

    it('does not email twice for the same reading', function () {
        $time = CarbonImmutable::now()->startOfSecond();

        foreach (range(1, 2) as $attempt) {
            Tenant::runAs($this->rule->tenant_id, fn () => app(ReadingService::class)->record($this->rule->sensor_id, 13, $time));
        }

        expect(queuedEmails())->toBe(['opened 13']);
    });

    it('sends nothing for an episode that a late reading shows to be over', function () {
        $this->rule->update(['duration_minutes' => 5]);
        recordReadings($this->rule, [0 => 9, 10 => 5, 6 => 9]);

        expect(Alert::withoutGlobalScopes()->count())->toBe(1)
            ->and(queuedEmails())->toBe([]);
    });

    it('tells the company when a change ends an open alert', function (Closure $change) {
        readNow($this->rule, 13);

        Tenant::runAs($this->rule->tenant_id, fn () => $change($this->rule->refresh()));

        expect(queuedEmails())->toBe(['opened 13', 'resolved']);
    })->with([
        'rule changed' => [fn (AlertRule $rule) => app(AlertRuleService::class)->update($rule, ['threshold' => 20])],
        'rule deleted' => [fn (AlertRule $rule) => app(AlertRuleService::class)->delete($rule)],
        'sensor deleted' => [fn (AlertRule $rule) => app(SensorService::class)->delete($rule->sensor)],
    ]);

    it('queues one job per chosen user of the company only', function (MailRecipients $recipients, array $roles) {
        mailChoices($this->rule, ['recipients' => $recipients]);
        $staff = User::factory()->create(['tenant_id' => $this->rule->tenant_id]);
        User::factory()->owner()->create();
        User::factory()->create();

        readNow($this->rule, 13);

        $expected = collect(['owner' => $this->owner->id, 'staff' => $staff->id])->only($roles)->values()->all();
        expect(Queue::pushed(SendAlertEmail::class)->pluck('userId')->all())->toEqualCanonicalizing($expected);
    })->with([
        'all' => [MailRecipients::All, ['owner', 'staff']],
        'owners' => [MailRecipients::Owners, ['owner']],
        'staff' => [MailRecipients::Staff, ['staff']],
        'nobody' => [MailRecipients::Nobody, []],
    ]);

    it('puts reminders behind alerts that open or end', function () {
        readNow($this->rule, 13);
        readNow($this->rule, 13);
        readNow($this->rule, 4);

        Queue::assertPushedOn('mail', SendAlertEmail::class, fn (SendAlertEmail $job) => $job->type !== AlertEmailType::Reminder && $job->tries === 5);
        Queue::assertPushedOn('mail-reminders', SendAlertEmail::class, fn (SendAlertEmail $job) => $job->type === AlertEmailType::Reminder && $job->tries === 1);
    });
});

describe('the database queue', function () {
    it('stores the email with the alert and delivers it with the tenant', function () {
        config()->set('queue.default', 'database');
        $tenantMail = [];
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$tenantMail) {
            $tenantMail[] = $event->message->getSubject();
        });

        readNow($this->rule, 13);

        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['--once' => true, '--queue' => 'mail'])->assertSuccessful();
        expect($tenantMail)->toBe(['[ALERTING] Cold room: 13 °C (limit above 8 °C)']);
        $this->assertDatabaseCount('jobs', 0);
    });
});

describe('delivery', function () {
    beforeEach(function () {
        Queue::fake();
        readNow($this->rule, 13);
        $this->alert = Alert::withoutGlobalScopes()->firstOrFail();
        Mail::fake();
    });

    function deliver(AlertRule $rule, int $alertId, int $userId, AlertEmailType $type, ?float $value = 13, ?CarbonImmutable $at = null): void
    {
        Tenant::runAs($rule->tenant_id, fn () => app(AlertNotifier::class)->deliver(
            $alertId, $userId, $type, $value, $at ?? CarbonImmutable::now()->startOfSecond(),
        ));
    }

    it('writes the sensor, the value and the times in the company time zone', function () {
        GeneralSetting::factory()->create([
            'tenant_id' => $this->rule->tenant_id, 'company_name' => 'Green Pharmacy',
            'contact_email' => 'help@green.test', 'timezone' => 'Asia/Dhaka',
        ]);
        $this->alert->forceFill(['started_at' => '2026-12-01T09:00:00Z', 'triggered_at' => '2026-12-01T09:00:00Z'])->save();

        deliver($this->rule, $this->alert->id, $this->owner->id, AlertEmailType::Opened, 13, CarbonImmutable::parse('2026-12-01T09:05:00Z'));

        Mail::assertSent(AlertMail::class, function (AlertMail $mail) {
            $mail->assertTo($this->owner->email)
                ->assertHasSubject('[ALERTING] Cold room: 13 °C (limit above 8 °C)')
                ->assertHasReplyTo('help@green.test')
                ->assertSeeInHtml('Green Pharmacy')
                ->assertSeeInOrderInHtml(['ALERTING', 'Cold room is above 8 °C', '13 °C', 'cold-room-01', 'Basement', '1 Dec 2026, 3:00:00 PM', '5 minutes', 'Asia/Dhaka'])
                ->assertSeeInText('Reading: 13 °C');

            return true;
        });
    });

    it('says why an alert without a reading ended', function () {
        deliver($this->rule, $this->alert->id, $this->owner->id, AlertEmailType::Resolved, null);

        Mail::assertSent(AlertMail::class, function (AlertMail $mail) {
            $mail->assertHasSubject('[RESOLVED] Cold room: alert closed')
                ->assertSeeInHtml('Its rule was changed or removed.');

            return true;
        });
    });

    it('escapes names that look like HTML', function () {
        Sensor::withoutGlobalScopes()->whereKey($this->rule->sensor_id)->update(['name' => '<a href="https://evil.test">click</a>']);

        deliver($this->rule, $this->alert->id, $this->owner->id, AlertEmailType::Opened);

        Mail::assertSent(AlertMail::class, function (AlertMail $mail) {
            $mail->assertDontSeeInHtml('<a href="https://evil.test">', false);

            return true;
        });
    });

    it('drops a reminder that no longer applies', function (string $change) {
        match ($change) {
            'resolved' => $this->alert->forceFill(['state' => 'RESOLVED'])->save(),
            default => null,
        };
        $at = $change === 'old' ? CarbonImmutable::now()->subMinutes(16) : null;

        deliver($this->rule, $this->alert->id, $this->owner->id, AlertEmailType::Reminder, 13, $at);

        Mail::assertNothingSent();
    })->with(['resolved', 'old']);

    it('sends nothing to a user who may no longer receive it', function () {
        $staff = User::factory()->create(['tenant_id' => $this->rule->tenant_id]);
        mailChoices($this->rule, ['recipients' => MailRecipients::Owners]);

        deliver($this->rule, $this->alert->id, $staff->id, AlertEmailType::Opened);

        Mail::assertNothingSent();
    });

    it('never sends one tenant alert to another tenant', function () {
        $stranger = User::factory()->owner()->create();
        $foreignRule = AlertRule::factory()->create();

        deliver($this->rule, $this->alert->id, $stranger->id, AlertEmailType::Opened);
        deliver($foreignRule, $this->alert->id, $stranger->id, AlertEmailType::Opened);

        Mail::assertNothingSent();
    });
});
