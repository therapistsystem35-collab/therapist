<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->string('file_no')->unique();
            $table->string('mother_name')->nullable();
            $table->string('father_name')->nullable();
            $table->text('family_tel')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_relation')->nullable();
            $table->string('workplace')->nullable();
            $table->string('work_phone')->nullable();
            $table->string('insurance_provider')->nullable();
            $table->string('insurance_holder_name')->nullable();
            $table->string('insurance_phone')->nullable();
            $table->text('pmh')->nullable();
            $table->text('family_history')->nullable();
            $table->text('general_health_status')->nullable();
            $table->text('activities_personal')->nullable();
            $table->text('activities_work')->nullable();
            $table->text('activities_devices')->nullable();
            $table->string('profession')->nullable();
            $table->string('educational_level')->nullable();
            $table->string('marital_status')->nullable();
            $table->unsignedInteger('nb_children')->nullable();
            $table->string('reffered_by')->nullable();
            $table->date('referred_date')->nullable();
            $table->text('diagnosis')->nullable();
            $table->date('first_visit_date')->nullable();
            $table->text('note')->nullable();
            $table->text('clinical_note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('reports_access_status')->default('not_applicable');
            $table->timestamp('pending_since')->nullable();
            $table->timestamp('care_team_notice_dismissed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['user_id', 'therapist_id'], 'patients_user_therapist_unique');
            $table->index('therapist_id', 'idx_patients_therapist_id');
            $table->index('is_active', 'idx_patients_is_active');
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
