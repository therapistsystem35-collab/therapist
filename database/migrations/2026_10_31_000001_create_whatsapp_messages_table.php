<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per message the Meta WhatsApp Cloud API accepted, keyed by its wamid, so the status
 * webhook can record sent, delivered, read and failed. No phone number and no message text:
 * only a sha256 of the E.164 number and a masked form for support.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 20);
            $table->string('provider_message_id', 191)->unique();
            $table->string('template', 64)->nullable();
            $table->char('recipient_hash', 64);
            $table->string('recipient_masked', 32);
            $table->string('context_type', 40)->nullable();
            $table->unsignedBigInteger('context_id')->nullable();
            $table->string('status', 20)->default('accepted');
            $table->string('error_code', 20)->nullable();
            $table->string('error_title', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['context_type', 'context_id']);
            $table->index('recipient_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
