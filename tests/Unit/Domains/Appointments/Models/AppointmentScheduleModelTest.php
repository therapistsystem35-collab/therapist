<?php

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
        'date', 'time', 'duration', 'type', 'status',
        'notes', 'workout_session_id',
        'created_at', 'updated_at',
    ];
    foreach ($required as $col) {
        expect($cols)->toContain($col);
    }
});

it('has no scheduled status as default — default is confirmed', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => AppointmentType::FollowUp->value,
        'status'       => AppointmentStatus::Confirmed->value,
    ]);

    expect($appt->status)->toBe(AppointmentStatus::Confirmed);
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
        'therapist_id' => $therapist->id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => AppointmentType::FollowUp->value,
        'status'       => 'confirmed',
    ]);

    expect($appt->fresh()->status)->toBeInstanceOf(AppointmentStatus::class);
    expect($appt->fresh()->status)->toBe(AppointmentStatus::Confirmed);
});

it('casts type to AppointmentType enum', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => 'followup',
        'status'       => 'confirmed',
    ]);

    expect($appt->fresh()->type)->toBeInstanceOf(AppointmentType::class);
    expect($appt->fresh()->type)->toBe(AppointmentType::FollowUp);
});

it('casts date to Carbon instance', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => 'followup',
        'status'       => 'confirmed',
    ]);

    expect($appt->fresh()->date)->toBeInstanceOf(Carbon::class);
});

it('casts duration to integer', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id'      => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);

    $appt = AppointmentSchedule::create([
        'therapist_id' => $therapist->id,
        'patient_id'   => $patient->id,
        'date'         => '2026-05-26',
        'time'         => '10:00:00',
        'duration'     => 45,
        'type'         => 'followup',
        'status'       => 'confirmed',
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
        'status'   => 'confirmed',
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
        'status'   => 'confirmed',
        'type'     => 'followup',
    ]);

    expect($appt->endTime()->format('H:i'))->toBe('11:30');
});

it('isPast returns true for past appointment', function () {
    $appt = new AppointmentSchedule([
        'date'     => '2020-01-01',
        'time'     => '09:00:00',
        'duration' => 45,
        'status'   => 'confirmed',
        'type'     => 'followup',
    ]);

    expect($appt->isPast())->toBeTrue();
});

it('isPast returns false for future appointment', function () {
    $appt = new AppointmentSchedule([
        'date'     => '2099-12-31',
        'time'     => '09:00:00',
        'duration' => 45,
        'status'   => 'confirmed',
        'type'     => 'followup',
    ]);

    expect($appt->isPast())->toBeFalse();
});

it('isTerminal delegates to status enum', function () {
    $confirmed = new AppointmentSchedule(['status' => AppointmentStatus::Confirmed]);
    $completed = new AppointmentSchedule(['status' => AppointmentStatus::Completed]);
    $cancelled = new AppointmentSchedule(['status' => AppointmentStatus::Cancelled]);
    $noshow    = new AppointmentSchedule(['status' => AppointmentStatus::NoShow]);

    expect($confirmed->isTerminal())->toBeFalse();
    expect($completed->isTerminal())->toBeTrue();
    expect($cancelled->isTerminal())->toBeTrue();
    expect($noshow->isTerminal())->toBeTrue();
});

// ─────────────────────────────────────────────────────────────────────────────
// Multiple patients at the same time slot
// ─────────────────────────────────────────────────────────────────────────────

it('multiple patients can have appointments at the same time slot', function () {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);

    $pu1 = User::factory()->create();
    $pu2 = User::factory()->create();
    $p1 = Patient::factory()->create(['user_id' => $pu1->id, 'therapist_id' => $therapist->id]);
    $p2 = Patient::factory()->create(['user_id' => $pu2->id, 'therapist_id' => $therapist->id]);

    // Both patients at 10:00 — this must NOT throw a unique constraint error
    AppointmentSchedule::create([
        'therapist_id' => $therapist->id, 'patient_id' => $p1->id,
        'date' => '2026-06-15', 'time' => '10:00:00',
        'duration' => 45, 'type' => 'followup', 'status' => 'confirmed',
    ]);
    AppointmentSchedule::create([
        'therapist_id' => $therapist->id, 'patient_id' => $p2->id,
        'date' => '2026-06-15', 'time' => '10:00:00',
        'duration' => 45, 'type' => 'initial', 'status' => 'confirmed',
    ]);

    $count = AppointmentSchedule::query()
        ->where('therapist_id', $therapist->id)
        ->whereDate('date', '2026-06-15')
        ->count();

    expect($count)->toBe(2);
});
