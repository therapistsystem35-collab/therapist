<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapist_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_profile_id')
                ->constrained('therapist_profiles')
                ->cascadeOnDelete();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(
                ['therapist_profile_id', 'is_default'],
                'therapist_locations_profile_default_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_locations');
    }
};
