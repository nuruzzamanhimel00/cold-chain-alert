<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The alert history. The rule's condition is copied, so later edits to the
     * rule do not rewrite the past.
     */
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_rule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sensor_id')->constrained()->cascadeOnDelete();
            $table->string('state', 10);
            // The first reading that broke the rule.
            $table->dateTime('started_at');
            // The reading at which the rule had been broken for its full duration.
            $table->dateTime('triggered_at');
            // The first reading back within the limit.
            $table->dateTime('ended_at')->nullable();
            $table->decimal('trigger_value', 10, 3);
            $table->string('operator', 1);
            $table->decimal('threshold', 10, 3);
            $table->unsignedInteger('duration_minutes');
            $table->timestamps();

            // Finds a rule's alerts by time and blocks duplicate alerts.
            $table->unique(['alert_rule_id', 'started_at']);
            // The alert history, unfiltered, by state and by sensor.
            $table->index(['tenant_id', 'started_at']);
            $table->index(['tenant_id', 'state', 'started_at']);
            $table->index(['sensor_id', 'started_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
