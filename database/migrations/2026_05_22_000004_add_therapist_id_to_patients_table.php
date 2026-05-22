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
        if (! Schema::hasColumn('patients', 'therapist_id')) {
            Schema::table('patients', function (Blueprint $table): void {
                $table->foreignId('therapist_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('therapist_profiles')
                    ->cascadeOnDelete();
            });
        }

        DB::statement(<<<'SQL'
            UPDATE patients p
            SET therapist_id = ptv.therapist_id
            FROM patient_therapist_visits ptv
            WHERE ptv.patient_id = p.id
              AND p.therapist_id IS NULL
        SQL);

        Schema::table('patients', function (Blueprint $table): void {
            $table->unsignedBigInteger('therapist_id')->nullable(false)->change();
        });

        Schema::table('patients', function (Blueprint $table): void {
            $table->unique(['user_id', 'therapist_id'], 'patients_user_therapist_unique');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->dropUnique('patients_user_therapist_unique');
        });

        Schema::table('patients', function (Blueprint $table): void {
            if (Schema::hasColumn('patients', 'therapist_id')) {
                $table->dropConstrainedForeignId('therapist_id');
            }
        });
    }
};
