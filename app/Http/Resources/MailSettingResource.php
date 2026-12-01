<?php

namespace App\Http\Resources;

use App\Models\MailSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MailSetting */
class MailSettingResource extends JsonResource
{
    /**
     * Transform the resource into an array. The password is never returned.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'smtp_host' => $this->smtp_host,
            'smtp_port' => $this->smtp_port,
            'smtp_encryption' => $this->smtp_encryption,
            'smtp_username' => $this->smtp_username,
            'has_password' => $this->smtp_password !== null,
            'from_address' => $this->from_address,
            'from_name' => $this->from_name,
        ];
    }
}
