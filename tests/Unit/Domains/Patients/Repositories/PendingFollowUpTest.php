<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Sessions\Models\WorkoutSession;
use Carbon\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow('2026-07-22');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('PendingFollowUp includes an open case whose last session was 35 days ago', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
        'session_date' => now()->subDays(35)->toDateString(),
    ]);

    $results = app(PatientCaseMetricsRepository::class)
        ->findPendingFollowUpsForTherapist((int) $therapist->user_id);

    expect($results)->toHaveCount(1)
        ->and($results->first()->patientId)->toBe((int) $patient->id)
        ->and($results->first()->caseId)->toBe((int) $case->id)
        ->and($results->first()->daysSinceLastSession)->toBe(35);
});

it('PendingFollowUp excludes an open case with a session 10 days ago', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create(['status' => 'on_hold']);

    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
        'session_date' => now()->subDays(10)->toDateString(),
    ]);

    expect(app(PatientCaseMetricsRepository::class)
        ->findPendingFollowUpsForTherapist((int) $therapist->user_id))->toBeEmpty();
});

it('PendingFollowUp excludes a closed case regardless of session recency', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->closed()->create();

    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->user_id,
        'session_date' => now()->subDays(60)->toDateString(),
    ]);

    expect(app(PatientCaseMetricsRepository::class)
        ->findPendingFollowUpsForTherapist((int) $therapist->user_id))->toBeEmpty();
});

it('PendingFollowUp excludes cases belonging to another therapist', function (): void {
    $therapist = makeTherapistProfile();
    $otherTherapist = makeTherapistProfile();
    $otherPatient = makePatient((int) $otherTherapist->user_id);

    Injury::factory()->forPatient($otherPatient)->create(['status' => 'active']);

    expect(app(PatientCaseMetricsRepository::class)
        ->findPendingFollowUpsForTherapist((int) $therapist->user_id))->toBeEmpty();
});

it('PendingFollowUp includes an open case that has never had a session', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    $result = app(PatientCaseMetricsRepository::class)
        ->findPendingFollowUpsForTherapist((int) $therapist->user_id)
        ->sole();

    expect($result->caseId)->toBe((int) $case->id)
        ->and($result->lastSessionDate)->toBeNull()
        ->and($result->daysSinceLastSession)->toBeNull();
});

it('batch findAllPendingFollowUpsForTherapist is soft-capped for mail jobs', function (): void {
    expect(PatientCaseMetricsRepository::BATCH_PENDING_FOLLOW_UPS_MAX)->toBe(1000);

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    Injury::factory()->forPatient($patient)->create(['status' => 'active']);

    $results = app(PatientCaseMetricsRepository::class)
        ->findAllPendingFollowUpsForTherapist((int) $therapist->user_id);

    expect($results)->toHaveCount(1)
        ->and($results->count())->toBeLessThanOrEqual(PatientCaseMetricsRepository::BATCH_PENDING_FOLLOW_UPS_MAX);
});
