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
        Schema::create('appointment_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained('therapist_profiles')->cascadeOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->string('guest_patient_name', 150)->nullable();
            $table->foreignId('injury_id')->nullable()->constrained('injuries')->nullOnDelete();
            $table->date('date');
            $table->time('time');
            $table->smallInteger('duration')->default(45);
            $table->string('type');
            $table->string('status')->default('scheduled');
            $table->text('notes')->nullable();
            $table->foreignId('workout_session_id')->nullable()->constrained('workout_sessions')->nullOnDelete();
            $table->string('close_job_id')->nullable();
            $table->timestamps();
        });

        DB::statement('
            CREATE INDEX idx_appt_therapist_date
            ON appointment_schedules (therapist_id, date)
        ');

        DB::statement('
            CREATE INDEX idx_appt_therapist_status
            ON appointment_schedules (therapist_id, status)
        ');

        DB::statement('
            CREATE INDEX idx_appt_date_time_status
            ON appointment_schedules (date, time, status)
        ');

        DB::statement('
            CREATE INDEX idx_appt_patient_id
            ON appointment_schedules (patient_id)
        ');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS idx_appt_patient_id');
        DB::statement('DROP INDEX IF EXISTS idx_appt_date_time_status');
        DB::statement('DROP INDEX IF EXISTS idx_appt_therapist_status');
        DB::statement('DROP INDEX IF EXISTS idx_appt_therapist_date');

        Schema::dropIfExists('appointment_schedules');
    }
};
