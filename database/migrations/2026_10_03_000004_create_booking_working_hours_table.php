<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Weekly recurring online-booking windows per location (spec 16.3).
 *
 * `weekday` is 0 to 6 with 0 = Sunday, matching the spec. Ranges are wall clocks
 * in the practice zone, like `appointment_schedules.time`.
 *
 * `start_time < end_time` is a CHECK, so no overnight range can be stored. The
 * no-overlap rule (per therapist + location + weekday) needs to compare rows and
 * is validated in SaveWorkingHoursAction, not here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_working_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('therapist_location_id')->constrained('therapist_locations')->cascadeOnDelete();
            $table->smallInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();

            $table->index(['therapist_id', 'therapist_location_id', 'weekday'], 'booking_working_hours_lookup_index');
        });

        DB::statement('
            ALTER TABLE booking_working_hours
            ADD CONSTRAINT booking_working_hours_weekday_range
            CHECK (weekday >= 0 AND weekday <= 6)
        ');

        DB::statement('
            ALTER TABLE booking_working_hours
            ADD CONSTRAINT booking_working_hours_start_before_end
            CHECK (start_time < end_time)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_working_hours');
    }
};
