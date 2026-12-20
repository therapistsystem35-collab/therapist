<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Patient booking requests (spec 16.5). The heart of the feature.
 *
 * Booking requests never live on `appointment_schedules` (spec rule 2.1); an
 * appointment row is created only on accept, and `appointment_schedule_id` is the
 * one-way link to it. That column is unique so one request can never claim two
 * appointments, and ON DELETE SET NULL so hard-deleting an appointment (there is
 * no soft delete on `appointment_schedules`) orphans nothing.
 *
 * Encrypted columns are `text`, not `varchar`: ciphertext is far longer than the
 * plaintext, the same reason `2026_07_25_120001` widened the patient contact
 * columns. They are nullable because the purge job (spec 15.4.5) nulls identity
 * and intake 30 days after a final non-accepted status, keeping the row for
 * stats and strikes.
 *
 * `phone_hash` is an HMAC over PhoneE164Normalizer::comparable() (decision 8).
 * Phones on `users` are plain text with an indexed `phone_normalized`, so the
 * hash exists here only to avoid storing a reachable phone on booking tables for
 * requests that may never become a patient. Patient matching still goes through
 * `users.phone_normalized`.
 *
 * `therapist_location_id` is nullable only so the FK can release on a hard
 * location delete; every request is created with one. Deactivating a location is a
 * soft delete, which leaves the column intact.
 *
 * `date` + `start_time` are practice-local wall clocks, exactly like
 * `appointment_schedules.date` + `time`. `timezone_snapshot` is display-only and
 * is never rewritten by a practice zone change (spec rule 2.4, 6.3.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();

            $table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
            // SET NULL, not CASCADE: a hard location delete must never erase request
            // history (strikes, stats and the audit trail all read these rows). Required
            // at creation — enforced in CreateBookingRequestAction, not by the column.
            $table->foreignId('therapist_location_id')->nullable()->constrained('therapist_locations')->nullOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();

            // Hint only: which existing user already owns this phone. Never an
            // authorisation input; the therapist decides in the accept modal.
            $table->foreignId('phone_owner_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('source', 20);
            $table->string('patient_type', 20);

            $table->date('date');
            $table->time('start_time');
            $table->smallInteger('duration_min');
            $table->string('timezone_snapshot', 255);

            $table->string('status', 30);

            $table->text('phone_e164');
            $table->char('phone_hash', 64);

            $table->text('full_name')->nullable();
            $table->text('dob')->nullable();
            $table->string('gender', 20)->nullable();
            $table->text('email')->nullable();
            $table->string('heard_from', 100)->nullable();
            $table->text('intake')->nullable();
            $table->json('utm')->nullable();

            $table->string('reject_reason', 200)->nullable();

            $table->string('manage_token_hash', 64)->unique();
            $table->string('idempotency_key', 64)->unique();

            $table->timestamp('expires_at');

            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();

            $table->foreignId('appointment_schedule_id')
                ->nullable()
                ->unique()
                ->constrained('appointment_schedules')
                ->nullOnDelete();

            $table->timestamp('purged_at')->nullable();
            $table->char('ip_hash', 64)->nullable();

            $table->timestamps();

            $table->index(['therapist_id', 'status', 'date'], 'booking_requests_therapist_status_date_index');
            $table->index(['phone_hash', 'therapist_id', 'status'], 'booking_requests_phone_therapist_status_index');
            $table->index(['expires_at', 'status'], 'booking_requests_expiry_sweep_index');
        });

        // The six statuses of spec 9.1. A seventh value can only arrive from a
        // bug or a hand-written UPDATE, and either way the availability engine
        // would mis-count holds, so the database refuses it.
        DB::statement("
            ALTER TABLE booking_requests
            ADD CONSTRAINT booking_requests_status_allowed
            CHECK (status IN (
                'pending',
                'accepted',
                'rejected',
                'expired',
                'cancelled_by_patient',
                'void'
            ))
        ");

        DB::statement("
            ALTER TABLE booking_requests
            ADD CONSTRAINT booking_requests_source_allowed
            CHECK (source IN ('public_link', 'patient_portal'))
        ");

        DB::statement("
            ALTER TABLE booking_requests
            ADD CONSTRAINT booking_requests_patient_type_allowed
            CHECK (patient_type IN ('new', 'returning'))
        ");

        DB::statement('
            ALTER TABLE booking_requests
            ADD CONSTRAINT booking_requests_duration_positive
            CHECK (duration_min > 0)
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_requests');
    }
};
