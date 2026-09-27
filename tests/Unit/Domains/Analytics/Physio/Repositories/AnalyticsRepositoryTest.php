<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

/**
 * @return array{TherapistProfile, User}
 */
function analyticsMakeTherapist(): array
{
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);

    return [$therapist, $user];
}

function analyticsMakePatient(TherapistProfile $therapist, array $overrides = []): Patient
{
    $patientUser = User::factory()->create();

    return Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ], $overrides));
}

function analyticsMakeAppointment(
    TherapistProfile $therapist,
    Patient $patient,
    array $overrides = [],
): AppointmentSchedule {
    return AppointmentSchedule::create(array_merge([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-06-01',
        'time' => '10:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => AppointmentStatus::Scheduled->value,
    ], $overrides));
}

function analyticsMakeActiveInjury(
    TherapistProfile $therapist,
    Patient $patient,
    array $overrides = [],
): Injury {
    return Injury::factory()->create(array_merge([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
        'status' => 'active',
        'injury_date' => Carbon::today()->subDays(60)->toDateString(),
    ], $overrides));
}

beforeEach(function () {
    Carbon::setTestNow('2026-06-16 10:00:00');

    $this->repo = app(AnalyticsRepository::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

describe('getStatCards', function () {
    it('counts only therapist-confirmed completions, scoped to the therapist', function () {
        [$t1] = analyticsMakeTherapist();
        [$t2] = analyticsMakeTherapist();
        $p1 = analyticsMakePatient($t1);
        $p2 = analyticsMakePatient($t2);

        analyticsMakeAppointment($t1, $p1, [
            'date' => '2026-06-10',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
        ]);
        analyticsMakeAppointment($t1, $p1, [
            'date' => '2026-06-12',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
        ]);
        // Auto-closed at end time: "unconfirmed", must not count as a session.
        analyticsMakeAppointment($t1, $p1, [
            'date' => '2026-06-13',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::System->value,
        ]);
        analyticsMakeAppointment($t2, $p2, [
            'date' => '2026-06-11',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
        ]);

        $from = Carbon::parse('2026-06-01');
        $to = Carbon::parse('2026-06-30');

        $stats = $this->repo->getStatCards($t1->user_id, $from, $to);

        expect($stats['sessions_completed'])->toBe(2);
    });

    it('counts every non-cancelled, non-missed appointment as held, confirmed or not', function () {
        [$therapist] = analyticsMakeTherapist();
        $patient = analyticsMakePatient($therapist);

        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-10',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
        ]);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-11',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::System->value,
        ]);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-12',
            'status' => AppointmentStatus::Scheduled->value,
        ]);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-13',
            'status' => AppointmentStatus::Cancelled->value,
        ]);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-14',
            'status' => AppointmentStatus::Missed->value,
        ]);

        $stats = $this->repo->getStatCards(
            $therapist->user_id,
            Carbon::parse('2026-06-01'),
            Carbon::parse('2026-06-30'),
        );

        // 1 confirmed of the 3 held — the gap is what the two cards explain.
        // Scheduled past appointments are held; cancelled and missed are not.
        expect($stats['sessions_completed'])->toBe(1)
            ->and($stats['sessions_in_period'])->toBe(3);
    });
});

describe('getUnbookedOpenCasePatients', function () {
    it('flags an open case with no upcoming appointment', function () {
        [$therapist] = analyticsMakeTherapist();
        $patient = analyticsMakePatient($therapist);

        analyticsMakeActiveInjury($therapist, $patient);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => Carbon::today()->subDays(40)->toDateString(),
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
        ]);

        $unbooked = $this->repo->getUnbookedOpenCasePatients($therapist->user_id);

        expect($unbooked['flagged_count'])->toBe(1)
            ->and($unbooked['patients'])->toHaveCount(1)
            ->and($unbooked['patients'][0]['patient_id'])->toBe($patient->id)
            ->and($unbooked['patients'][0]['open_cases_count'])->toBeGreaterThan(0);
    });

    it('does not flag a patient who has an upcoming appointment', function () {
        [$therapist] = analyticsMakeTherapist();
        $patient = analyticsMakePatient($therapist);

        analyticsMakeActiveInjury($therapist, $patient);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => Carbon::today()->addDays(3)->toDateString(),
            'status' => AppointmentStatus::Scheduled->value,
        ]);

        $unbooked = $this->repo->getUnbookedOpenCasePatients($therapist->user_id);

        expect($unbooked['flagged_count'])->toBe(0)
            ->and($unbooked['patients'])->toBeEmpty();
    });

    it('excludes patients with no open cases', function () {
        [$therapist] = analyticsMakeTherapist();
        $patient = analyticsMakePatient($therapist);

        analyticsMakeAppointment($therapist, $patient, [
            'date' => Carbon::today()->subDays(40)->toDateString(),
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
        ]);

        $unbooked = $this->repo->getUnbookedOpenCasePatients($therapist->user_id);

        expect($unbooked['flagged_count'])->toBe(0)
            ->and($unbooked['patients'])->toBeEmpty();
    });

    it('caps the UI list while the export stays unbounded', function () {
        [$therapist] = analyticsMakeTherapist();
        $limit = AnalyticsRepository::UI_PATIENT_LIST_LIMIT;

        for ($i = 0; $i < $limit + 5; $i++) {
            $patient = analyticsMakePatient($therapist, [
                'created_at' => Carbon::today()->subDays(45),
            ]);
            analyticsMakeActiveInjury($therapist, $patient);
        }

        $unbooked = $this->repo->getUnbookedOpenCasePatients($therapist->user_id);

        expect($unbooked['flagged_count'])->toBe($limit + 5)
            ->and($unbooked['patients'])->toHaveCount($limit);

        $exported = $this->repo->getUnbookedOpenCasePatientsForExport($therapist->user_id);
        expect($exported)->toHaveCount($limit + 5);
    });
});

describe('getAppointmentsByStatus', function () {
    it('splits appointments by terminal outcome and excludes scheduled appointments', function () {
        [$therapist] = analyticsMakeTherapist();
        $patient = analyticsMakePatient($therapist);

        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-10',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
        ]);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-10',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::System->value,
        ]);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-11',
            'status' => AppointmentStatus::Scheduled->value,
        ]);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-12',
            'status' => AppointmentStatus::Cancelled->value,
        ]);
        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-13',
            'status' => AppointmentStatus::Missed->value,
        ]);

        $result = $this->repo->getAppointmentsByStatus(
            $therapist->user_id,
            Carbon::parse('2026-06-01'),
            Carbon::parse('2026-06-30'),
        );

        expect($result['labels'])->toHaveCount(30)
            ->and(array_sum($result['completed']))->toBe(1)
            ->and(array_sum($result['cancelled']))->toBe(1)
            ->and(array_sum($result['missed']))->toBe(1)
            ->and($result)->not->toHaveKey('scheduled');
    });
});

describe('getCasesOpenedVsClosed', function () {
    it('groups correctly by month for ranges longer than 31 days', function () {
        [$therapist, $therapistUser] = analyticsMakeTherapist();
        $patient = analyticsMakePatient($therapist);

        Injury::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => $therapistUser->id,
            'injury_date' => '2026-01-15',
            'end_date' => null,
            'status' => 'active',
        ]);
        Injury::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => $therapistUser->id,
            'injury_date' => '2026-02-10',
            'end_date' => '2026-02-28',
            'status' => 'closed',
        ]);

        $result = $this->repo->getCasesOpenedVsClosed(
            $therapist->user_id,
            Carbon::parse('2026-01-01'),
            Carbon::parse('2026-02-28'),
        );

        expect($result['labels'])->toBe(['Jan 2026', 'Feb 2026'])
            ->and($result['opened'])->toBe([1, 1])
            ->and($result['closed'])->toBe([0, 1]);
    });

    it('groups correctly by day for ranges of 31 days or fewer', function () {
        [$therapist, $therapistUser] = analyticsMakeTherapist();
        $patient = analyticsMakePatient($therapist);

        Injury::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => $therapistUser->id,
            'injury_date' => '2026-06-02',
            'end_date' => null,
            'status' => 'active',
        ]);
        Injury::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => $therapistUser->id,
            'injury_date' => '2026-06-04',
            'end_date' => '2026-06-04',
            'status' => 'closed',
        ]);

        $result = $this->repo->getCasesOpenedVsClosed(
            $therapist->user_id,
            Carbon::parse('2026-06-01'),
            Carbon::parse('2026-06-07'),
        );

        expect($result['labels'])->toHaveCount(7)
            ->and($result['opened'])->toBe([0, 1, 0, 1, 0, 0, 0])
            ->and($result['closed'])->toBe([0, 0, 0, 1, 0, 0, 0]);
    });
});

describe('analytics cache', function () {
    it('serves cached stat cards until the cache is busted', function () {
        [$therapist] = analyticsMakeTherapist();
        $patient = analyticsMakePatient($therapist);
        $from = Carbon::parse('2026-06-01');
        $to = Carbon::parse('2026-06-30');

        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-10',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
        ]);

        $first = $this->repo->getStatCards($therapist->user_id, $from, $to);
        expect($first['sessions_completed'])->toBe(1);

        analyticsMakeAppointment($therapist, $patient, [
            'date' => '2026-06-12',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
        ]);

        // Creating an appointment bumps the analytics cache version via observer,
        // so the next read must reflect the new completed session.
        $afterWrite = $this->repo->getStatCards($therapist->user_id, $from, $to);
        expect($afterWrite['sessions_completed'])->toBe(2);

        $staleKey = AnalyticsRepository::metricCacheKey(
            $therapist->user_id,
            'stat-cards',
            $from,
            $to,
        );

        // Freeze the current versioned entry, then write without going through
        // Eloquent observers to prove Cache::remember is used.
        \Illuminate\Support\Facades\Cache::put($staleKey, $afterWrite, 120);

        \Illuminate\Support\Facades\DB::table('appointment_schedules')->insert([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-14',
            'time' => '11:00:00',
            'duration' => 45,
            'type' => 'followup',
            'status' => AppointmentStatus::Completed->value,
            'status_source' => AppointmentStatusSource::Therapist->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cached = $this->repo->getStatCards($therapist->user_id, $from, $to);
        expect($cached['sessions_completed'])->toBe(2);

        AnalyticsRepository::bustAnalyticsCache($therapist->user_id);

        $fresh = $this->repo->getStatCards($therapist->user_id, $from, $to);
        expect($fresh['sessions_completed'])->toBe(3);
    });

    it('keeps the mid-treatment list cache when the versioned analytics cache is busted', function () {
        [$therapist] = analyticsMakeTherapist();
        $patient = analyticsMakePatient($therapist, [
            'created_at' => Carbon::today()->subDays(60),
        ]);
        analyticsMakeActiveInjury($therapist, $patient);

        $key = AnalyticsRepository::unbookedPatientsCacheKey($therapist->user_id);
        $this->repo->getUnbookedOpenCasePatients($therapist->user_id);

        expect(\Illuminate\Support\Facades\Cache::has($key))->toBeTrue();

        AnalyticsRepository::bustAnalyticsCache($therapist->user_id);

        expect(\Illuminate\Support\Facades\Cache::has($key))->toBeTrue();
    });
});
