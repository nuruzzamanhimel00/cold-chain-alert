<?php

namespace App\Jobs;

use App\Services\ReadingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Tries;

/**
 * Stores one accepted reading.
 *
 * Laravel's context carries the tenant from the request to the worker. The
 * sensor already got a 202 response, so failures are retried; processing the
 * same reading twice is harmless.
 */
#[Queue('readings')]
#[Tries(5)]
#[Backoff([5, 30, 120, 600])]
class ProcessReading implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $sensorId,
        public float $value,
        public CarbonImmutable $recordedAt,
    ) {}

    public function handle(ReadingService $readingService): void
    {
        $readingService->record($this->sensorId, $this->value, $this->recordedAt);
    }
}
