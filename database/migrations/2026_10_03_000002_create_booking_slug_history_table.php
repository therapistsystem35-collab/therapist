<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retired booking link slugs (spec 16.2, 5.3).
 *
 * `mode` = redirect: a slug change, the old link 301s to the new one.
 * `mode` = dead: a link reset, the old slug returns "link no longer active".
 * Slug is globally unique so a retired slug can never be reissued to anyone,
 * which is what makes the redirect unambiguous.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_slug_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->string('slug', 50)->unique();
            $table->string('mode', 20);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_slug_history');
    }
};
