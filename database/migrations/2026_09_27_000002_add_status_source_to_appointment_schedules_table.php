<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who set the current status: 'therapist' (explicit action) or 'system'
 * (auto-close at end time / past-date re-derivation). Existing rows default
 * to 'system' — their origin is unknown, so a completed legacy row reads as
 * "Unconfirmed" until the therapist confirms it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->string('status_source', 20)->default('system')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->dropColumn('status_source');
        });
    }
};
