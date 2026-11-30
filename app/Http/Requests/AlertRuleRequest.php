<?php

namespace App\Http\Requests;

use App\Enums\AlertOperator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AlertRuleRequest extends FormRequest
{
    /**
     * Get the validation rules for creating and updating an alert rule.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'operator' => ['required', Rule::enum(AlertOperator::class)],
            // The precision and range of the database column.
            'threshold' => ['bail', 'required', 'numeric', 'decimal:0,3', 'between:-9999999,9999999'],
            'duration_minutes' => ['required', 'integer', 'between:0,10080'],
        ];
    }
}
