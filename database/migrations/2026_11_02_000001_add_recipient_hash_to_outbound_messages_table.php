<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HMAC-SHA256 of the recipient's E.164 number (WhatsAppRecipientHash), for the count of unique
 * numbers messaged in the last 24 hours. Existing rows stay null and leave the window in a day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbound_messages', function (Blueprint $table): void {
            $table->char('recipient_hash', 64)->nullable()->after('context_id');

            $table->index(['created_at', 'recipient_hash'], 'outbound_messages_created_recipient_index');
        });
    }

    public function down(): void
    {
        Schema::table('outbound_messages', function (Blueprint $table): void {
            $table->dropIndex('outbound_messages_created_recipient_index');
            $table->dropColumn('recipient_hash');
        });
    }
};
