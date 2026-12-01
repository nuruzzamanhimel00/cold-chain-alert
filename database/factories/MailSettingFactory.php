<?php

namespace Database\Factories;

use App\Enums\SmtpEncryption;
use App\Models\MailSetting;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MailSetting>
 */
class MailSettingFactory extends Factory
{
    /**
     * Define the model's default state: the application's mailer, everyone emailed.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
        ];
    }

    /**
     * The tenant sends through its own mail server.
     */
    public function withServer(): static
    {
        return $this->state([
            'smtp_host' => 'smtp.example.com',
            'smtp_port' => 587,
            'smtp_encryption' => SmtpEncryption::StartTls,
            'smtp_username' => 'alerts@example.com',
            'smtp_password' => 'mail-secret',
            'from_address' => 'alerts@example.com',
            'from_name' => 'Cold chain',
        ]);
    }
}
