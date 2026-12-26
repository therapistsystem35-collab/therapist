<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the patient and the therapist were last told about a booked appointment (so a change waits and
 * only the final state goes out), how often the patient changed it, and the per-therapist change limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->string('patient_known_state', 40)->nullable();
            $table->uuid('patient_notice_token')->nullable();
            $table->string('therapist_known_state', 40)->nullable();
            $table->uuid('therapist_notice_token')->nullable();
            $table->unsignedSmallInteger('patient_change_count')->default(0);
            $table->index(['therapist_id', 'patient_notice_token'], 'booking_requests_untold_index');
        });

        Schema::table('booking_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('max_patient_changes')->default(2);
        });
    }

    public function down(): void
    {
        Schema::table('booking_requests', function (Blueprint $table): void {
            $table->dropIndex('booking_requests_untold_index');
            $table->dropColumn(['patient_known_state', 'patient_notice_token', 'therapist_known_state', 'therapist_notice_token', 'patient_change_count']);
        });

        Schema::table('booking_settings', function (Blueprint $table): void {
            $table->dropColumn('max_patient_changes');
        });
    }
};
