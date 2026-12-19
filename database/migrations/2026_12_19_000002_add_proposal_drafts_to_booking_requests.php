<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A proposed time is a draft for a few minutes before its one WhatsApp goes out. `proposal_dispatch_at` is when
 * it goes, `proposal_version` counts the edits (a stale send does nothing), `proposals_sent` counts the
 * messages sent, and `sent_proposed_*` is the time the patient last received. `original_slot_lost` marks a
 * request whose own time was taken while a proposal was open. Add-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->timestamp('proposal_dispatch_at')->nullable();
            $table->unsignedInteger('proposal_version')->default(0);
            $table->unsignedSmallInteger('proposals_sent')->default(0);
            $table->date('sent_proposed_date')->nullable();
            $table->time('sent_proposed_start_time')->nullable();
            $table->boolean('original_slot_lost')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn(['proposal_dispatch_at', 'proposal_version', 'proposals_sent', 'sent_proposed_date', 'sent_proposed_start_time', 'original_slot_lost']);
        });
    }
};
