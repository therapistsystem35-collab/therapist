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
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            if (! Schema::hasColumn('appointment_schedules', 'guest_patient_name')) {
                $table->string('guest_patient_name', 150)
                    ->nullable()
                    ->after('patient_id');
            }
        });

        if (Schema::hasColumn('appointment_schedules', 'patient_id')) {
            DB::statement('
                ALTER TABLE appointment_schedules
                DROP CONSTRAINT IF EXISTS appointment_schedules_patient_id_foreign
            ');

            DB::statement('
                ALTER TABLE appointment_schedules
                ALTER COLUMN patient_id DROP NOT NULL
            ');

            Schema::table('appointment_schedules', function (Blueprint $table): void {
                $table->foreign('patient_id')
                    ->references('id')
                    ->on('patients')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('appointment_schedules', 'guest_patient_name')) {
            Schema::table('appointment_schedules', function (Blueprint $table): void {
                $table->dropColumn('guest_patient_name');
            });
        }

        if (Schema::hasColumn('appointment_schedules', 'patient_id')) {
            DB::statement('
                UPDATE appointment_schedules
                SET patient_id = (
                    SELECT id FROM patients ORDER BY id LIMIT 1
                )
                WHERE patient_id IS NULL
            ');

            DB::statement('
                ALTER TABLE appointment_schedules
                DROP CONSTRAINT IF EXISTS appointment_schedules_patient_id_foreign
            ');

            DB::statement('
                ALTER TABLE appointment_schedules
                ALTER COLUMN patient_id SET NOT NULL
            ');

            Schema::table('appointment_schedules', function (Blueprint $table): void {
                $table->foreign('patient_id')
                    ->references('id')
                    ->on('patients')
                    ->cascadeOnDelete();
            });
        }
    }
};
