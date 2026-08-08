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
        Schema::table('patients', function (Blueprint $table): void {
            $table->boolean('is_clinic_patient')->default(false)->after('clinical_note');
            $table->boolean('is_private_patient')->default(false)->after('is_clinic_patient');
        });

        // Backfill from appointment history. Zero-appointment patients default to
        // clinic (matches AppointmentLocationType default on create) so no row
        // ends with both flags false.
        DB::statement(<<<'SQL'
            UPDATE patients AS p
            SET
                is_clinic_patient = CASE
                    WHEN EXISTS (
                        SELECT 1
                        FROM appointment_schedules AS a
                        WHERE a.patient_id = p.id
                          AND a.location_type = 'clinic'
                    ) THEN TRUE
                    WHEN NOT EXISTS (
                        SELECT 1
                        FROM appointment_schedules AS a
                        WHERE a.patient_id = p.id
                    ) THEN TRUE
                    ELSE FALSE
                END,
                is_private_patient = EXISTS (
                    SELECT 1
                    FROM appointment_schedules AS a
                    WHERE a.patient_id = p.id
                      AND a.location_type = 'private'
                )
        SQL);
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn(['is_clinic_patient', 'is_private_patient']);
        });
    }
};
