<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append only: every step of a reminder message (queued, deferred, accepted, rejected, the Meta
 * statuses, button replies). occurred_at is Meta's timestamp for webhook events, so a late event
 * still lands in its true place. dedupe_key makes a repeated webhook delivery a no-op. raw is the
 * Meta object without the phone, encrypted, and cleared after the raw payload retention.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_reminder_message_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('appointment_reminder_messages')->cascadeOnDelete();
            $table->string('type', 20);
            $table->timestamp('occurred_at');
            $table->timestamp('received_at');
            $table->string('error_code', 32)->nullable();
            $table->string('error_title', 255)->nullable();
            $table->text('error_message')->nullable();
            $table->text('error_details')->nullable();
            $table->string('button_text', 255)->nullable();
            $table->string('button_payload', 255)->nullable();
            $table->json('detail')->nullable();
            $table->text('raw')->nullable();
            $table->char('dedupe_key', 64)->unique();
            $table->timestamps();

            $table->index(['message_id', 'occurred_at'], 'arme_message_occurred_index');
            $table->index(['type', 'created_at'], 'arme_type_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_reminder_message_events');
    }
};
