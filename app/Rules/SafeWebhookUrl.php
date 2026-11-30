<?php

namespace App\Rules;

use App\Exceptions\UnsafeWebhookUrl;
use App\Services\WebhookUrlGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class SafeWebhookUrl implements ValidationRule
{
    public function __construct(private WebhookUrlGuard $urlGuard) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $this->urlGuard->check((string) $value);
        } catch (UnsafeWebhookUrl $exception) {
            $fail($exception->getMessage());
        }
    }
}
