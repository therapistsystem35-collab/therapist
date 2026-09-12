<?php

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

// ─────────────────────────────────────────────────────────────────────────────
// Schema
// ─────────────────────────────────────────────────────────────────────────────

it('appointment_schedules table exists', function () {
    expect(Schema::hasTable('appointment_schedules'))->toBeTrue();
});

it('has all required columns', function () {
    $cols = Schema::getColumnListing('appointment_schedules');
    $required = [
        'id', 'therapist_id', 'patient_id', 'injury_id',
        'date', 'time', 'timezone', 'duration', 'type', 'location_type', 'status',
        'notes', 'workout_session_id',
        'created_at', 'updated_at',
    ];
    foreach ($required as $col) {
        expect($cols)->toContain($col);
    }
});

it('persists explicit scheduled status and rehydrates as the enum case', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => AppointmentType::FollowUp->value,
        'status'       => AppointmentStatus::Scheduled->value,
    ]);

    expect($appt->status)->toBe(AppointmentStatus::Scheduled);
});

// ─────────────────────────────────────────────────────────────────────────────
// Casts
// ─────────────────────────────────────────────────────────────────────────────

it('casts status to AppointmentStatus enum', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => AppointmentType::FollowUp->value,
        'status'       => 'scheduled',
    ]);

    expect($appt->fresh()->status)->toBeInstanceOf(AppointmentStatus::class);
    expect($appt->fresh()->status)->toBe(AppointmentStatus::Scheduled);
});

it('casts type to AppointmentType enum', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => 'followup',
        'status'       => 'scheduled',
    ]);

    expect($appt->fresh()->type)->toBeInstanceOf(AppointmentType::class);
    expect($appt->fresh()->type)->toBe(AppointmentType::FollowUp);
});

it('casts location_type to AppointmentLocationType enum', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id'  => $therapist->user_id,
        'patient_id'    => $patient->id,
        'date'          => '2026-05-26',
        'time'          => '10:00:00',
        'duration'      => 45,
        'type'          => 'followup',
        'status'        => 'scheduled',
        'location_type' => 'private',
    ]);

    expect($appt->fresh()->location_type)->toBeInstanceOf(AppointmentLocationType::class);
    expect($appt->fresh()->location_type)->toBe(AppointmentLocationType::Private);
});

it('defaults location_type to clinic when not supplied', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => 'followup',
        'status'       => 'scheduled',
    ]);

    expect($appt->fresh()->location_type)->toBe(AppointmentLocationType::Clinic);
});

it('casts date to Carbon instance', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => 'followup',
        'status'       => 'scheduled',
    ]);

    expect($appt->fresh()->date)->toBeInstanceOf(Carbon::class);
});

it('casts duration to integer', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => 'followup',
        'status'       => 'scheduled',
    ]);

    expect($appt->fresh()->duration)->toBeInt();
    expect($appt->fresh()->duration)->toBe(45);
});

// ─────────────────────────────────────────────────────────────────────────────
// Helper methods
// ─────────────────────────────────────────────────────────────────────────────

it('endTime returns correct Carbon adding duration to start', function () {
    $appt = new AppointmentSchedule([
        'date'     => '2026-05-26',
        'time'     => '10:00:00',
        'duration' => 45,
        'status'   => 'scheduled',
        'type'     => 'followup',
    ]);

    $end = $appt->endTime();

    expect($end)->toBeInstanceOf(Carbon::class);
    expect($end->format('H:i'))->toBe('10:45');
});

it('endTime handles hour boundary correctly', function () {
    $appt = new AppointmentSchedule([
        'date'     => '2026-05-26',
        'time'     => '10:30:00',
        'duration' => 60,
        'status'   => 'scheduled',
        'type'     => 'followup',
    ]);

    expect($appt->endTime()->format('H:i'))->toBe('11:30');
});

it('isPast returns true for past appointment', function () {
    $appt = new AppointmentSchedule([
        'date'     => '2020-01-01',
        'time'     => '09:00:00',
        'duration' => 45,
        'status'   => 'scheduled',
        'type'     => 'followup',
    ]);

    expect($appt->isPast())->toBeTrue();
});

it('isPast returns false for future appointment', function () {
    $appt = new AppointmentSchedule([
        'date'     => '2099-12-31',
        'time'     => '09:00:00',
        'duration' => 45,
        'status'   => 'scheduled',
        'type'     => 'followup',
    ]);

    expect($appt->isPast())->toBeFalse();
});

it('isTerminal delegates to status enum (Round 2: never terminal)', function () {
    // Round 2 made every status reversible (e.g. Completed → Scheduled
    // when a therapist mis-clicked complete). The model delegates to
    // the enum, which now returns false for every case.
    $scheduled = new AppointmentSchedule(['status' => AppointmentStatus::Scheduled]);
    $completed = new AppointmentSchedule(['status' => AppointmentStatus::Completed]);
    $cancelled = new AppointmentSchedule(['status' => AppointmentStatus::Cancelled]);
    $missed    = new AppointmentSchedule(['status' => AppointmentStatus::Missed]);

    expect($scheduled->isTerminal())->toBeFalse();
    expect($completed->isTerminal())->toBeFalse();
    expect($cancelled->isTerminal())->toBeFalse();
    expect($missed->isTerminal())->toBeFalse();
});

// ─────────────────────────────────────────────────────────────────────────────
// Multiple patients at the same time slot
// ─────────────────────────────────────────────────────────────────────────────

it('multiple patients can have appointments at the same time slot', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);

    $pu1 = User::factory()->create();
    $pu2 = User::factory()->create();
    $p1 = Patient::factory()->create(['user_id' => $pu1->id, 'therapist_id' => $therapist->user_id]);
    $p2 = Patient::factory()->create(['user_id' => $pu2->id, 'therapist_id' => $therapist->user_id]);

    // Both patients at 10:00 — this must NOT throw a unique constraint error
    AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id, 'patient_id' => $p1->id,
        'date' => '2026-06-15', 'time' => '10:00:00',
        'duration' => 45, 'type' => 'followup', 'status' => 'scheduled',
    ]);
    AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id, 'patient_id' => $p2->id,
        'date' => '2026-06-15', 'time' => '10:00:00',
        'duration' => 45, 'type' => 'initial', 'status' => 'scheduled',
    ]);

    $count = AppointmentSchedule::query()
        ->where('therapist_id', $therapist->user_id)
        ->whereDate('date', '2026-06-15')
        ->count();

    expect($count)->toBe(2);
});
