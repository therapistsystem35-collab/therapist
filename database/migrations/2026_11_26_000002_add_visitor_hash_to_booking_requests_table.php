<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The hash of the visitor who sent a public link request, so a visitor can be matched to a booking
 * without storing who they are. Null for every row that exists and for patient panel bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->char('visitor_hash', 64)->nullable();
            $table->index(['therapist_id', 'visitor_hash']);
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropIndex(['therapist_id', 'visitor_hash']);
            $table->dropColumn('visitor_hash');
        });
    }
};
