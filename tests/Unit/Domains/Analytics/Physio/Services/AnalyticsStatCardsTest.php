<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * @return array{TherapistProfile, User}
 */
function analyticsStatCardsMakeTherapist(): array
{
    $user = User::factory()->create();
    $therapist = TherapistProfile::factory()->create(['user_id' => $user->id]);

    return [$therapist, $user];
}

function analyticsStatCardsMakePatient(TherapistProfile $therapist, array $overrides = []): Patient
{
    $patientUser = User::factory()->create();

    return Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
    ], $overrides));
}

beforeEach(function () {
    Cache::flush();
    Carbon::setTestNow(Carbon::parse('2026-06-17 12:00:00')); // Wednesday
});

afterEach(function () {
    Carbon::setTestNow();
});

describe('AnalyticsService::getStatCards active patients', function () {
    it('counts patients with an open-case window overlapping the selected period', function () {
        [$therapist] = analyticsStatCardsMakeTherapist();

        // Open all year — counts in week, month, and year.
        $alwaysOpen = analyticsStatCardsMakePatient($therapist, [
            'created_at' => Carbon::parse('2026-01-01'),
        ]);
        Injury::factory()->create([
            'user_id' => $alwaysOpen->user_id,
            'therapist_id' => $therapist->user_id,
            'status' => 'active',
            'injury_date' => '2026-01-15',
            'end_date' => null,
        ]);

        // Closed mid-May — overlaps May month / year, not June week or June month.
        $closedInMay = analyticsStatCardsMakePatient($therapist, [
            'created_at' => Carbon::parse('2026-04-01'),
        ]);
        Injury::factory()->create([
            'user_id' => $closedInMay->user_id,
            'therapist_id' => $therapist->user_id,
            'status' => 'closed',
            'injury_date' => '2026-04-01',
            'end_date' => '2026-05-20',
        ]);

        // Opened June 10 — overlaps June month / this week, not May.
        $openedInJune = analyticsStatCardsMakePatient($therapist, [
            'created_at' => Carbon::parse('2026-06-10'),
        ]);
        Injury::factory()->create([
            'user_id' => $openedInJune->user_id,
            'therapist_id' => $therapist->user_id,
            'status' => 'on_hold',
            'injury_date' => '2026-06-10',
            'end_date' => null,
        ]);

        $service = app(AnalyticsService::class);
        $tid = (int) $therapist->user_id;

        $weekly = $service->getStatCards(new AnalyticsFilterData(
            therapistId: $tid,
            from: Carbon::parse('2026-06-15'), // Mon
            to: Carbon::parse('2026-06-21'),   // Sun
        ));
        $monthly = $service->getStatCards(new AnalyticsFilterData(
            therapistId: $tid,
            from: Carbon::parse('2026-06-01'),
            to: Carbon::parse('2026-06-30'),
        ));
        $yearly = $service->getStatCards(new AnalyticsFilterData(
            therapistId: $tid,
            from: Carbon::parse('2026-01-01'),
            to: Carbon::parse('2026-12-31'),
        ));

        expect($weekly['active_patients'])->toBe(2)   // alwaysOpen + openedInJune
            ->and($monthly['active_patients'])->toBe(2)
            ->and($yearly['active_patients'])->toBe(3) // + closedInMay
            ->and($weekly['active_patients'])->toBe(
                app(PatientCaseMetricsRepository::class)->countPatientsWithOpenCaseDuring(
                    $tid,
                    Carbon::parse('2026-06-15'),
                    Carbon::parse('2026-06-21'),
                ),
            );
    });

    it('trends against the previous period overlap count, not against zero', function () {
        [$therapist] = analyticsStatCardsMakeTherapist();

        $longStanding = analyticsStatCardsMakePatient($therapist, [
            'created_at' => Carbon::parse('2026-04-01'),
        ]);
        Injury::factory()->create([
            'user_id' => $longStanding->user_id,
            'therapist_id' => $therapist->user_id,
            'status' => 'active',
            'injury_date' => '2026-04-10',
            'end_date' => null,
        ]);

        $alsoLongStanding = analyticsStatCardsMakePatient($therapist, [
            'created_at' => Carbon::parse('2026-04-15'),
        ]);
        Injury::factory()->create([
            'user_id' => $alsoLongStanding->user_id,
            'therapist_id' => $therapist->user_id,
            'status' => 'active',
            'injury_date' => '2026-04-20',
            'end_date' => null,
        ]);

        $newInJune = analyticsStatCardsMakePatient($therapist, [
            'created_at' => Carbon::parse('2026-06-05'),
        ]);
        Injury::factory()->create([
            'user_id' => $newInJune->user_id,
            'therapist_id' => $therapist->user_id,
            'status' => 'active',
            'injury_date' => '2026-06-05',
            'end_date' => null,
        ]);

        $cards = app(AnalyticsService::class)->getStatCards(new AnalyticsFilterData(
            therapistId: (int) $therapist->user_id,
            from: Carbon::parse('2026-06-01'),
            to: Carbon::parse('2026-06-30'),
        ));

        // Previous period = May 2–May 31: only the two long-standing patients.
        expect($cards['active_patients'])->toBe(3)
            ->and($cards['active_patients_trend'])->toBe('+1')
            ->and($cards['active_patients_trend'])->not->toBe('+3')
            ->and($cards['active_patients_trend'])->not->toBe('+2');
    });
});

describe('AnalyticsService::getStatCards sessions in period', function () {
    it('counts appointments in the selected period and changes with week vs month', function () {
        [$therapist] = analyticsStatCardsMakeTherapist();
        $patient = analyticsStatCardsMakePatient($therapist);

        // This week (Mon 15 – Sun 21).
        AppointmentSchedule::create([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-16',
            'time' => '10:00:00',
            'duration' => 45,
            'type' => 'followup',
            'status' => AppointmentStatus::Completed->value,
        ]);
        AppointmentSchedule::create([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-18',
            'time' => '11:00:00',
            'duration' => 45,
            'type' => 'followup',
            'status' => AppointmentStatus::Scheduled->value,
        ]);
        // Earlier in June (outside this week).
        AppointmentSchedule::create([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-03',
            'time' => '10:00:00',
            'duration' => 45,
            'type' => 'followup',
            'status' => AppointmentStatus::Completed->value,
        ]);
        // Cancelled — excluded.
        AppointmentSchedule::create([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-17',
            'time' => '09:00:00',
            'duration' => 45,
            'type' => 'followup',
            'status' => AppointmentStatus::Cancelled->value,
        ]);

        $service = app(AnalyticsService::class);
        $tid = (int) $therapist->user_id;

        $weekly = $service->getStatCards(new AnalyticsFilterData(
            therapistId: $tid,
            from: Carbon::parse('2026-06-15'),
            to: Carbon::parse('2026-06-21'),
        ));
        $monthly = $service->getStatCards(new AnalyticsFilterData(
            therapistId: $tid,
            from: Carbon::parse('2026-06-01'),
            to: Carbon::parse('2026-06-30'),
        ));

        // "Held" counts completed appointments only: the Jun 18 scheduled one
        // has not happened, so the week holds 1 and the month 2.
        expect($weekly['sessions_in_period'])->toBe(1)
            ->and($monthly['sessions_in_period'])->toBe(2)
            ->and($weekly['sessions_in_period'])->not->toBe($monthly['sessions_in_period'])
            ->and(PatientCaseMetricsRepository::ACTIVE_COUNT_TTL_SECONDS)->toBe(60);
    });

    it('trends sessions against the previous period of equal length', function () {
        Carbon::setTestNow(Carbon::parse('2026-06-22 12:00:00'));

        [$therapist] = analyticsStatCardsMakeTherapist();
        $patient = analyticsStatCardsMakePatient($therapist);

        // Current week: 2 completed sessions.
        AppointmentSchedule::create([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-16',
            'time' => '10:00:00',
            'duration' => 45,
            'type' => 'followup',
            'status' => AppointmentStatus::Completed->value,
        ]);
        AppointmentSchedule::create([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-18',
            'time' => '11:00:00',
            'duration' => 45,
            'type' => 'followup',
            'status' => AppointmentStatus::Completed->value,
        ]);
        // Previous week (Jun 8–14): 1 session.
        AppointmentSchedule::create([
            'therapist_id' => $therapist->user_id,
            'patient_id' => $patient->id,
            'date' => '2026-06-10',
            'time' => '10:00:00',
            'duration' => 45,
            'type' => 'followup',
            'status' => AppointmentStatus::Completed->value,
        ]);

        $cards = app(AnalyticsService::class)->getStatCards(new AnalyticsFilterData(
            therapistId: (int) $therapist->user_id,
            from: Carbon::parse('2026-06-15'),
            to: Carbon::parse('2026-06-21'),
        ));

        expect($cards['sessions_in_period'])->toBe(2)
            ->and($cards['sessions_in_period_trend'])->toBe('+1');
    });
});
