<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meta webhook statuses and button taps for a wamid outbound_messages has no row for yet: the
 * status beat the insert, or the insert failed. Applied when a row with that wamid is inserted,
 * by a live send or by whatsapp:backfill-log. The raw object is cleared after the same 30 days
 * as the reminder log's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_orphan_events', function (Blueprint $table): void {
            $table->id();
            $table->string('wamid', 191);
            $table->string('type', 20);
            $table->timestamp('occurred_at');
            $table->string('error_code', 32)->nullable();
            $table->string('error_title', 255)->nullable();
            $table->text('error_message')->nullable();
            $table->text('error_details')->nullable();
            $table->string('pricing_category', 40)->nullable();
            $table->boolean('billable')->nullable();
            $table->string('button_text', 255)->nullable();
            $table->text('raw')->nullable();
            $table->char('dedupe_key', 64)->unique();
            $table->timestamps();

            $table->index(['wamid', 'occurred_at'], 'wa_orphan_wamid_occurred_index');
            $table->index('created_at', 'wa_orphan_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_orphan_events');
    }
};
