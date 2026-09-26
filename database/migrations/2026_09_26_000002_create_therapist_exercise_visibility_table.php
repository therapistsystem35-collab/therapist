<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-therapist exceptions to the default library mode. Holds exceptions
     * only, never one row per exercise.
     */
    public function up(): void
    {
        Schema::create('therapist_exercise_visibility', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('exercise_id')
                ->constrained('exercise')
                ->cascadeOnDelete();
            $table->boolean('is_visible');
            $table->timestamps();

            $table->unique(['therapist_user_id', 'exercise_id'], 'therapist_exercise_visibility_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_exercise_visibility');
    }
};
