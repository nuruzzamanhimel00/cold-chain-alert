<?php

namespace App\Services;

use App\Exceptions\MailDeliveryFailed;
use App\Mail\TestMail;
use App\Models\MailSetting;
use App\Models\User;
use Illuminate\Support\Arr;

/**
 * Setting queries are limited to the current tenant by the model's global scope.
 */
class MailSettingService
{
    /** Every column of the company's own mail server, when it has none. */
    private const NO_SERVER = [
        'smtp_host' => null,
        'smtp_port' => null,
        'smtp_encryption' => null,
        'smtp_username' => null,
        'smtp_password' => null,
        'from_address' => null,
        'from_name' => null,
    ];

    public function __construct(
        private TenantMailer $mailer,
        private GeneralSettingService $generalSettings,
    ) {}

    /**
     * The current tenant's settings; unsaved while none were stored.
     */
    public function current(): MailSetting
    {
        return MailSetting::query()->first() ?? new MailSetting;
    }

    /**
     * Save the company's mail server. Without a host it is removed. An empty
     * password keeps the stored one; without a user name there is none.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateServer(array $data): MailSetting
    {
        $server = [...self::NO_SERVER, ...Arr::only($data, array_keys(self::NO_SERVER))];

        if (blank($server['smtp_host'])) {
            $server = self::NO_SERVER;
        } elseif (filled($server['smtp_username']) && blank($server['smtp_password'])) {
            unset($server['smtp_password']);
        } elseif (blank($server['smtp_username'])) {
            $server['smtp_password'] = null;
        }

        return MailSetting::query()->updateOrCreate([], $server);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAlertEmails(array $data): MailSetting
    {
        return MailSetting::query()->updateOrCreate([], Arr::only($data, ['recipients', 'repeat_interval_minutes']));
    }

    /**
     * Send a test email to the user with the saved settings.
     *
     * @throws MailDeliveryFailed
     */
    public function sendTest(User $user): void
    {
        $this->mailer->send($user->email, new TestMail($this->generalSettings->forMail()), $this->current());
    }
}
