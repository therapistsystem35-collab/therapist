<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Drops the wrong single-column unique on patients.user_id.
     *
     * patients now represents "this user as a patient OF this therapist",
     * so the correct uniqueness key is (user_id, therapist_id) — one row
     * per user per therapist. The composite unique
     * `patients_user_therapist_unique` was added by
     * 2026_05_22_000004_add_therapist_id_to_patients_table.php; this
     * migration only removes the stray single-column unique that was
     * carried over from the legacy schema.
     */
    public function up(): void
    {
        if ($this->indexExists('patients_user_id_unique')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->dropUnique('patients_user_id_unique');
            });
        }

        if (! $this->indexExists('patients_user_therapist_unique')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->unique(
                    ['user_id', 'therapist_id'],
                    'patients_user_therapist_unique',
                );
            });
        }
    }

    /**
     * Reverses the fix.
     *
     * NOTE: re-adding the single-column unique will fail if duplicate
     * user_id values are already in `patients` (which becomes the new
     * normal once this migration has run). Reversal is therefore only
     * safe immediately after up().
     */
    public function down(): void
    {
        if ($this->indexExists('patients_user_therapist_unique')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->dropUnique('patients_user_therapist_unique');
            });
        }

        if (! $this->indexExists('patients_user_id_unique')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->unique('user_id', 'patients_user_id_unique');
            });
        }
    }

    private function indexExists(string $name): bool
    {
        $rows = DB::select(
            "SELECT indexname FROM pg_indexes WHERE tablename = 'patients' AND indexname = ?",
            [$name],
        );

        return $rows !== [];
    }
};
