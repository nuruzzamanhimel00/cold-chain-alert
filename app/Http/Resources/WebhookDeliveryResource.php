<?php

namespace App\Http\Resources;

use App\Models\WebhookDelivery;
use App\Models\WebhookDeliveryAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebhookDelivery */
class WebhookDeliveryResource extends JsonResource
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
            'event_id' => $this->event_id,
            'event_type' => $this->event_type,
            'status' => $this->status,
            'attempt_count' => $this->attempt_count,
            'next_retry_at' => $this->next_retry_at?->toIso8601ZuluString(),
            'delivered_at' => $this->delivered_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'endpoint' => [
                'id' => $this->endpoint->id,
                'url' => $this->endpoint->url,
                'is_deleted' => $this->endpoint->trashed(),
            ],
            'attempts' => $this->attempts->map(fn (WebhookDeliveryAttempt $attempt) => [
                'attempt' => $attempt->attempt,
                'status' => $attempt->status,
                'response_code' => $attempt->response_code,
                'error' => $attempt->error,
                'next_retry_at' => $attempt->next_retry_at?->toIso8601ZuluString(),
                'attempted_at' => $attempt->created_at?->toIso8601ZuluString(),
            ]),
        ];
    }
}
