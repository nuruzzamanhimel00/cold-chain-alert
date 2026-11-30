<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AlertRuleRequest;
use App\Http\Resources\AlertRuleResource;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Services\AlertRuleService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AlertRuleController extends Controller
{
    public function __construct(private AlertRuleService $alertRuleService) {}

    public function index(Sensor $sensor): AnonymousResourceCollection
    {
        return AlertRuleResource::collection($this->alertRuleService->paginate($sensor));
    }

    public function store(AlertRuleRequest $request, Sensor $sensor): AlertRuleResource
    {
        return AlertRuleResource::make($this->alertRuleService->create($sensor, $request->validated()));
    }

    public function update(AlertRuleRequest $request, AlertRule $rule): AlertRuleResource
    {
        return AlertRuleResource::make($this->alertRuleService->update($rule, $request->validated()));
    }

    public function destroy(AlertRule $rule): Response
    {
        $this->alertRuleService->delete($rule);

        return response()->noContent();
    }
}
