<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per person per practice month on a therapist's booking link. Only HMAC hashes: `visitor_hash`
 * of the visitor cookie, and `fallback_hash` of IP, user agent, link and month for a first visit that
 * arrived without the cookie. `booking_link_visits` (the old daily counter) is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_link_visitors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->date('month');
            $table->char('visitor_hash', 64);
            $table->char('fallback_hash', 64)->nullable();
            $table->string('src', 16)->default('direct');
            $table->unsignedInteger('views')->default(1);
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();

            $table->unique(['therapist_id', 'month', 'visitor_hash']);
            $table->unique(['therapist_id', 'month', 'fallback_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_link_visitors');
    }
};
