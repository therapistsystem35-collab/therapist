<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Renames two appointment statuses in-place:
 *
 *   confirmed → scheduled   (FIX 1 — "Confirmed" was Phase-2 online-booking
 *                            language; in Phase 1 the therapist books, so the
 *                            slot is simply "scheduled" until it happens.)
 *
 *   noshow    → missed      ("Missed" reads more naturally inside the status
 *                            pill and is what the therapist UI now shows.)
 *
 * Both halves run as a single transactional unit so the DB never lingers in
 * a state where the application enum no longer matches the stored rows.
 *
 * The default value of the `status` column is also bumped to 'scheduled' so
 * any row inserted without an explicit status (defensive DB fallback only —
 * the service layer always sets it explicitly) lands on the new value.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement("UPDATE appointment_schedules SET status = 'scheduled' WHERE status = 'confirmed'");
            DB::statement("UPDATE appointment_schedules SET status = 'missed'    WHERE status = 'noshow'");
            DB::statement("ALTER TABLE appointment_schedules ALTER COLUMN status SET DEFAULT 'scheduled'");
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::statement("ALTER TABLE appointment_schedules ALTER COLUMN status SET DEFAULT 'confirmed'");
            DB::statement("UPDATE appointment_schedules SET status = 'noshow'    WHERE status = 'missed'");
            DB::statement("UPDATE appointment_schedules SET status = 'confirmed' WHERE status = 'scheduled'");
        });
    }
};
