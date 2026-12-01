<?php

namespace App\Http\Resources;

use App\Models\MailSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MailSetting */
class AlertEmailSettingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'recipients' => $this->recipients,
            'repeat_interval_minutes' => $this->repeat_interval_minutes,
        ];
    }
}
