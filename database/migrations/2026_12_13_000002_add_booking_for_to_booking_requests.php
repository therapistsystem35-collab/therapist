<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Who is this appointment for?" on the public page: a hint for the therapist, never an authorization.
 * `booker_name` is encrypted like the other names and purged with them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->string('booking_for', 10)->nullable();
            $table->text('booker_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropColumn(['booking_for', 'booker_name']);
        });
    }
};
