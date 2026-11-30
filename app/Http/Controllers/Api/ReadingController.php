<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReadingRequest;
use App\Services\ReadingService;
use Illuminate\Http\JsonResponse;

class ReadingController extends Controller
{
    public function __construct(private ReadingService $readingService) {}

    public function store(StoreReadingRequest $request): JsonResponse
    {
        $this->readingService->accept($request->validated());

        return response()->json(['message' => 'Reading accepted.'], 202);
    }
}
