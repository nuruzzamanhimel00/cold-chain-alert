<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One row per event and endpoint. It is the only record of what still has
     * to be sent; queued jobs can be lost and created again from it.
     */
    public function up(): void
    {
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('webhook_endpoint_id')->constrained()->cascadeOnDelete();
            // The same for every endpoint and every attempt of an event.
            $table->string('event_id', 40);
            $table->string('event_type', 40);
            // The exact request body.
            $table->text('payload');
            $table->string('status', 10);
            $table->unsignedInteger('attempt_count')->default(0);
            $table->unsignedInteger('max_attempts');
            $table->dateTime('next_retry_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            // Reserves the delivery for one queued job until the lease ends.
            $table->string('lock_token', 40)->nullable();
            $table->dateTime('locked_until')->nullable();
            $table->timestamps();

            $table->unique(['webhook_endpoint_id', 'event_id']);
            // The delivery log: all, by status and by endpoint, newest first.
            $table->index('tenant_id');
            $table->index(['tenant_id', 'status']);
            $table->index('webhook_endpoint_id');
            // The dispatcher: an endpoint's next due delivery, and whether one is in flight.
            $table->index(['webhook_endpoint_id', 'status', 'next_retry_at'], 'webhook_deliveries_endpoint_due_index');
            $table->index(['webhook_endpoint_id', 'status', 'locked_until'], 'webhook_deliveries_endpoint_lease_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
    }
};
