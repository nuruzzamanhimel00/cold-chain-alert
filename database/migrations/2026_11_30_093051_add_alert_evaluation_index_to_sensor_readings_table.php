<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Alert evaluation searches a sensor's readings by time for the nearest
     * value within a limit. This index answers that without reading the rows.
     */
    public function up(): void
    {
        Schema::table('sensor_readings', function (Blueprint $table) {
            $table->index(['sensor_id', 'recorded_at', 'value', 'tenant_id'], 'sensor_readings_evaluation_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sensor_readings', function (Blueprint $table) {
            $table->dropIndex('sensor_readings_evaluation_index');
        });
    }
};
