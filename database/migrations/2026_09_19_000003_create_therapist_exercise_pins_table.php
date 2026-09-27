<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapist_exercise_pins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignId('exercise_id')
                ->constrained('exercise')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['therapist_user_id', 'exercise_id'], 'therapist_exercise_pins_unique');
            $table->index(['therapist_user_id', 'exercise_id'], 'therapist_exercise_pins_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_exercise_pins');
    }
};
