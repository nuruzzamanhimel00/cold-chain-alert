<?php

namespace App\Http\Requests;

use App\Models\Sensor;
use App\Models\Tenant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SensorRequest extends FormRequest
{
    /**
     * Get the validation rules for creating and updating a sensor.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sensor_id' => [
                'required', 'string', 'max:100', 'alpha_dash:ascii',
                // Validation queries skip model scopes, so filter by tenant here.
                Rule::unique(Sensor::class, 'external_id')
                    ->where('tenant_id', Tenant::currentId())
                    ->ignore($this->route('sensor')),
            ],
            'name' => ['required', 'string', 'max:255'],
            'location' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:20'],
            'offline_after_minutes' => ['required', 'integer', 'between:1,10080'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sensor_id.unique' => 'This sensor ID is already used, possibly by a deleted sensor.',
        ];
    }
}
