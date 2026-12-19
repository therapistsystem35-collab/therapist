<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meta refused the patient's number for good (invalid, not on WhatsApp, blocked): no more booking WhatsApp
 * goes to it for this request. `whatsapp_block_code` is the Graph error code when there was one. Add-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->timestamp('whatsapp_blocked_at')->nullable();
            $table->string('whatsapp_block_code', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn(['whatsapp_blocked_at', 'whatsapp_block_code']);
        });
    }
};
