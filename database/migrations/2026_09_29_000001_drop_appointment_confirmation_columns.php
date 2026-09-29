<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Final cleanup of the removed appointment-confirmation mechanic.
 *
 * The product-facing "Unconfirmed" state is gone: an auto-closed appointment is
 * an ordinary completed appointment again, so the current-row source column and
 * the dismissal timestamp for the one-time analytics note are both dead schema.
 *
 * Structure only — no row is inserted, updated or deleted, and no other column
 * or table is touched. Per-transition history stays in appointment_status_events.source.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('appointment_schedules', 'status_source')) {
            Schema::table('appointment_schedules', function (Blueprint $table): void {
                $table->dropColumn('status_source');
            });
        }

        if (Schema::hasColumn('therapist_profiles', 'analytics_confirmation_note_dismissed_at')) {
            Schema::table('therapist_profiles', function (Blueprint $table): void {
                $table->dropColumn('analytics_confirmation_note_dismissed_at');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('appointment_schedules', 'status_source')) {
            Schema::table('appointment_schedules', function (Blueprint $table): void {
                $table->string('status_source', 20)->default('system')->after('status');
            });
        }

        if (! Schema::hasColumn('therapist_profiles', 'analytics_confirmation_note_dismissed_at')) {
            Schema::table('therapist_profiles', function (Blueprint $table): void {
                $table->timestamp('analytics_confirmation_note_dismissed_at')->nullable();
            });
        }
    }
};
