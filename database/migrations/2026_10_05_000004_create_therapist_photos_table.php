<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A therapist's optional profile photo. The images live on the avatars disk under
 * avatars/{therapist_id}/; this row only says one exists and which version it is, so pages never
 * ask the storage whether a file is there. A new table rather than a column on therapist_profiles,
 * so no existing table changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('therapist_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('version', 32);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('therapist_photos');
    }
};
