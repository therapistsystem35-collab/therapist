<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A timed block may now span several dates (spec 5.2): one stretch from its start date and time to its
 * end date and time, so Monday 14:00 to Wednesday 10:00 has an end time before its start time. The old
 * CHECK compared the times alone; the new one compares the whole start and end. A block on one date
 * still needs its end time after its start time.
 *
 * Constraint only: no row is read or rewritten. Every existing timed row has start_time < end_time,
 * so it passes the new check as it passed the old one. The rollback puts the old check back NOT VALID,
 * so it never fails on a block saved across dates in the meantime and still guards new rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE booking_blocks DROP CONSTRAINT IF EXISTS booking_blocks_start_time_before_end_time');

        DB::statement('
            ALTER TABLE booking_blocks
            ADD CONSTRAINT booking_blocks_timed_end_after_start
            CHECK (start_time IS NULL OR start_date < end_date OR start_time < end_time)
        ');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE booking_blocks DROP CONSTRAINT IF EXISTS booking_blocks_timed_end_after_start');

        DB::statement('
            ALTER TABLE booking_blocks
            ADD CONSTRAINT booking_blocks_start_time_before_end_time
            CHECK (start_time IS NULL OR start_time < end_time) NOT VALID
        ');
    }
};
