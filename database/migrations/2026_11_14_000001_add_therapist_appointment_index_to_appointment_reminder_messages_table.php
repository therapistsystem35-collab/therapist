<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The therapist Reminders page's Past tab: one therapist's rows, limited to a recent appointment
 * date range (Last 7 / 30 days), newest appointment first. The table only had
 * (therapist_id, occurred_at), which cannot bound or order by the appointment date. Key order
 * follows the query: therapist_id is an equality, appointment_date carries the range, and both
 * date and time are DESC NULLS LAST to match the page's ORDER BY, so a page can be read in index
 * order. Plain CREATE INDEX (not CONCURRENTLY): migrations run in a transaction, and the table is
 * small and new.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE INDEX IF NOT EXISTS arm_therapist_appointment_index ON appointment_reminder_messages '
            .'(therapist_id, appointment_date DESC NULLS LAST, appointment_time DESC NULLS LAST)',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS arm_therapist_appointment_index');
    }
};
