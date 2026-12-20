<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-location booking configuration (spec 16.2b).
 *
 * `offered` controls whether a location accepts online booking; a location is
 * "inactive" when it is soft-deleted (decision 9), so this flag is about intent,
 * not lifecycle. `capacity` is how many patients the therapist takes at the same
 * time at that location, 1 to 10, enforced by a CHECK.
 *
 * Note the deliberate key-space mix: `therapist_id` is `users.id` while
 * `therapist_location_id` is `therapist_locations.id`, whose own FK points at
 * `therapist_profiles.id`. No composite FK can express "this location belongs to
 * this therapist", so Actions validate it through the profile hop (spec 5.4.6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_location_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('therapist_location_id')->constrained('therapist_locations')->cascadeOnDelete();
            $table->boolean('offered')->default(true);
            $table->smallInteger('capacity')->default(1);
            $table->timestamps();

            $table->unique(['therapist_id', 'therapist_location_id'], 'booking_location_settings_therapist_location_unique');
        });

        DB::statement('
            ALTER TABLE booking_location_settings
            ADD CONSTRAINT booking_location_settings_capacity_range
            CHECK (capacity >= 1 AND capacity <= 10)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_location_settings');
    }
};
