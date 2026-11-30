<?php

namespace App\Http\Requests;

use App\Enums\DeliveryStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The filters of the delivery log.
 */
class DeliveryLogRequest extends FormRequest
{
    /**
     * Get the validation rules for the filters. An endpoint of another tenant
     * simply matches nothing.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'endpoint_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(DeliveryStatus::class)],
        ];
    }
}
