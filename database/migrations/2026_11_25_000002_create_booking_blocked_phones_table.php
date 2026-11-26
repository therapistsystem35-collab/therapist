<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A therapist's own blocklist for online booking (v1.8): one row per (therapist, phone hash).
 *
 * Keyed on the same `phone_hash` as strikes, so a number is recognised in every format. Only the hash
 * is stored, never the number. A block is per therapist and never follows a phone to another clinic.
 * It stops online booking only; a manual booking is never affected.
 *
 * `phone_hint` is the last three digits, so the Booking tab can say which number a row is. It is not
 * enough to reach anyone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_blocked_phones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->char('phone_hash', 64);
            $table->string('phone_hint', 8)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['therapist_id', 'phone_hash'], 'booking_blocked_phones_therapist_phone_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_blocked_phones');
    }
};
