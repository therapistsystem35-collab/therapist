<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercise', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('name');
            $table->text('desc')->nullable();
            $table->text('instructions')->nullable();
            $table->string('target_munscle')->nullable();
            $table->string('body_area')->nullable();
            $table->string('difficulety_klevel')->nullable();
            $table->string('equipment_needed')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(true);
            $table->timestamps();

            $table->index('name', 'exercise_name_index');
            $table->index(['body_area', 'target_munscle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercise');
    }
};
