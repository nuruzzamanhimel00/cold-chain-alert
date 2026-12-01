<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SensorRequest;
use App\Http\Resources\SensorResource;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Services\SensorService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SensorController extends Controller
{
    public function __construct(private SensorService $sensorService) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        // Rules are the owners' business, so only they get them with the list.
        $withRules = (bool) $request->user()?->can('viewAny', AlertRule::class);

        return SensorResource::collection($this->sensorService->paginate($withRules));
    }

    public function store(SensorRequest $request): SensorResource
    {
        return SensorResource::make($this->sensorService->create($request->validated()));
    }

    public function show(Sensor $sensor): SensorResource
    {
        return SensorResource::make($sensor);
    }

    public function update(SensorRequest $request, Sensor $sensor): SensorResource
    {
        return SensorResource::make($this->sensorService->update($sensor, $request->validated()));
    }

    public function destroy(Sensor $sensor): Response
    {
        $this->sensorService->delete($sensor);

        return response()->noContent();
    }
}
