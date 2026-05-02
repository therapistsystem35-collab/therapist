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
        Schema::create('injury_lifestyles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('injury_id')->constrained('injuries')->cascadeOnDelete();
            $table->string('physical_activities_level')->nullable();
            $table->string('work_type')->nullable();
            $table->string('sleep_quality')->nullable();
            $table->string('diet_quality')->nullable();
            $table->string('smoking')->nullable();
            $table->string('alcohol')->nullable();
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
        Schema::dropIfExists('injury_lifestyles');
    }
};
