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
        Schema::create('exercises_image', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exercise_id')->constrained('exercise')->cascadeOnDelete();
            $table->string('image_url');
            $table->unsignedInteger('order_idx')->default(0);
            $table->timestamps();

            $table->index(['exercise_id', 'order_idx']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exercises_image');
    }
};
