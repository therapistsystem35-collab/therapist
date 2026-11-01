<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meta WhatsApp sends share the outbound_messages log with Twilio, so analytics keep one source.
 * Existing rows are Twilio sends. A Meta message id (wamid) is longer than a Twilio SID, and the
 * context ties a later delivery status back to what the message was about (a failed reminder).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_messages', function (Blueprint $table): void {
            $table->string('provider', 20)->default('twilio')->after('channel');
            $table->string('context_type', 40)->nullable()->after('template_key');
            $table->unsignedBigInteger('context_id')->nullable()->after('context_type');
            $table->string('error_title', 255)->nullable()->after('error_code');
            $table->timestamp('read_at')->nullable()->after('delivered_at');
            $table->string('provider_sid', 191)->nullable()->change();

            $table->index(['context_type', 'context_id'], 'outbound_messages_context_index');
        });
    }

    public function down(): void
    {
        Schema::table('outbound_messages', function (Blueprint $table): void {
            $table->dropIndex('outbound_messages_context_index');
            $table->dropColumn(['provider', 'context_type', 'context_id', 'error_title', 'read_at']);
            $table->string('provider_sid', 64)->nullable()->change();
        });
    }
};
