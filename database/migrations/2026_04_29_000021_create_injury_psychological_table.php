<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('injury_psychological', function (Blueprint $table) {
            $table->id();
            $table->foreignId('injury_id')->constrained('injuries')->cascadeOnDelete();
            $table->unsignedTinyInteger('stress_level')->nullable();
            $table->unsignedTinyInteger('motivation_level')->nullable();
            $table->text('mental_barriers')->nullable();
            $table->text('compliance_level')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('injury_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('injury_psychological');
    }
};
