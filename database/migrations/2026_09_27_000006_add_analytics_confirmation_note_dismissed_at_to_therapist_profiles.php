<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the therapist dismissed the Analytics page note explaining that
 * appointments now need confirming (appointment_schedules.status_source).
 * Per therapist rather than a cookie, so it stays dismissed on every device.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->timestamp('analytics_confirmation_note_dismissed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('therapist_profiles', function (Blueprint $table): void {
            $table->dropColumn('analytics_confirmation_note_dismissed_at');
        });
    }
};
