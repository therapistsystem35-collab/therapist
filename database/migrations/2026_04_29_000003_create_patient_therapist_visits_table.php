<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_therapist_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('therapist_id')->constrained('therapist_profiles')->cascadeOnDelete();
            $table->timestamp('first_visited_at')->nullable();
            $table->timestamp('last_visited_at')->nullable();
            $table->unsignedInteger('visits_count')->default(1);
            $table->boolean('is_active')->default(true);
            $table->string('invite_status', 20)->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['patient_id', 'therapist_id']);
            $table->index(['therapist_id', 'patient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_therapist_visits');
    }
};
