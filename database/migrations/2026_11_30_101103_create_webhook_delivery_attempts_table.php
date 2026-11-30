<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The delivery log: one row per attempt. Response bodies are not stored.
     */
    public function up(): void
    {
        Schema::create('webhook_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('webhook_delivery_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt');
            $table->string('status', 10);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('error')->nullable();
            $table->dateTime('next_retry_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['webhook_delivery_id', 'attempt'], 'webhook_attempts_delivery_attempt_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_delivery_attempts');
    }
};
