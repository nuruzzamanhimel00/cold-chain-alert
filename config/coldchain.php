<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reading Ingestion
    |--------------------------------------------------------------------------
    |
    | How many readings the sensors of one tenant may send per minute.
    |
    */

    'readings_per_minute' => (int) env('READINGS_PER_MINUTE', 600),

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | "backoff_seconds" is the wait before each retry. At least 5 retries are
    | always made; the last wait repeats if fewer values are given.
    |
    | "allow_private_urls" lets endpoints point to localhost and private
    | networks. It has an effect only when APP_ENV is "local".
    |
    */

    'webhooks' => [
        'timeout_seconds' => 5,
        'backoff_seconds' => array_map('intval', explode(',', (string) env('WEBHOOK_BACKOFF_SECONDS', '30,60,120,240,480'))),
        'allow_private_urls' => (bool) env('WEBHOOK_ALLOW_PRIVATE_URLS', false),
    ],

];
