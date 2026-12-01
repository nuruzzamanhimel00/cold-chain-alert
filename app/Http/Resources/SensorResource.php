<?php

namespace App\Http\Resources;

use App\Models\AlertRule;
use App\Models\Sensor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Sensor */
class SensorResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sensor_id' => $this->external_id,
            'name' => $this->name,
            'location' => $this->location,
            'unit' => $this->unit,
            'offline_after_minutes' => $this->offline_after_minutes,
            'status' => $this->isOnline() ? 'online' : 'offline',
            'latest_reading' => $this->last_reading_at === null ? null : [
                'value' => $this->last_reading_value,
                'recorded_at' => $this->last_reading_at->toIso8601ZuluString(),
            ],
            'alert_rules' => $this->whenLoaded('alertRules', fn () => $this->alertRules->map(
                fn (AlertRule $rule) => [
                    ...AlertRuleResource::make($rule)->resolve($request),
                    'seconds_until_alert' => $rule->secondsUntilAlert,
                ],
            )),
        ];
    }
}
