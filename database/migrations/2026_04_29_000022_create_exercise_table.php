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
        Schema::create('exercise', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('desc')->nullable();
            $table->text('instructions')->nullable();
            $table->string('target_munscle')->nullable();
            $table->string('body_area')->nullable();
            $table->string('difficulety_klevel')->nullable();
            $table->string('equipment_needed')->nullable();
            $table->timestamps();

            $table->index(['body_area', 'target_munscle']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exercise');
    }
};
