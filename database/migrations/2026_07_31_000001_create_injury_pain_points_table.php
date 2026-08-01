<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('injury_pain_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('injury_id')->constrained('injuries')->cascadeOnDelete();
            $table->enum('view', ['front', 'back']);
            $table->decimal('x', 5, 4);
            $table->decimal('y', 5, 4);
            $table->enum('severity', ['mild', 'moderate', 'severe']);
            $table->timestamps();

            $table->index('injury_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('injury_pain_points');
    }
};
