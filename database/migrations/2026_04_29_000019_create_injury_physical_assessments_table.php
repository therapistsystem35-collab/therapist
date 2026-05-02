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
        Schema::create('injury_physical_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('injury_id')->constrained('injuries')->cascadeOnDelete();
            $table->unsignedTinyInteger('pain_level')->nullable();
            $table->text('mobility_limitation')->nullable();
            $table->text('range_of_motion')->nullable();
            $table->string('strength_level')->nullable();
            $table->string('balance')->nullable();
            $table->string('posture')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('injury_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('injury_physical_assessments');
    }
};
