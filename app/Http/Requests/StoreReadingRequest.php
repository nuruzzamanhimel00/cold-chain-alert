<?php

namespace App\Http\Requests;

use App\Models\Sensor;
use App\Models\Tenant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A reading sent by a sensor. The API key has already identified the tenant.
 */
class StoreReadingRequest extends FormRequest
{
    /** ISO 8601 with a time zone, such as 2026-11-26T19:05:00Z. */
    private const TIMESTAMP_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';

    /**
     * Get the validation rules for a sensor reading.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sensor_id' => [
                'bail', 'required', 'string', 'max:100',
                // Another tenant's sensor ID is reported exactly like an unknown one.
                Rule::exists(Sensor::class, 'external_id')
                    ->where('tenant_id', Tenant::currentId())
                    ->withoutTrashed(),
            ],
            // Limited to what the database column can hold.
            'value' => ['bail', 'required', 'numeric', 'between:-9999999,9999999'],
            // Optional: a reading without one is dated when the API receives it.
            'timestamp' => [
                'bail', 'sometimes', 'required', 'string',
                'regex:'.self::TIMESTAMP_PATTERN,
                'date',
                'after_or_equal:2000-01-01T00:00:00Z',
                'before_or_equal:'.now()->addMinutes(5)->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sensor_id.exists' => 'This sensor ID is not registered.',
            'timestamp.regex' => 'The timestamp must be ISO 8601 with a time zone, such as 2026-11-26T19:05:00Z.',
            'timestamp.before_or_equal' => 'The timestamp must not be more than 5 minutes in the future.',
        ];
    }
}
