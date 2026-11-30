<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SensorApiKeyService;
use Illuminate\Http\JsonResponse;

class SensorApiKeyController extends Controller
{
    public function __construct(private SensorApiKeyService $sensorApiKeyService) {}

    public function store(): JsonResponse
    {
        return response()->json(
            ['data' => ['api_key' => $this->sensorApiKeyService->generate()]],
            201,
        );
    }
}
