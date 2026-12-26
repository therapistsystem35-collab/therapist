<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One counter per therapist per day: how often the booking landing page was opened. No IP, no
 * cookie, no personal data. Feeds the monthly "link visits and bookings" line on the Booking tab.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_link_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('visits')->default(0);
            $table->unique(['therapist_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_link_visits');
    }
};
