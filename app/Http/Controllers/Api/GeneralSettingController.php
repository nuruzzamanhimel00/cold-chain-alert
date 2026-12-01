<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GeneralSettingRequest;
use App\Http\Resources\GeneralSettingResource;
use App\Models\GeneralSetting;
use App\Services\GeneralSettingService;
use DateTimeZone;
use Illuminate\Http\JsonResponse;

class GeneralSettingController extends Controller
{
    public function __construct(private GeneralSettingService $settingService) {}

    public function show(): JsonResponse
    {
        return $this->respond($this->settingService->current());
    }

    public function update(GeneralSettingRequest $request): JsonResponse
    {
        return $this->respond($this->settingService->update($request->validated()));
    }

    /**
     * Always 200: the settings exist for every company, saved or not.
     */
    private function respond(GeneralSetting $setting): JsonResponse
    {
        return GeneralSettingResource::make($setting)
            ->additional(['timezones' => DateTimeZone::listIdentifiers()])
            ->response()
            ->setStatusCode(200);
    }
}
