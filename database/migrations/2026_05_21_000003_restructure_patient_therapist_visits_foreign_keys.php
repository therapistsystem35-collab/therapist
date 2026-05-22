<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('patient_therapist_visits', 'patient_id')) {
            Schema::table('patient_therapist_visits', function (Blueprint $table): void {
                $table->foreignId('patient_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('patients')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('patient_therapist_visits', 'therapist_id')) {
            Schema::table('patient_therapist_visits', function (Blueprint $table): void {
                $table->foreignId('therapist_id')
                    ->nullable()
                    ->after('patient_id')
                    ->constrained('therapist_profiles')
                    ->cascadeOnDelete();
            });
        }

        if (Schema::hasColumn('patient_therapist_visits', 'patient_user_id')) {
            DB::statement(<<<'SQL'
                UPDATE patient_therapist_visits ptv
                SET patient_id = p.id
                FROM patients p
                WHERE p.user_id = ptv.patient_user_id
                  AND ptv.patient_id IS NULL
            SQL);
        }

        if (Schema::hasColumn('patient_therapist_visits', 'therapist_user_id')) {
            DB::statement(<<<'SQL'
                UPDATE patient_therapist_visits ptv
                SET therapist_id = tp.id
                FROM therapist_profiles tp
                WHERE tp.user_id = ptv.therapist_user_id
                  AND ptv.therapist_id IS NULL
            SQL);
        }

        DB::statement(<<<'SQL'
            DELETE FROM patient_therapist_visits
            WHERE patient_id IS NULL OR therapist_id IS NULL
        SQL);

        DB::statement('ALTER TABLE patient_therapist_visits ALTER COLUMN patient_id SET NOT NULL');
        DB::statement('ALTER TABLE patient_therapist_visits ALTER COLUMN therapist_id SET NOT NULL');

        Schema::table('patient_therapist_visits', function (Blueprint $table): void {
            if (Schema::hasColumn('patient_therapist_visits', 'patient_user_id')
                && Schema::hasColumn('patient_therapist_visits', 'therapist_user_id')) {
                $table->dropUnique(['patient_user_id', 'therapist_user_id']);
                $table->dropIndex(['therapist_user_id', 'patient_user_id']);
            }

            if (Schema::hasColumn('patient_therapist_visits', 'patient_user_id')) {
                $table->dropConstrainedForeignId('patient_user_id');
            }

            if (Schema::hasColumn('patient_therapist_visits', 'therapist_user_id')) {
                $table->dropConstrainedForeignId('therapist_user_id');
            }

            $table->unique(['patient_id', 'therapist_id']);
            $table->index(['therapist_id', 'patient_id']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('patient_therapist_visits', 'patient_user_id')) {
            Schema::table('patient_therapist_visits', function (Blueprint $table): void {
                $table->foreignId('patient_user_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('users')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('patient_therapist_visits', 'therapist_user_id')) {
            Schema::table('patient_therapist_visits', function (Blueprint $table): void {
                $table->foreignId('therapist_user_id')
                    ->nullable()
                    ->after('patient_user_id')
                    ->constrained('users')
                    ->cascadeOnDelete();
            });
        }

        if (Schema::hasColumn('patient_therapist_visits', 'patient_id')) {
            DB::statement(<<<'SQL'
                UPDATE patient_therapist_visits ptv
                SET patient_user_id = p.user_id
                FROM patients p
                WHERE p.id = ptv.patient_id
                  AND ptv.patient_user_id IS NULL
            SQL);
        }

        if (Schema::hasColumn('patient_therapist_visits', 'therapist_id')) {
            DB::statement(<<<'SQL'
                UPDATE patient_therapist_visits ptv
                SET therapist_user_id = tp.user_id
                FROM therapist_profiles tp
                WHERE tp.id = ptv.therapist_id
                  AND ptv.therapist_user_id IS NULL
            SQL);
        }

        DB::statement(<<<'SQL'
            DELETE FROM patient_therapist_visits
            WHERE patient_user_id IS NULL OR therapist_user_id IS NULL
        SQL);

        DB::statement('ALTER TABLE patient_therapist_visits ALTER COLUMN patient_user_id SET NOT NULL');
        DB::statement('ALTER TABLE patient_therapist_visits ALTER COLUMN therapist_user_id SET NOT NULL');

        Schema::table('patient_therapist_visits', function (Blueprint $table): void {
            if (Schema::hasColumn('patient_therapist_visits', 'patient_id')
                && Schema::hasColumn('patient_therapist_visits', 'therapist_id')) {
                $table->dropUnique(['patient_id', 'therapist_id']);
                $table->dropIndex(['therapist_id', 'patient_id']);
            }

            if (Schema::hasColumn('patient_therapist_visits', 'patient_id')) {
                $table->dropConstrainedForeignId('patient_id');
            }

            if (Schema::hasColumn('patient_therapist_visits', 'therapist_id')) {
                $table->dropConstrainedForeignId('therapist_id');
            }

            $table->unique(['patient_user_id', 'therapist_user_id']);
            $table->index(['therapist_user_id', 'patient_user_id']);
        });
    }
};
