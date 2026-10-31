<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the therapist was told that a pending request expires soon (config booking.expiry_nudge_*). Set
 * once, under the booking lock, by NudgeExpiringBookingRequestsAction, so the notice is never sent twice,
 * whatever runs the sweep or how often.
 *
 * Additive. Existing rows read null: no notice was sent for them, and only requests still pending inside
 * the window are ever nudged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->timestamp('nudged_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn('nudged_at');
        });
    }
};
