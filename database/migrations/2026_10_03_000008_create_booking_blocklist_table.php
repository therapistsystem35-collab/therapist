<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phones the therapist blocked from online booking (spec 16.7, 14.5).
 *
 * Per therapist, so blocking never leaks across clinics. `created_by` is the
 * acting therapist, SET NULL so a deleted user does not erase the block itself.
 * Blocks never affect manual booking by the therapist (spec 14.6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_blocklist', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->char('phone_hash', 64);
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['therapist_id', 'phone_hash'], 'booking_blocklist_therapist_phone_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_blocklist');
    }
};
