<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AlertEmailSettingRequest;
use App\Http\Resources\AlertEmailSettingResource;
use App\Models\MailSetting;
use App\Services\MailSettingService;
use Illuminate\Http\JsonResponse;

class AlertEmailSettingController extends Controller
{
    public function __construct(private MailSettingService $settingService) {}

    public function show(): JsonResponse
    {
        return $this->respond($this->settingService->current());
    }

    public function update(AlertEmailSettingRequest $request): JsonResponse
    {
        return $this->respond($this->settingService->updateAlertEmails($request->validated()));
    }

    private function respond(MailSetting $setting): JsonResponse
    {
        return AlertEmailSettingResource::make($setting)->response()->setStatusCode(200);
    }
}
