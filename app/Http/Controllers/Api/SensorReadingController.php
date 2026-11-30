<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SensorReadingResource;
use App\Models\Sensor;
use App\Services\ReadingService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SensorReadingController extends Controller
{
    public function __construct(private ReadingService $readingService) {}

    public function index(Sensor $sensor): AnonymousResourceCollection
    {
        return SensorReadingResource::collection($this->readingService->paginateFor($sensor));
    }
}
