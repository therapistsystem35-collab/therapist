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
            $table->foreignId('therapist_profile_id')->constrained('therapist_profiles')->cascadeOnDelete();
            // Number of days added to the therapist's subscription window.
            $table->unsignedSmallInteger('days');
            // Snapshot of the resulting subscription end date after applying the days.
            $table->timestamp('ends_at')->nullable();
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
