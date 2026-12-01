<?php

namespace App\Http\Requests;

use App\Enums\MailRecipients;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AlertEmailSettingRequest extends FormRequest
{
    /**
     * Get the validation rules for who is emailed about alerts, and how often.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'recipients' => ['required', Rule::enum(MailRecipients::class)],
            // At most a week between two emails about one open alert.
            'repeat_interval_minutes' => ['required', 'integer', 'between:0,10080'],
        ];
    }
}
