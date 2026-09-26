<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

/*
 * One lapsed definition for the Analytics inactive list, dashboard/briefing
 * follow-ups, key insight and the monthly neglected-cases email:
 * open case (active|on_hold), activity = later of last workout session on the
 * case and last completed appointment for the patient (this therapist only),
 * no activity → measured from case start, lapsed after 30 days.
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-16 10:00:00');
    $this->therapist = User::factory()->therapist()->create();
    $this->repo = app(PatientCaseMetricsRepository::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function lapsedPatient(User $therapist): Patient
{
    return Patient::factory()->create(['therapist_id' => $therapist->id]);
}

function lapsedCase(Patient $patient, string $status = 'active', string $startedDaysAgo = '60'): Injury
{
    return Injury::factory()->forPatient($patient)->create([
        'status' => $status,
        'injury_date' => now()->subDays((int) $startedDaysAgo)->toDateString(),
        'end_date' => $status === 'closed' ? now()->subDays(5)->toDateString() : null,
    ]);
}

function lapsedSession(Injury $case, int $daysAgo, ?int $therapistId = null): void
{
    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistId ?? $case->therapist_id,
        'session_date' => now()->subDays($daysAgo)->toDateString(),
    ]);
}

function lapsedCompletedAppointment(Patient $patient, int $daysAgo): void
{
    AppointmentSchedule::factory()->create([
        'therapist_id' => $patient->therapist_id,
        'patient_id' => $patient->id,
        'date' => now()->subDays($daysAgo)->toDateString(),
        'status' => 'completed',
    ]);
}

/**
 * @return list<int>
 */
function lapsedCaseIds(PatientCaseMetricsRepository $repo, User $therapist): array
{
    return $repo->findPendingFollowUpsForTherapist((int) $therapist->id, 50)
        ->pluck('caseId')
        ->sort()
        ->values()
        ->all();
}

it('flags an open case whose last session was 40 days ago', function (): void {
    $case = lapsedCase(lapsedPatient($this->therapist));
    lapsedSession($case, 40);

    $row = $this->repo->findPendingFollowUpsForTherapist((int) $this->therapist->id)->sole();

    expect($row->caseId)->toBe($case->id)
        ->and($row->daysSinceLastSession)->toBe(40);
});

it('treats a recent completed appointment as activity for the case', function (): void {
    $patient = lapsedPatient($this->therapist);
    $case = lapsedCase($patient);
    lapsedSession($case, 40);
    lapsedCompletedAppointment($patient, 5);

    expect(lapsedCaseIds($this->repo, $this->therapist))->toBe([]);
});

it('treats a recent workout session as activity even without appointments', function (): void {
    $patient = lapsedPatient($this->therapist);
    $case = lapsedCase($patient);
    lapsedCompletedAppointment($patient, 40);
    lapsedSession($case, 3);

    expect($this->repo->countLapsedPatientsForTherapist((int) $this->therapist->id))->toBe(0);
});

it('includes on-hold cases', function (): void {
    $case = lapsedCase(lapsedPatient($this->therapist), 'on_hold');
    lapsedSession($case, 45);

    expect(lapsedCaseIds($this->repo, $this->therapist))->toBe([$case->id]);
});

it('excludes closed cases', function (): void {
    $case = lapsedCase(lapsedPatient($this->therapist), 'closed');
    lapsedSession($case, 45);

    expect(lapsedCaseIds($this->repo, $this->therapist))->toBe([]);
});

it('does not flag a case opened within the window that has no activity yet', function (): void {
    lapsedCase(lapsedPatient($this->therapist), 'active', '10');

    expect(lapsedCaseIds($this->repo, $this->therapist))->toBe([]);
});

it('flags a case with no activity once its start is older than the window', function (): void {
    $case = lapsedCase(lapsedPatient($this->therapist), 'active', '45');

    $row = $this->repo->findPendingFollowUpsForTherapist((int) $this->therapist->id)->sole();

    expect($row->caseId)->toBe($case->id)
        ->and($row->lastSessionDate)->toBeNull()
        ->and($row->daysSinceLastSession)->toBeNull();

    $patientRow = $this->repo->findLapsedPatientsForTherapist((int) $this->therapist->id)[0];

    expect($patientRow['last_session_date'])->toBeNull()
        ->and($patientRow['days_inactive'])->toBe(45);
});

it('ignores another therapist activity and cases for a shared patient user', function (): void {
    $other = User::factory()->therapist()->create();
    $patientUser = User::factory()->patient()->create();

    $mine = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $this->therapist->id]);
    $theirs = Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $other->id]);

    $myCase = lapsedCase($mine);
    lapsedSession($myCase, 40);

    $theirCase = lapsedCase($theirs);
    lapsedSession($theirCase, 50);
    lapsedCompletedAppointment($theirs, 2);

    expect(lapsedCaseIds($this->repo, $this->therapist))->toBe([$myCase->id]);
});

it('excludes unlinked (soft-deleted) patients', function (): void {
    $patient = lapsedPatient($this->therapist);
    lapsedSession(lapsedCase($patient), 40);
    $patient->delete();

    expect(lapsedCaseIds($this->repo, $this->therapist))->toBe([])
        ->and($this->repo->countLapsedPatientsForTherapist((int) $this->therapist->id))->toBe(0);
});

it('rolls lapsed cases up to one row per patient', function (): void {
    $patient = lapsedPatient($this->therapist);
    lapsedSession(lapsedCase($patient), 40);
    lapsedSession(lapsedCase($patient, 'on_hold'), 70);

    $rows = $this->repo->findLapsedPatientsForTherapist((int) $this->therapist->id);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['patient_id'])->toBe($patient->id)
        ->and($rows[0]['open_cases_count'])->toBe(2)
        ->and($rows[0]['days_inactive'])->toBe(40)
        ->and($this->repo->countLapsedPatientsForTherapist((int) $this->therapist->id))->toBe(1);
});

it('gives every surface the same set of lapsed patients', function (): void {
    $a = lapsedPatient($this->therapist);
    lapsedSession(lapsedCase($a), 40);

    $b = lapsedPatient($this->therapist);
    lapsedCompletedAppointment($b, 60);
    lapsedCase($b, 'on_hold');

    $c = lapsedPatient($this->therapist);
    lapsedCase($c, 'active', '5');

    $therapistId = (int) $this->therapist->id;

    $followUpPatients = $this->repo->findPendingFollowUpsForTherapist($therapistId, 50)
        ->pluck('patientId')->unique()->sort()->values()->all();
    $batchPatients = $this->repo->findAllPendingFollowUpsForTherapist($therapistId)
        ->pluck('patientId')->unique()->sort()->values()->all();
    $analyticsPatients = collect(app(AnalyticsRepository::class)->getInactivePatients($therapistId)['patients'])
        ->pluck('patient_id')->sort()->values()->all();
    $exportPatients = collect(app(AnalyticsRepository::class)->getInactivePatientsForExport($therapistId))
        ->pluck('patient_id')->sort()->values()->all();

    $expected = collect([$a->id, $b->id])->sort()->values()->all();

    expect($followUpPatients)->toBe($expected)
        ->and($batchPatients)->toBe($expected)
        ->and($analyticsPatients)->toBe($expected)
        ->and($exportPatients)->toBe($expected)
        ->and(app(AnalyticsRepository::class)->getInactivePatients($therapistId)['flagged_count'])->toBe(2);
});
