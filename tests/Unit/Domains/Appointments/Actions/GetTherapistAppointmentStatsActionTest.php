<?php

declare(strict_types=1);

use App\Domains\Appointments\Actions\GetTherapistAppointmentStatsAction;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-05-27 12:00:00')); // Wednesday
    Cache::flush();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('returns today / remaining / missed week counts via frozen cache keys', function (): void {
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);
    $patientUser = User::factory()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ]);

    AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-05-27',
        'time' => '09:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => AppointmentStatus::Scheduled->value,
    ]);
    AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-05-28',
        'time' => '09:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => AppointmentStatus::Scheduled->value,
    ]);
    AppointmentSchedule::create([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-05-26',
        'time' => '09:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => AppointmentStatus::Missed->value,
    ]);

    $action = app(GetTherapistAppointmentStatsAction::class);
    $stats = $action->execute((int) $therapist->user_id);

    expect($stats->todayCount)->toBe(1)
        ->and($stats->remainingWeekCount)->toBe(2)
        ->and($stats->missedWeekCount)->toBe(1);

    expect(Cache::has(GetTherapistAppointmentStatsAction::todayCountKey((int) $therapist->user_id)))->toBeTrue()
        ->and(Cache::has(GetTherapistAppointmentStatsAction::remainingWeekKey((int) $therapist->user_id)))->toBeTrue()
        ->and(Cache::has(GetTherapistAppointmentStatsAction::missedWeekKey((int) $therapist->user_id)))->toBeTrue();

    // Second call is a cache hit — same counts.
    expect($action->todayCount((int) $therapist->user_id))->toBe(1);

    GetTherapistAppointmentStatsAction::forgetCache((int) $therapist->user_id);

    expect(Cache::has(GetTherapistAppointmentStatsAction::todayCountKey((int) $therapist->user_id)))->toBeFalse();
});
