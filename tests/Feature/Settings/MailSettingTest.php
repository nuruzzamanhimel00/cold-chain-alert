<?php

use App\Exceptions\MailDeliveryFailed;
use App\Mail\TestMail;
use App\Models\MailSetting;
use App\Models\User;
use App\Services\TenantMailer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    fakeDns();
});

/**
 * A complete request to save a mail server.
 *
 * @return array<string, mixed>
 */
function mailServer(array $overrides = []): array
{
    return [
        'smtp_host' => 'smtp.example.com',
        'smtp_port' => 587,
        'smtp_encryption' => 'starttls',
        'smtp_username' => 'alerts@example.com',
        'smtp_password' => 'mail-secret',
        'from_address' => 'alerts@example.com',
        'from_name' => 'Cold chain',
        ...$overrides,
    ];
}

function saveMailServer(User $owner, array $overrides = [])
{
    return actingAsTenantUser($owner)->putJson(route('api.settings.mail.update'), mailServer($overrides));
}

/**
 * The mail setting stored for the owner's company.
 */
function storedMailSetting(User $owner): MailSetting
{
    return MailSetting::withoutGlobalScopes()->where('tenant_id', $owner->tenant_id)->firstOrFail();
}

describe('mail server', function () {
    it('saves the server with the password encrypted and never returns it', function () {
        $response = saveMailServer($this->owner)
            ->assertOk()
            ->assertJsonPath('data.smtp_host', 'smtp.example.com')
            ->assertJsonPath('data.has_password', true)
            ->assertJsonPath('allows_local_servers', false);

        expect($response->getContent())->not->toContain('mail-secret')
            ->and(storedMailSetting($this->owner)->smtp_password)->toBe('mail-secret')
            ->and(DB::table('mail_settings')->value('smtp_password'))->not->toContain('mail-secret');

        expect($this->getJson(route('api.settings.mail.show'))->assertOk()->getContent())->not->toContain('mail-secret');
    });

    it('keeps the password when it is left empty for the same server and account', function () {
        saveMailServer($this->owner)->assertOk();

        saveMailServer($this->owner, ['smtp_password' => '', 'from_name' => 'New name'])->assertOk();

        expect(storedMailSetting($this->owner))
            ->smtp_password->toBe('mail-secret')
            ->from_name->toBe('New name');
    });

    it('asks for the password again when the server or account changes', function (array $change) {
        saveMailServer($this->owner)->assertOk();

        saveMailServer($this->owner, [...$change, 'smtp_password' => ''])
            ->assertJsonValidationErrors(['smtp_password' => 'Enter the password for this mail server.']);

        expect(storedMailSetting($this->owner)->smtp_host)->toBe('smtp.example.com');
    })->with([
        'host' => [['smtp_host' => 'smtp.other.com']],
        'port' => [['smtp_port' => 465]],
        'encryption' => [['smtp_encryption' => 'tls']],
        'user name' => [['smtp_username' => 'other@example.com']],
    ]);

    it('removes the whole server when the host is emptied', function () {
        saveMailServer($this->owner)->assertOk();

        actingAsTenantUser($this->owner)
            ->putJson(route('api.settings.mail.update'), ['smtp_host' => ''])
            ->assertOk()
            ->assertJsonPath('data.has_password', false);

        expect(storedMailSetting($this->owner))
            ->smtp_host->toBeNull()
            ->smtp_password->toBeNull()
            ->from_address->toBeNull();
    });

    it('rejects an unsafe or incomplete server', function (array $change, string $field) {
        saveMailServer($this->owner, $change)->assertJsonValidationErrors($field);

        $this->assertDatabaseEmpty('mail_settings');
    })->with([
        'localhost' => [['smtp_host' => '127.0.0.1'], 'smtp_host'],
        'private network' => [['smtp_host' => '192.168.1.10'], 'smtp_host'],
        'cloud metadata' => [['smtp_host' => '169.254.169.254'], 'smtp_host'],
        'with a scheme' => [['smtp_host' => 'smtp://smtp.example.com'], 'smtp_host'],
        'another port' => [['smtp_port' => 3306], 'smtp_port'],
        'no encryption' => [['smtp_encryption' => 'none'], 'smtp_encryption'],
        'no port' => [['smtp_port' => null], 'smtp_port'],
        'no sender' => [['from_address' => ''], 'from_address'],
        'no password' => [['smtp_password' => ''], 'smtp_password'],
    ]);

    it('rejects a name that resolves to a private address', function () {
        fakeDns(['10.0.0.5']);

        saveMailServer($this->owner)->assertJsonValidationErrors('smtp_host');
    });

    it('allows a local server only in the local environment with the setting', function (string $environment, bool $allowed) {
        config()->set('coldchain.mail.allow_private_hosts', true);
        $this->app->detectEnvironment(fn () => $environment);

        $response = saveMailServer($this->owner, [
            'smtp_host' => '127.0.0.1', 'smtp_port' => 1025, 'smtp_encryption' => 'none',
        ]);

        $allowed ? $response->assertOk() : $response->assertJsonValidationErrors(['smtp_host', 'smtp_port', 'smtp_encryption']);
    })->with([
        'local' => ['local', true],
        'production' => ['production', false],
    ]);

    it('keeps each tenant server apart', function () {
        $foreign = MailSetting::factory()->withServer()->create();

        actingAsTenantUser($this->owner)
            ->getJson(route('api.settings.mail.show'))
            ->assertJsonPath('data.smtp_host', null)
            ->assertJsonPath('data.has_password', false);

        saveMailServer($this->owner)->assertOk();

        $this->assertDatabaseHas('mail_settings', ['id' => $foreign->id, 'smtp_host' => 'smtp.example.com']);
        $this->assertDatabaseCount('mail_settings', 2);
    });
});

describe('alert email choices', function () {
    it('emails everyone about every reading until changed', function () {
        actingAsTenantUser($this->owner)
            ->getJson(route('api.settings.alert-emails.show'))
            ->assertOk()
            ->assertJsonPath('data', ['recipients' => 'all', 'repeat_interval_minutes' => 0]);
    });

    it('saves them without touching the mail server', function () {
        saveMailServer($this->owner)->assertOk();

        $this->putJson(route('api.settings.alert-emails.update'), ['recipients' => 'owners', 'repeat_interval_minutes' => 30])
            ->assertOk()
            ->assertJsonPath('data', ['recipients' => 'owners', 'repeat_interval_minutes' => 30]);

        expect(storedMailSetting($this->owner))->smtp_password->toBe('mail-secret');
    });

    it('rejects invalid choices', function (string $field, mixed $value) {
        actingAsTenantUser($this->owner)
            ->putJson(route('api.settings.alert-emails.update'), [
                'recipients' => 'all', 'repeat_interval_minutes' => 0, $field => $value,
            ])
            ->assertJsonValidationErrors($field);
    })->with([
        'unknown recipients' => ['recipients', 'everyone'],
        'negative interval' => ['repeat_interval_minutes', -1],
        'over a week' => ['repeat_interval_minutes', 10081],
        'not a whole number' => ['repeat_interval_minutes', 1.5],
    ]);
});

describe('the company mailer', function () {
    it('connects to the checked address and verifies the certificate by name', function () {
        $setting = MailSetting::factory()->withServer()->make();

        $transport = app(TenantMailer::class)->mailer($setting)->getSymfonyTransport();
        $stream = $transport->getStream();

        expect($stream->getHost())->toBe('93.184.215.14')
            ->and($stream->getPort())->toBe(587)
            ->and($stream->getTimeout())->toBe(10.0)
            ->and($stream->getStreamOptions()['ssl']['peer_name'])->toBe('smtp.example.com')
            ->and($transport->isTlsRequired())->toBeTrue()
            ->and($transport->getUsername())->toBe('alerts@example.com');
    });

    it('does not connect when the name now leads to a private address', function () {
        fakeDns(['127.0.0.1']);
        $setting = MailSetting::factory()->withServer()->make();

        expect(fn () => app(TenantMailer::class)->send('a@example.com', new TestMail(companyForMail()), $setting))
            ->toThrow(MailDeliveryFailed::class, 'The mail server address is not allowed.');
    });

    it('uses the application mailer when the company has no server', function () {
        Mail::fake();

        app(TenantMailer::class)->send('a@example.com', new TestMail(companyForMail()), new MailSetting);

        Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('a@example.com'));
    });

    it('describes a failure without repeating the server message', function (Throwable $cause, string $message) {
        $failure = MailDeliveryFailed::because($cause);

        expect($failure->getMessage())->toBe($message)
            ->and($failure->getPrevious())->toBeNull();
    })->with([
        'wrong password' => [
            new TransportException('Failed to authenticate on SMTP server with username "alerts@example.com".'),
            'The mail server did not accept the user name and password.',
        ],
        'refused' => [new UnexpectedResponseException('550 5.7.1 relay denied for 10.1.1.1', 550), 'The mail server refused the message.'],
        'unreachable' => [
            new TransportException('Connection could not be established with host "10.1.1.1:587"'),
            'Could not connect to the mail server. Check the host, port and encryption.',
        ],
    ]);
});

describe('test email', function () {
    it('sends it to the signed in owner only', function () {
        Mail::fake();
        User::factory()->owner()->create(['tenant_id' => $this->owner->tenant_id]);

        actingAsTenantUser($this->owner)
            ->postJson(route('api.settings.mail.test'), ['email' => 'someone@else.com'])
            ->assertOk()
            ->assertJsonPath('message', "A test email was sent to {$this->owner->email}.");

        Mail::assertSent(TestMail::class, 1);
        Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo($this->owner->email));
    });

    it('says when the email only reached the log', function () {
        Mail::fake();
        config()->set('mail.default', 'log');

        actingAsTenantUser($this->owner)
            ->postJson(route('api.settings.mail.test'))
            ->assertOk()
            ->assertJsonPath('message', 'No mail server is set, so the test email was only written to the application log.');
    });

    it('reports a failure as a validation error', function () {
        $this->mock(TenantMailer::class)
            ->shouldReceive('send')
            ->andThrow(new MailDeliveryFailed('The mail server refused the message.'));

        actingAsTenantUser($this->owner)
            ->postJson(route('api.settings.mail.test'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.mail.0', 'The mail server refused the message.');
    });

    it('allows three test emails a minute', function () {
        Mail::fake();
        actingAsTenantUser($this->owner);

        foreach (range(1, 3) as $attempt) {
            $this->postJson(route('api.settings.mail.test'))->assertOk();
        }

        $this->postJson(route('api.settings.mail.test'))->assertTooManyRequests();
    });
});

/**
 * @return array{name: string, contact_email: null, timezone: string}
 */
function companyForMail(): array
{
    return ['name' => 'Green Pharmacy', 'contact_email' => null, 'timezone' => 'UTC'];
}
