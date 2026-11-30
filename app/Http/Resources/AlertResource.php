<?php

namespace App\Http\Resources;

use App\Models\Alert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Alert */
class AlertResource extends JsonResource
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
            'state' => $this->state,
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'triggered_at' => $this->triggered_at->toIso8601ZuluString(),
            'ended_at' => $this->ended_at?->toIso8601ZuluString(),
            'trigger_value' => $this->trigger_value,
            // The rule's condition at the time of the alert.
            'rule_id' => $this->alert_rule_id,
            'operator' => $this->operator,
            'threshold' => $this->threshold,
            'duration_minutes' => $this->duration_minutes,
            'sensor' => [
                'id' => $this->sensor->id,
                'sensor_id' => $this->sensor->external_id,
                'name' => $this->sensor->name,
                'unit' => $this->sensor->unit,
            ],
        ];
    }
}
