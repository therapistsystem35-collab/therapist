<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            if (! Schema::hasColumn('appointment_schedules', 'status_source')) {
                $table->string('status_source', 20)->default('system')->after('status');
            }
        });

        Schema::table('therapist_profiles', function (Blueprint $table): void {
            if (! Schema::hasColumn('therapist_profiles', 'analytics_confirmation_note_dismissed_at')) {
                $table->timestamp('analytics_confirmation_note_dismissed_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            if (Schema::hasColumn('appointment_schedules', 'status_source')) {
                $table->dropColumn('status_source');
            }
        });

        Schema::table('therapist_profiles', function (Blueprint $table): void {
            if (Schema::hasColumn('therapist_profiles', 'analytics_confirmation_note_dismissed_at')) {
                $table->dropColumn('analytics_confirmation_note_dismissed_at');
            }
        });
    }
};
