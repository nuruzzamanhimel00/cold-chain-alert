<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sensor_id')->constrained()->cascadeOnDelete();
            $table->string('operator', 1);
            $table->decimal('threshold', 10, 3);
            $table->unsignedInteger('duration_minutes');
            $table->string('state', 10);
            // Readings taken before this are ignored, set when the condition changes.
            $table->dateTime('effective_from')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'sensor_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alert_rules');
    }
};
