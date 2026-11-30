<?php

namespace App\Http\Requests;

use App\Enums\AlertState;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The filters of the alert history.
 */
class AlertHistoryRequest extends FormRequest
{
    /**
     * Get the validation rules for the filters. The date range applies to the
     * time an alert started.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', Rule::when($this->filled('from'), 'after_or_equal:from')],
            // The device ID. An unknown one simply matches nothing.
            'sensor_id' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::enum(AlertState::class)->only([AlertState::Alerting, AlertState::Resolved])],
        ];
    }
}
