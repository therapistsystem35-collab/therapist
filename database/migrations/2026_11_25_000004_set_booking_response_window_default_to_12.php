<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * v1.8: a new booking_settings row waits 12 hours for the therapist, not 24. Only the column DEFAULT
 * changes. There is no UPDATE: every row that exists keeps the value it has, the therapist's own
 * choice included. The application default lives in config('booking.response_window_hours').
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE booking_settings ALTER COLUMN response_window_hours SET DEFAULT 12');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE booking_settings ALTER COLUMN response_window_hours SET DEFAULT 24');
    }
};
