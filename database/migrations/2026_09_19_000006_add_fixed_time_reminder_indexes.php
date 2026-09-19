<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('
            CREATE INDEX IF NOT EXISTS therapist_profiles_reminder_mode_time_index
            ON therapist_profiles (reminder_mode, reminder_time)
        ');

        DB::statement("
            CREATE INDEX IF NOT EXISTS appointment_schedules_unsent_scheduled_batch_index
            ON appointment_schedules (therapist_id, date, time)
            WHERE status = 'scheduled'
              AND reminder_sent_at IS NULL
              AND patient_id IS NOT NULL
        ");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS appointment_schedules_unsent_scheduled_batch_index');
        DB::statement('DROP INDEX IF EXISTS therapist_profiles_reminder_mode_time_index');
    }
};
