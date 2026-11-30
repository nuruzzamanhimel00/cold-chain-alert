<?php

use App\Console\Commands\DispatchDueWebhooks;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Retries become due at any moment, so look for them often.
Schedule::command(DispatchDueWebhooks::class)->everyTenSeconds()->withoutOverlapping(1);
