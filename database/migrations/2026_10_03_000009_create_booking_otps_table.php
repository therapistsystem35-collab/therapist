<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phone verification codes for the public booking flow (spec 16.8, decision 6).
 *
 * A DB table rather than Redis, mirroring the existing password-recovery OTP
 * (hashed code + expiry + attempt counter on `users`). The booking flow cannot
 * reuse those columns because a public booker has no `users` row yet.
 *
 * Only the code hash is stored, never the code. `attempts` is incremented inside
 * a transaction so "5 wrong attempts then invalidate" cannot be raced.
 * Cooldowns and per-phone / per-IP send quotas live in Redis rate limiters, not
 * here. Rows older than 24 hours are deleted by the daily purge job.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_otps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->char('phone_hash', 64);
            $table->string('code_hash', 255);
            $table->smallInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['phone_hash', 'therapist_id', 'expires_at'], 'booking_otps_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_otps');
    }
};
