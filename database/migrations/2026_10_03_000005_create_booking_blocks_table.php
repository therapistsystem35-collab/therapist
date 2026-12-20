<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dates and partial days closed to online booking (spec 16.4, 5.2).
 *
 * `therapist_location_id` null means the block covers every location.
 * Both times null = full day(s); both set = a partial-day window. One set and
 * one null is meaningless, so a CHECK rejects it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('therapist_location_id')->nullable()->constrained('therapist_locations')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('label', 100)->nullable();
            $table->timestamps();

            $table->index(['therapist_id', 'start_date', 'end_date'], 'booking_blocks_therapist_range_index');
        });

        DB::statement('
            ALTER TABLE booking_blocks
            ADD CONSTRAINT booking_blocks_start_before_or_equal_end
            CHECK (start_date <= end_date)
        ');

        // Both null (full day) or both set (partial day). Never one of each.
        DB::statement('
            ALTER TABLE booking_blocks
            ADD CONSTRAINT booking_blocks_times_both_or_neither
            CHECK (
                (start_time IS NULL AND end_time IS NULL)
                OR (start_time IS NOT NULL AND end_time IS NOT NULL)
            )
        ');

        // A partial-day window must not be inverted.
        DB::statement('
            ALTER TABLE booking_blocks
            ADD CONSTRAINT booking_blocks_start_time_before_end_time
            CHECK (start_time IS NULL OR start_time < end_time)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_blocks');
    }
};
