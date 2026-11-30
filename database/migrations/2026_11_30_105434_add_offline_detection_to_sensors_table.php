<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Existing sensors get a deadline too, so they are watched from now on.
     */
    public function up(): void
    {
        Schema::table('sensors', function (Blueprint $table) {
            // When the sensor counts as offline unless a newer reading arrives.
            $table->dateTime('offline_deadline_at')->nullable()->after('last_reading_value');
            // Set while an outage has been reported and is not over.
            $table->dateTime('offline_since')->nullable()->after('offline_deadline_at');

            // Finds the sensors that are overdue and not yet reported.
            $table->index(['offline_since', 'offline_deadline_at']);
        });

        DB::table('sensors')->chunkById(500, function ($sensors) {
            foreach ($sensors as $sensor) {
                $from = CarbonImmutable::parse($sensor->last_reading_at ?? $sensor->created_at ?? now());

                DB::table('sensors')->where('id', $sensor->id)->update([
                    'offline_deadline_at' => $from->addMinutes($sensor->offline_after_minutes),
                ]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sensors', function (Blueprint $table) {
            $table->dropIndex(['offline_since', 'offline_deadline_at']);
            $table->dropColumn(['offline_deadline_at', 'offline_since']);
        });
    }
};
