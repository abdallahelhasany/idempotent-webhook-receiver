<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->string('provider', 40);
            $table->string('event_id', 191);
            $table->string('event_type', 120);
            $table->string('resource_id', 191)->nullable();
            $table->unsignedBigInteger('sequence')->nullable();
            $table->json('payload');
            $table->string('status', 20);
            $table->string('outcome', 40)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts');
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('dead_lettered_at')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->unsignedInteger('replay_count')->default(0);
            $table->unsignedBigInteger('replayed_by')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            // The idempotency guarantee lives here, not in application code.
            $table->unique(['provider', 'event_id']);
            $table->index(['status', 'next_attempt_at']);
            $table->index('received_at');
        });

        Schema::create('webhook_attempts', function (Blueprint $table) {
            $table->id();
            $table->char('webhook_event_id', 26);
            $table->unsignedSmallInteger('cycle')->default(0);
            $table->unsignedSmallInteger('number');
            $table->string('status', 12);
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->foreign('webhook_event_id')->references('id')->on('webhook_events')->cascadeOnDelete();
            $table->index('webhook_event_id');
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->char('webhook_event_id', 26)->nullable();
            $table->string('outcome', 30);
            $table->string('reason')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->foreign('webhook_event_id')->references('id')->on('webhook_events')->cascadeOnDelete();
            $table->index(['provider', 'outcome']);
            $table->index('received_at');
        });

        Schema::create('resource_states', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->string('resource_id', 191);
            $table->string('state', 60);
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->string('last_event_id', 191)->default('');
            $table->timestamps();

            $table->unique(['provider', 'resource_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_states');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_attempts');
        Schema::dropIfExists('webhook_events');
    }
};
