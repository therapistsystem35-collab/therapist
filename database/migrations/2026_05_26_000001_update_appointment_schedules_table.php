<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // ── Re-point therapist_id from users.id to therapist_profiles.id ──
        // The original migration constrained therapist_id to users — a leak
        // from the pre-profile data model. Every new code path expects this
        // column to reference therapist_profiles.id, so we drop the legacy
        // FK and re-add the correct one in a single shot.
        if (Schema::hasColumn('appointment_schedules', 'therapist_id')) {
            DB::statement('
                ALTER TABLE appointment_schedules
                DROP CONSTRAINT IF EXISTS appointment_schedules_therapist_id_foreign
            ');
        }

        Schema::table('appointment_schedules', function (Blueprint $table) {

            // ── therapist_id — direct FK, required for scoping ────────────
            // appointments belong directly to a therapist
            // do NOT scope through patient → therapist
            if (! Schema::hasColumn('appointment_schedules', 'therapist_id')) {
                $table->foreignId('therapist_id')
                      ->after('id')
                      ->constrained('therapist_profiles')
                      ->cascadeOnDelete();
            } else {
                // Column already exists — re-bind it to therapist_profiles.
                $table->foreign('therapist_id')
                      ->references('id')
                      ->on('therapist_profiles')
                      ->cascadeOnDelete();
            }

            // ── patient_id ────────────────────────────────────────────────
            if (! Schema::hasColumn('appointment_schedules', 'patient_id')) {
                $table->foreignId('patient_id')
                      ->after('therapist_id')
                      ->constrained('patients')
                      ->cascadeOnDelete();
            }

            // ── injury_id — nullable, links to a specific case ────────────
            if (! Schema::hasColumn('appointment_schedules', 'injury_id')) {
                $table->foreignId('injury_id')
                      ->nullable()
                      ->after('patient_id')
                      ->constrained('injuries')
                      ->nullOnDelete();
            }

            // ── date — stored as DATE only, not datetime ──────────────────
            // therapist thinks in "Tuesday at 3pm" not timestamps
            if (! Schema::hasColumn('appointment_schedules', 'date')) {
                $table->date('date')->after('injury_id');
            }

            // ── time — stored as TIME only ────────────────────────────────
            if (! Schema::hasColumn('appointment_schedules', 'time')) {
                $table->time('time')->after('date');
            }

            // ── duration — minutes (30 / 45 / 60 / 90) ───────────────────
            if (! Schema::hasColumn('appointment_schedules', 'duration')) {
                $table->smallInteger('duration')->default(45)->after('time');
            }

            // ── type — initial / followup / reassessment / discharge ──────
            if (! Schema::hasColumn('appointment_schedules', 'type')) {
                $table->string('type')->after('duration');
            }

            // ── status — confirmed / completed / cancelled / noshow ───────
            // default is 'confirmed' — no 'scheduled' status exists
            // the service layer always forces 'confirmed' on create anyway
            // but the DB default provides a safety net
            if (! Schema::hasColumn('appointment_schedules', 'status')) {
                $table->string('status')->default('confirmed')->after('type');
            }

            // ── notes — pre-session notes, NOT encrypted ──────────────────
            // scheduling notes only ("patient will be late")
            // not clinical data — no PHI — no encryption needed
            if (! Schema::hasColumn('appointment_schedules', 'notes')) {
                $table->text('notes')->nullable()->after('status');
            }

            // ── workout_session_id — linked AFTER session is completed ─────
            // null on create always — set later via LinkSessionToAppointmentAction
            if (! Schema::hasColumn('appointment_schedules', 'workout_session_id')) {
                $table->foreignId('workout_session_id')
                      ->nullable()
                      ->after('notes')
                      ->constrained('workout_sessions')
                      ->nullOnDelete();
            }

            // ── close_job_id — pending auto-close job correlation token ───
            // A fresh UUID is generated each time a CloseAppointmentAtEndTimeJob
            // is dispatched and stored here AND on the job payload. When the
            // job fires it verifies the token still matches. A reschedule /
            // cancel / no-show simply nulls or rewrites this column, making
            // the previously-queued job a no-op when it eventually runs.
            // null = no pending close job.
            if (! Schema::hasColumn('appointment_schedules', 'close_job_id')) {
                $table->string('close_job_id')->nullable()->after('workout_session_id');
            }
        });

        // ── Drop the legacy user_id column ────────────────────────────────────
        // patient_id (FK to patients.id) fully replaces user_id (FK to users.id).
        // Therapists schedule against a Patient profile, not a raw User, so the
        // user_id column has been dead weight since the patient_id back-patch.
        // It was originally NOT NULL — leaving it forces every insert to set a
        // value, but the service/repository layer no longer populates it.
        if (Schema::hasColumn('appointment_schedules', 'user_id')) {
            Schema::table('appointment_schedules', function (Blueprint $table) {
                $table->dropConstrainedForeignId('user_id');
            });
        }

        // ── Drop legacy scheduling columns superseded by date/time/duration ──
        // The original migration carried start_time + end_time + title + desc.
        // The new design splits the start into (date, time) and computes the
        // end from (time + duration). title/desc were never used by the new
        // form — notes (already added above) carries pre-session text instead.
        Schema::table('appointment_schedules', function (Blueprint $table) {
            foreach (['start_time', 'end_time', 'title', 'desc', 'location', 'cancellation_reason', 'cancelled_at'] as $col) {
                if (Schema::hasColumn('appointment_schedules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        // ── Fix the status column ─────────────────────────────────────────────
        // The original migration defined status as enum('scheduled','cancelled',
        // 'completed') which PostgreSQL stored as varchar + CHECK constraint.
        // Drop that constraint and change the default to 'confirmed'.
        DB::statement('
            ALTER TABLE appointment_schedules
            DROP CONSTRAINT IF EXISTS appointment_schedules_status_check
        ');
        DB::statement("
            ALTER TABLE appointment_schedules
            ALTER COLUMN status SET DEFAULT 'confirmed'
        ");

        // ── Indexes — added via raw statements (PostgreSQL syntax) ────────────
        // Blueprint->index() does not support IF NOT EXISTS in Laravel
        // Use raw DB::statement with PostgreSQL's CREATE INDEX IF NOT EXISTS

        // Primary query pattern: all appointments for therapist on a date range
        // Used by: getForMonth, getForRange, getForDate, stat card counts
        DB::statement('
            CREATE INDEX IF NOT EXISTS idx_appt_therapist_date
            ON appointment_schedules (therapist_id, date)
        ');

        // Status filtering: dashboard counts, background job targeting
        DB::statement('
            CREATE INDEX IF NOT EXISTS idx_appt_therapist_status
            ON appointment_schedules (therapist_id, status)
        ');

        // Background job: find all confirmed appointments whose end time passed
        // AutoCloseAppointmentsJob queries on (date, time, status)
        DB::statement('
            CREATE INDEX IF NOT EXISTS idx_appt_date_time_status
            ON appointment_schedules (date, time, status)
        ');

        // Patient appointment history: "all appointments for this patient"
        DB::statement('
            CREATE INDEX IF NOT EXISTS idx_appt_patient_id
            ON appointment_schedules (patient_id)
        ');
    }

    public function down(): void
    {
        // ── Drop indexes first ────────────────────────────────────────────
        DB::statement('DROP INDEX IF EXISTS idx_appt_therapist_date');
        DB::statement('DROP INDEX IF EXISTS idx_appt_therapist_status');
        DB::statement('DROP INDEX IF EXISTS idx_appt_date_time_status');
        DB::statement('DROP INDEX IF EXISTS idx_appt_patient_id');

        // ── Restore original status constraint and default ────────────────
        DB::statement("
            ALTER TABLE appointment_schedules
            ALTER COLUMN status SET DEFAULT 'scheduled'
        ");
        DB::statement("
            ALTER TABLE appointment_schedules
            ADD CONSTRAINT appointment_schedules_status_check
            CHECK (status::text = ANY (ARRAY['scheduled'::text, 'cancelled'::text, 'completed'::text]))
        ");

        // ── Drop columns added by this migration ──────────────────────────
        Schema::table('appointment_schedules', function (Blueprint $table) {
            // Non-FK column added in the close_job_id back-patch
            if (Schema::hasColumn('appointment_schedules', 'close_job_id')) {
                $table->dropColumn('close_job_id');
            }

            // FK columns — drop constraint + column together
            if (Schema::hasColumn('appointment_schedules', 'workout_session_id')) {
                $table->dropConstrainedForeignId('workout_session_id');
            }
            if (Schema::hasColumn('appointment_schedules', 'injury_id')) {
                $table->dropConstrainedForeignId('injury_id');
            }
            if (Schema::hasColumn('appointment_schedules', 'patient_id')) {
                $table->dropConstrainedForeignId('patient_id');
            }

            // Non-FK columns — only those added by this migration
            foreach (['notes', 'type', 'duration', 'time'] as $col) {
                if (Schema::hasColumn('appointment_schedules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
