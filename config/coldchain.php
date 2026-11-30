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

];
