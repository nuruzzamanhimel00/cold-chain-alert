<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MailSettingRequest;
use App\Http\Resources\MailSettingResource;
use App\Models\MailSetting;
use App\Services\MailSettingService;
use App\Services\TenantMailer;
use Illuminate\Http\JsonResponse;

class MailSettingController extends Controller
{
    public function __construct(
        private MailSettingService $settingService,
        private TenantMailer $mailer,
    ) {}

    public function show(): JsonResponse
    {
        return $this->respond($this->settingService->current());
    }

    public function update(MailSettingRequest $request): JsonResponse
    {
        return $this->respond($this->settingService->updateServer($request->validated()));
    }

    private function respond(MailSetting $setting): JsonResponse
    {
        return MailSettingResource::make($setting)
            ->additional(['allows_local_servers' => $this->mailer->allowsLocalServers()])
            ->response()
            ->setStatusCode(200);
    }
}
