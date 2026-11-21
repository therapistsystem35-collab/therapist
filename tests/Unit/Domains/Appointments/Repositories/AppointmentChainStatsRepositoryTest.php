<?php

declare(strict_types=1);

use App\Domains\Appointments\DTO\AppointmentChainStatsData;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Interface\Repositories\IAppointmentChainStatsRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Support\AppointmentUpcomingRule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

// ─────────────────────────────────────────────────────────────────────────────
// Local test setup helpers — no global state
// ─────────────────────────────────────────────────────────────────────────────

function chainStatsTherapist(): TherapistProfile
{
    return TherapistProfile::factory()->create(['user_id' => User::factory()->create()->id]);
}

function chainStatsPatient(TherapistProfile $therapist): Patient
{
    return Patient::factory()->create([
        'user_id' => User::factory()->create()->id,
        'therapist_id' => $therapist->user_id,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function chainStatsAppt(TherapistProfile $therapist, Patient $patient, array $overrides = []): AppointmentSchedule
{
    return AppointmentSchedule::create(array_merge([
        'therapist_id' => $therapist->user_id,
        'patient_id' => $patient->id,
        'date' => '2026-10-01',
        'time' => '10:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => 'completed',
    ], $overrides));
}

/** Practice-zone wall clock used as "now" throughout. */
const CHAIN_STATS_NOW = '2026-11-04 12:00:00';

function chainStats(TherapistProfile $therapist, Patient $patient, ?string $from = null, ?string $to = null): AppointmentChainStatsData
{
    return (new AppointmentRepository)->statusCountsForPatient(
        (int) $therapist->user_id,
        (int) $patient->id,
        $from,
        $to,
        CHAIN_STATS_NOW,
    );
}

// ═════════════════════════════════════════════════════════════════════════════
// statusCountsForPatient
// ═════════════════════════════════════════════════════════════════════════════

it('is bound to the repository behind its interface', function (): void {
    expect(app(IAppointmentChainStatsRepository::class))->toBeInstanceOf(AppointmentRepository::class);
});

it('counts each status for the patient', function (): void {
    $therapist = chainStatsTherapist();
    $patient = chainStatsPatient($therapist);
    chainStatsAppt($therapist, $patient, ['status' => 'completed']);
    chainStatsAppt($therapist, $patient, ['status' => 'completed', 'date' => '2026-10-02']);
    chainStatsAppt($therapist, $patient, ['status' => 'cancelled', 'date' => '2026-10-03']);
    chainStatsAppt($therapist, $patient, ['status' => 'missed', 'date' => '2026-10-04']);
    chainStatsAppt($therapist, $patient, ['status' => 'scheduled', 'date' => '2026-11-20']);

    expect(chainStats($therapist, $patient)->toArray())->toBe([
        'total' => 5,
        'completed' => 2,
        'cancelled' => 1,
        'missed' => 1,
        'upcoming' => 1,
    ]);
});

it('returns zeros for statuses the patient has none of, and for an empty chain', function (): void {
    $therapist = chainStatsTherapist();
    $patient = chainStatsPatient($therapist);

    expect(chainStats($therapist, $patient)->toArray())->toBe([
        'total' => 0, 'completed' => 0, 'cancelled' => 0, 'missed' => 0, 'upcoming' => 0,
    ]);

    chainStatsAppt($therapist, $patient, ['status' => 'completed']);

    expect(chainStats($therapist, $patient))
        ->total->toBe(1)
        ->completed->toBe(1)
        ->cancelled->toBe(0)
        ->missed->toBe(0)
        ->upcoming->toBe(0);
});

it('runs one grouped query', function (): void {
    $therapist = chainStatsTherapist();
    $patient = chainStatsPatient($therapist);
    chainStatsAppt($therapist, $patient);
    chainStatsAppt($therapist, $patient, ['status' => 'cancelled']);

    DB::enableQueryLog();
    chainStats($therapist, $patient);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1)
        ->and($queries[0]['query'])->toContain('group by "status"');
});

it('applies the inclusive date range', function (): void {
    $therapist = chainStatsTherapist();
    $patient = chainStatsPatient($therapist);
    chainStatsAppt($therapist, $patient, ['date' => '2026-09-30']);
    chainStatsAppt($therapist, $patient, ['date' => '2026-10-01', 'status' => 'cancelled']);
    chainStatsAppt($therapist, $patient, ['date' => '2026-10-02']);
    chainStatsAppt($therapist, $patient, ['date' => '2026-10-03']);

    expect(chainStats($therapist, $patient, '2026-10-01', '2026-10-02'))
        ->total->toBe(2)
        ->completed->toBe(1)
        ->cancelled->toBe(1);

    expect(chainStats($therapist, $patient, '2026-10-03', '2026-10-03')->total)->toBe(1)
        ->and(chainStats($therapist, $patient, '2026-12-01', '2026-12-01')->total)->toBe(0);
});

it("never counts another therapist's appointments or another patient's", function (): void {
    $therapist = chainStatsTherapist();
    $patient = chainStatsPatient($therapist);
    chainStatsAppt($therapist, $patient);

    $other = chainStatsTherapist();
    // Same patient row, booked under another therapist: must not leak into this chain.
    chainStatsAppt($other, $patient, ['status' => 'cancelled']);
    chainStatsAppt($other, $patient, ['status' => 'scheduled', 'date' => '2026-11-20']);
    chainStatsAppt($therapist, chainStatsPatient($therapist), ['status' => 'missed']);

    expect(chainStats($therapist, $patient)->toArray())->toBe([
        'total' => 1, 'completed' => 1, 'cancelled' => 0, 'missed' => 0, 'upcoming' => 0,
    ]);
});

it('drops a deleted appointment (deletes are hard, there is no soft delete)', function (): void {
    $therapist = chainStatsTherapist();
    $patient = chainStatsPatient($therapist);
    chainStatsAppt($therapist, $patient);
    $gone = chainStatsAppt($therapist, $patient, ['status' => 'cancelled']);

    (new AppointmentRepository)->delete((int) $gone->id, AppointmentStatusSource::Therapist, (int) $therapist->user_id);

    expect(chainStats($therapist, $patient))
        ->total->toBe(1)
        ->cancelled->toBe(0);
});

// ═════════════════════════════════════════════════════════════════════════════
// Upcoming rule: scheduled AND start after now (practice-zone wall clock)
// ═════════════════════════════════════════════════════════════════════════════

it('counts a future scheduled visit as upcoming, and not a past one still scheduled', function (): void {
    $therapist = chainStatsTherapist();
    $patient = chainStatsPatient($therapist);
    $future = chainStatsAppt($therapist, $patient, ['status' => 'scheduled', 'date' => '2026-11-20']);
    $laterToday = chainStatsAppt($therapist, $patient, ['status' => 'scheduled', 'date' => '2026-11-04', 'time' => '15:00:00']);
    $earlierToday = chainStatsAppt($therapist, $patient, ['status' => 'scheduled', 'date' => '2026-11-04', 'time' => '09:00:00']);
    $pastStuck = chainStatsAppt($therapist, $patient, ['status' => 'scheduled', 'date' => '2026-10-12', 'time' => '22:01:00']);
    $cancelledFuture = chainStatsAppt($therapist, $patient, ['status' => 'cancelled', 'date' => '2026-11-25']);

    $stats = chainStats($therapist, $patient);

    // Past rows still Scheduled fall in no bucket: they count in the total only.
    expect($stats)
        ->total->toBe(5)
        ->upcoming->toBe(2)
        ->completed->toBe(0)
        ->cancelled->toBe(1);

    // The per-row flag uses the very same rule.
    $flags = collect([$future, $laterToday, $earlierToday, $pastStuck, $cancelledFuture])
        ->map(fn (AppointmentSchedule $row): bool => AppointmentUpcomingRule::matches($row->fresh(), CHAIN_STATS_NOW))
        ->all();
    expect($flags)->toBe([true, true, false, false, false]);
});

it('treats a visit starting exactly now as no longer upcoming', function (): void {
    $therapist = chainStatsTherapist();
    $patient = chainStatsPatient($therapist);
    $row = chainStatsAppt($therapist, $patient, ['status' => 'scheduled', 'date' => '2026-11-04', 'time' => '12:00:00']);

    expect(chainStats($therapist, $patient)->upcoming)->toBe(0)
        ->and(AppointmentUpcomingRule::matches($row->fresh(), CHAIN_STATS_NOW))->toBeFalse();
});
