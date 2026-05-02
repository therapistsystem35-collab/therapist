<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('patient_therapist_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('therapist_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('first_visited_at')->nullable();
            $table->timestamp('last_visited_at')->nullable();
            $table->unsignedInteger('visits_count')->default(1);
            $table->boolean('is_active')->default(true); #turned of when patient is archived or therapist is archived or cass ethee therapist in mistake created another account for this patient so this become inactive
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['patient_user_id', 'therapist_user_id']);
            $table->index(['therapist_user_id', 'patient_user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_therapist_visits');
    }
};
