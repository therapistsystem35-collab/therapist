<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Appointment provenance: manual (therapist booked it) or online_booking
 * (spec 16.9.1).
 *
 * Additive and non-destructive: existing rows take the 'manual' default, which is
 * true of every appointment that exists today, and no other column is read or
 * written. Guarded with hasColumn both ways so re-running is a no-op.
 *
 * Precondition (spec 16 preamble): 2026_09_29_000001 must already have dropped
 * `status_source`, so this table never carries both a dead `status_source` and a
 * live `source`. Verified applied before this migration was written.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('appointment_schedules', 'source')) {
            return;
        }

        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->string('source', 20)->default('manual')->after('status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('appointment_schedules', 'source')) {
            return;
        }

        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->dropColumn('source');
        });
    }
};
