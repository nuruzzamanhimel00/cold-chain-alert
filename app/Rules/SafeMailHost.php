<?php

namespace App\Rules;

use App\Exceptions\UnsafeWebhookUrl;
use App\Services\TenantMailer;
use App\Services\WebhookUrlGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A company's mail server must be a public one, so the settings cannot be used
 * to reach into the application's own network.
 */
class SafeMailHost implements ValidationRule
{
    public function __construct(private WebhookUrlGuard $addressGuard, private TenantMailer $mailer) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->mailer->allowsLocalServers()) {
            return;
        }

        try {
            $this->addressGuard->checkHost((string) $value);
        } catch (UnsafeWebhookUrl) {
            $fail('Enter the host name of a public mail server.');
        }
    }
}
