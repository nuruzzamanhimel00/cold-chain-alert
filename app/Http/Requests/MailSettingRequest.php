<?php

namespace App\Http\Requests;

use App\Enums\SmtpEncryption;
use App\Rules\SafeMailHost;
use App\Services\MailSettingService;
use App\Services\TenantMailer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MailSettingRequest extends FormRequest
{
    /**
     * Get the validation rules for the company's mail server. Without a host the
     * application's mailer is used and nothing else is needed.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(SafeMailHost $safeHost, TenantMailer $mailer, MailSettingService $settings): array
    {
        $local = $mailer->allowsLocalServers();
        $encryptions = $local ? SmtpEncryption::cases() : [SmtpEncryption::Tls, SmtpEncryption::StartTls];

        return [
            'smtp_host' => ['bail', 'nullable', 'string', 'max:255', $safeHost],
            'smtp_port' => [
                'bail', 'nullable', 'required_with:smtp_host', 'integer', 'between:1,65535',
                Rule::when(! $local, [Rule::in(config()->array('coldchain.mail.ports'))]),
            ],
            'smtp_encryption' => [
                'nullable', 'required_with:smtp_host', Rule::enum(SmtpEncryption::class)->only($encryptions),
            ],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => [
                'nullable', Rule::requiredIf(fn () => $this->needsPassword($settings)), 'string', 'max:255',
            ],
            'from_address' => ['nullable', 'required_with:smtp_host', 'string', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $ports = implode(', ', config()->array('coldchain.mail.ports'));

        return [
            'smtp_port.in' => "Use one of the mail ports {$ports}.",
            'smtp_password.required' => 'Enter the password for this mail server.',
        ];
    }

    /**
     * A user name needs a password. The stored one is only kept for the same
     * server and account, so it is never sent anywhere new.
     */
    private function needsPassword(MailSettingService $settings): bool
    {
        if (! $this->filled('smtp_host') || ! $this->filled('smtp_username')) {
            return false;
        }

        $current = $settings->current();

        return $current->smtp_password === null
            || Str::lower($this->string('smtp_host')->toString()) !== Str::lower((string) $current->smtp_host)
            || $this->integer('smtp_port') !== $current->smtp_port
            || $this->input('smtp_username') !== $current->smtp_username
            || $this->input('smtp_encryption') !== $current->smtp_encryption?->value;
    }
}
