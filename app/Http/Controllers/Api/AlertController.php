<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AlertHistoryRequest;
use App\Http\Resources\AlertResource;
use App\Services\AlertService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AlertController extends Controller
{
    public function __construct(private AlertService $alertService) {}

    public function index(AlertHistoryRequest $request): AnonymousResourceCollection
    {
        return AlertResource::collection($this->alertService->paginate($request->validated())->withQueryString());
    }
}
