<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('add_validity_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('therapist_profile_id');
            $table->unsignedSmallInteger('days');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['therapist_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('add_validity_days');
    }
};
