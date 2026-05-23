<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Performance indexes for the physio patient list flow.
     *
     * The patient list query (PatientRepository::listForTherapist) is the
     * single hottest read in the physio panel: it runs on every render
     * of the list page, on every search keystroke, and on every status
     * filter toggle. At 1000+ patients per therapist the previous
     * unindexed plan was a full scan of `patients` joined to a full
     * scan of `users` — both unacceptable.
     *
     * Index choices, scoped narrowly to actual query plans:
     *
     *   - patients.therapist_id   → primary filter of the list query.
     *     The foreign-key constraint added in 2026_05_22_000004 does NOT
     *     auto-create an index in PostgreSQL (unlike MySQL), so an
     *     explicit B-tree is required.
     *
     *   - patients.is_active      → already indexed by 2026_05_23_000003
     *     under the Laravel-default name `patients_is_active_index`.
     *     A second name-aliased index on the same column would be pure
     *     overhead on writes for zero query-plan gain. Skipped via the
     *     column-existence check below.
     *
     *   - users LOWER(last/first_name) → functional indexes powering the
     *     case-insensitive name search. The Blueprint API cannot express
     *     `LOWER(col)` expression indexes, so we drop to raw DDL.
     *     `CREATE INDEX IF NOT EXISTS` makes this safely idempotent.
     *
     *   - users.phone             → already covered by the UNIQUE
     *     constraint from 2026_05_17_100001 (PostgreSQL backs UNIQUE
     *     with a B-tree, sufficient for the equality lookups used by
     *     phone uniqueness checks and prefix LIKE). A duplicate
     *     non-unique index would be redundant. Skipped.
     *
     *   - injuries: cases are scoped via `user_id` on this table — there
     *     never was a `patient_id` column (Patient::injuries() relates
     *     through users, see Patient.php). The original
     *     create_injuries_table already added a composite
     *     (user_id, therapist_id) whose leading column serves
     *     single-column user_id scans, so we only add the
     *     (user_id, status) composite needed by the active-case
     *     existence check inside Patient::isEffectivelyActive.
     *
     *   - workout_sessions.injury_id → already covered by the existing
     *     composite (injury_id, session_date); leading-column scans
     *     reuse that index directly. Skipped.
     */
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            if (! $this->indexExists('patients', 'idx_patients_therapist_id')) {
                $table->index('therapist_id', 'idx_patients_therapist_id');
            }

            if (! $this->columnAlreadyIndexed('patients', 'is_active')) {
                $table->index('is_active', 'idx_patients_is_active');
            }
        });

        DB::statement('CREATE INDEX IF NOT EXISTS idx_users_last_name_lower
                       ON users (LOWER(last_name))');

        DB::statement('CREATE INDEX IF NOT EXISTS idx_users_first_name_lower
                       ON users (LOWER(first_name))');

        Schema::table('injuries', function (Blueprint $table): void {
            if (! $this->indexExists('injuries', 'idx_injuries_user_status')) {
                $table->index(['user_id', 'status'], 'idx_injuries_user_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            if ($this->indexExists('patients', 'idx_patients_therapist_id')) {
                $table->dropIndex('idx_patients_therapist_id');
            }

            if ($this->indexExists('patients', 'idx_patients_is_active')) {
                $table->dropIndex('idx_patients_is_active');
            }
        });

        DB::statement('DROP INDEX IF EXISTS idx_users_last_name_lower');
        DB::statement('DROP INDEX IF EXISTS idx_users_first_name_lower');

        Schema::table('injuries', function (Blueprint $table): void {
            if ($this->indexExists('injuries', 'idx_injuries_user_status')) {
                $table->dropIndex('idx_injuries_user_status');
            }
        });
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $result = DB::select(
            'SELECT 1 FROM pg_indexes WHERE tablename = ? AND indexname = ?',
            [$table, $indexName],
        );

        return ! empty($result);
    }

    /**
     * Detect whether `$column` is already covered by ANY single-column
     * index on `$table`, regardless of the index's name. Used to avoid
     * creating a second redundant index when an earlier migration
     * already indexed the same column under a different name.
     */
    private function columnAlreadyIndexed(string $table, string $column): bool
    {
        $result = DB::select(
            'SELECT 1
             FROM pg_indexes
             WHERE tablename = ?
               AND indexdef ILIKE ?',
            [$table, "%({$column})%"],
        );

        return ! empty($result);
    }
};
