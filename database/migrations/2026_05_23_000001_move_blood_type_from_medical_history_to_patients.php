<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Moves blood_type from the multi-row `medical_history` table onto
     * `patients` as a single nullable column. Blood type is a permanent
     * identity fact for the patient — keeping it on the CRUD table
     * allowed a single patient to have conflicting values across rows.
     *
     * Backfill uses PostgreSQL `UPDATE … FROM` (with `DISTINCT ON` to
     * pick the earliest medical_history row per user) — never MySQL
     * `UPDATE … JOIN` syntax.
     */
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            if (! Schema::hasColumn('patients', 'blood_type')) {
                $table->string('blood_type')->nullable();
            }
        });

        if (Schema::hasColumn('medical_history', 'blood_type')) {
            DB::statement(<<<'SQL'
                UPDATE patients p
                SET blood_type = mh.blood_type
                FROM (
                    SELECT DISTINCT ON (user_id) user_id, blood_type
                    FROM medical_history
                    ORDER BY user_id, id ASC
                ) mh
                WHERE p.user_id = mh.user_id
                  AND mh.blood_type IS NOT NULL
            SQL);

            Schema::table('medical_history', function (Blueprint $table): void {
                $table->dropColumn('blood_type');
            });
        }
    }

    public function down(): void
    {
        Schema::table('medical_history', function (Blueprint $table): void {
            if (! Schema::hasColumn('medical_history', 'blood_type')) {
                $table->string('blood_type')->nullable();
            }
        });

        Schema::table('patients', function (Blueprint $table): void {
            if (Schema::hasColumn('patients', 'blood_type')) {
                $table->dropColumn('blood_type');
            }
        });
    }
};
