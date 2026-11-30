<?php

namespace App\Console\Commands;

use App\Services\OfflineSensorService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sensors:detect-offline')]
#[Description('Send sensor.offline for sensors that stopped sending readings')]
class DetectOfflineSensors extends Command
{
    public function handle(OfflineSensorService $offlineSensors): int
    {
        $offlineSensors->detect();

        return self::SUCCESS;
    }
}
