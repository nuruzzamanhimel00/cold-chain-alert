<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A copy of the newest reading, so listing sensors never reads the
     * readings table.
     */
    public function up(): void
    {
        Schema::table('sensors', function (Blueprint $table) {
            $table->dateTime('last_reading_at')->nullable()->after('offline_after_minutes');
            $table->decimal('last_reading_value', 10, 3)->nullable()->after('last_reading_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sensors', function (Blueprint $table) {
            $table->dropColumn(['last_reading_at', 'last_reading_value']);
        });
    }
};
