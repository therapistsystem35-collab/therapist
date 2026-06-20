<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('injury_physical_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('injury_id')->constrained('injuries')->cascadeOnDelete();
            $table->unsignedTinyInteger('pain_level')->nullable();
            $table->text('inspection')->nullable();
            $table->text('palpation')->nullable();
            $table->json('rom_data')->nullable();
            $table->json('strength_data')->nullable();
            $table->text('medications_for_problem')->nullable();
            $table->text('functional_limitations')->nullable();
            $table->text('sensory_motor_reflexes')->nullable();
            $table->text('ergo_gait')->nullable();
            $table->timestamps();

            $table->index('injury_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('injury_physical_assessments');
    }
};
