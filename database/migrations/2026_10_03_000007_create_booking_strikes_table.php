<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One recorded no-show per (therapist, phone) (spec 16.6, 14).
 *
 * Keyed on `appointment_schedule_id` UNIQUE, so marking the same appointment
 * Missed twice cannot add two strikes, and un-marking it removes exactly one.
 * CASCADE because a deleted appointment has no no-show to account for.
 *
 * Strikes are scoped per therapist: a block on one clinic never follows the
 * patient to another (spec 14.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_strikes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->char('phone_hash', 64);
            $table->foreignId('appointment_schedule_id')
                ->unique()
                ->constrained('appointment_schedules')
                ->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['therapist_id', 'phone_hash'], 'booking_strikes_therapist_phone_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_strikes');
    }
};
