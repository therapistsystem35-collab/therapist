<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The platform pause of online booking (admin Settings, Online booking). Off: no new online booking anywhere,
 * while booked appointments, manage links and waiting requests keep working. BOOKING_ENABLED stays the
 * feature switch above it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_settings', function (Blueprint $table): void {
            $table->boolean('online_booking_enabled')->default(true)->after('login_turnstile_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('admin_settings', function (Blueprint $table): void {
            $table->dropColumn('online_booking_enabled');
        });
    }
};
