<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who holds an online booked appointment now, when the clinic moved it to another patient. The request
 * stays the intake record of whoever asked (`phone_hash`); the upcoming limit and the no-show strikes
 * follow the appointment's current patient instead.
 *
 * `holder_changed_at` null: the requester still holds it. Set: the appointment belongs to another patient,
 * whose phone hash is `holder_phone_hash` (null when that patient has no phone to key by).
 *
 * Additive. Existing rows read null and null, which is what they are: nobody has moved them yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->char('holder_phone_hash', 64)->nullable();
            $table->timestamp('holder_changed_at')->nullable();
            $table->index(['therapist_id', 'holder_phone_hash'], 'booking_requests_therapist_holder_phone_index');
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropIndex('booking_requests_therapist_holder_phone_index');
            $table->dropColumn(['holder_phone_hash', 'holder_changed_at']);
        });
    }
};
