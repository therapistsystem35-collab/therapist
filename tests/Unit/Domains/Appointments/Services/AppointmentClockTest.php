<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Exceptions\InvalidAppointmentTimezoneException;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

function clockTherapist(string $zone = 'Asia/Beirut'): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->create(['user_id' => $user->id, 'timezone' => $zone]);

    return $user;
}

function clockAppointment(User $therapist, string $date, string $time, string $zone, int $duration = 45): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => null,
        'guest_patient_name' => 'Walk In',
        'date' => $date,
        'time' => $time,
        'timezone' => $zone,
        'duration' => $duration,
        'status' => AppointmentStatus::Scheduled->value,
    ]);
}

function clock(): IAppointmentClock
{
    return app(IAppointmentClock::class);
}

beforeEach(function (): void {
    config(['app.timezone' => 'Asia/Beirut']);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('is bound as a scoped service behind its interface', function (): void {
    expect(clock())->toBeInstanceOf(AppointmentClock::class)
        ->and(clock())->toBe(clock());
});

describe('zone resolution', function (): void {
    it('governs instants by the practice zone, whatever zone the row is labelled in', function (): void {
        $appointment = clockAppointment(clockTherapist('Asia/Beirut'), '2026-10-10', '09:00:00', 'Africa/Freetown');

        expect(clock()->zoneFor($appointment))->toBe('Asia/Beirut')
            ->and(clock()->displayZoneFor($appointment))->toBe('Africa/Freetown');
    });

    it('follows the current practice zone after it changes, without touching the row', function (): void {
        $therapist = clockTherapist('Asia/Beirut');
        $appointment = clockAppointment($therapist, '2026-10-10', '09:00:00', 'Asia/Beirut');

        TherapistProfile::query()->where('user_id', $therapist->id)->update(['timezone' => 'Africa/Freetown']);

        expect(clock()->zoneFor($appointment))->toBe('Africa/Freetown')
            ->and(clock()->startAt($appointment)->utc()->toDateTimeString())->toBe('2026-10-10 09:00:00')
            ->and($appointment->fresh()->timezone)->toBe('Asia/Beirut');
    });

    it('labels with the practice zone and reports once for an unusable stored label zone', function (): void {
        Exceptions::fake();
        $appointment = clockAppointment(clockTherapist('Africa/Freetown'), '2026-10-10', '09:00:00', 'Bogus/Zone');

        $first = clock()->displayZoneFor($appointment);
        clock()->displayStartAt($appointment);
        clock()->labelFor($appointment);
        clock()->startAt($appointment);

        expect($first)->toBe('Africa/Freetown');
        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (InvalidAppointmentTimezoneException $e): bool => str_contains($e->getMessage(), 'Bogus/Zone'));
    });

    it('treats an empty stored label zone as unusable', function (): void {
        Exceptions::fake();
        $appointment = clockAppointment(clockTherapist('America/Toronto'), '2026-10-10', '09:00:00', '');

        expect(clock()->displayZoneFor($appointment))->toBe('America/Toronto');
        Exceptions::assertReportedCount(1);
    });

    it('falls back quietly for an unsaved appointment that never had a zone', function (): void {
        Exceptions::fake();
        $therapist = clockTherapist('Africa/Freetown');
        $appointment = new AppointmentSchedule([
            'therapist_id' => $therapist->id,
            'date' => '2026-10-10',
            'time' => '09:00:00',
            'duration' => 45,
        ]);

        expect(clock()->zoneFor($appointment))->toBe('Africa/Freetown')
            ->and(clock()->displayZoneFor($appointment))->toBe('Africa/Freetown');
        Exceptions::assertNothingReported();
    });

    it('falls back to the default zone when the practice zone is unusable too', function (): void {
        Exceptions::fake();
        $appointment = clockAppointment(clockTherapist('Nope/Zone'), '2026-10-10', '09:00:00', 'Bogus/Zone');

        expect(clock()->zoneFor($appointment))->toBe('Asia/Beirut')
            ->and(clock()->displayZoneFor($appointment))->toBe('Asia/Beirut');
        Exceptions::assertReportedCount(2);
    });

    it('reads the practice zone from the therapist profile', function (): void {
        expect(clock()->practiceZone((int) clockTherapist('America/Toronto')->id))->toBe('America/Toronto')
            ->and(clock()->practiceZone(999_999))->toBe('Asia/Beirut');
    });

    it('memoizes practiceZone lookups within the scoped clock', function (): void {
        $therapist = clockTherapist('America/Toronto');
        $clock = clock();
        $queries = 0;

        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'therapist_profiles')) {
                $queries++;
            }
        });

        expect($clock->practiceZone((int) $therapist->id))->toBe('America/Toronto')
            ->and($clock->practiceZone((int) $therapist->id))->toBe('America/Toronto')
            ->and($queries)->toBe(1);
    });

    it('accepts any zone PHP can load and rejects the rest', function (): void {
        expect(clock()->isValidZone('Africa/Freetown'))->toBeTrue()
            ->and(clock()->isValidZone('US/Eastern'))->toBeTrue()
            ->and(clock()->isValidZone('Bogus/Zone'))->toBeFalse()
            ->and(clock()->isValidZone(''))->toBeFalse();
    });
});

describe('instants', function (): void {
    it('reads the wall clock in the practice zone, not the app zone or the row label', function (): void {
        $freetown = clockTherapist('Africa/Freetown');
        $labelledBeirut = clockAppointment($freetown, '2026-10-10', '09:00:00', 'Asia/Beirut');
        $labelledFreetown = clockAppointment($freetown, '2026-10-10', '09:00:00', 'Africa/Freetown');

        expect(clock()->startAt($labelledBeirut)->utc()->toDateTimeString())->toBe('2026-10-10 09:00:00')
            ->and(clock()->startAt($labelledFreetown)->utc()->toDateTimeString())->toBe('2026-10-10 09:00:00')
            ->and(clock()->endAt($labelledBeirut)->utc()->toDateTimeString())->toBe('2026-10-10 09:45:00')
            ->and(clock()->startAt($labelledBeirut)->format('H:i T'))->toBe('09:00 GMT')
            ->and(clock()->displayStartAt($labelledBeirut)->format('H:i T'))->toBe('09:00 EEST');
    });

    it('uses a practice zone the caller already resolved', function (): void {
        $appointment = clockAppointment(clockTherapist('Asia/Beirut'), '2026-10-10', '09:00:00', 'Asia/Beirut');

        expect(clock()->startAt($appointment, 'Africa/Freetown')->utc()->toDateTimeString())->toBe('2026-10-10 09:00:00')
            ->and(clock()->endAt($appointment, 'Africa/Freetown')->utc()->toDateTimeString())->toBe('2026-10-10 09:45:00');
    });

    it('moves Beirut from +3 to +2 at the 25 Oct 2026 change, so the Freetown delta is 3h then 2h', function (): void {
        $beirut = clockTherapist('Asia/Beirut');
        $freetown = clockTherapist('Africa/Freetown');
        $before = clockAppointment($beirut, '2026-10-24', '09:00:00', 'Asia/Beirut');
        $after = clockAppointment($beirut, '2026-10-26', '09:00:00', 'Asia/Beirut');
        $beforeFreetown = clockAppointment($freetown, '2026-10-24', '09:00:00', 'Asia/Beirut');
        $afterFreetown = clockAppointment($freetown, '2026-10-26', '09:00:00', 'Asia/Beirut');

        expect(clock()->startAt($before)->format('c T'))->toBe('2026-10-24T09:00:00+03:00 EEST')
            ->and(clock()->startAt($after)->format('c T'))->toBe('2026-10-26T09:00:00+02:00 EET')
            ->and((int) clock()->startAt($before)->diffInHours(clock()->startAt($beforeFreetown)))->toBe(3)
            ->and((int) clock()->startAt($after)->diffInHours(clock()->startAt($afterFreetown)))->toBe(2);
    });

    it('moves a spring-gap wall clock forward by the gap and flags it as non-existent', function (): void {
        $appointment = clockAppointment(clockTherapist(), '2027-03-28', '00:30:00', 'Asia/Beirut');

        expect(clock()->isNonexistentLocal('2027-03-28', '00:30:00', 'Asia/Beirut'))->toBeTrue()
            ->and(clock()->isAmbiguousLocal('2027-03-28', '00:30:00', 'Asia/Beirut'))->toBeFalse()
            ->and(clock()->startAt($appointment)->format('c'))->toBe('2027-03-28T01:30:00+03:00')
            ->and(clock()->endAt($appointment)->format('c'))->toBe('2027-03-28T02:15:00+03:00');
    });

    it('resolves a repeated autumn hour to its first occurrence and flags it as ambiguous', function (): void {
        $appointment = clockAppointment(clockTherapist(), '2026-10-24', '23:30:00', 'Asia/Beirut', duration: 60);

        expect(clock()->isAmbiguousLocal('2026-10-24', '23:30:00', 'Asia/Beirut'))->toBeTrue()
            ->and(clock()->isNonexistentLocal('2026-10-24', '23:30:00', 'Asia/Beirut'))->toBeFalse()
            ->and(clock()->startAt($appointment)->format('c'))->toBe('2026-10-24T23:30:00+03:00')
            // 60 elapsed minutes later the same wall clock repeats on +02:00.
            ->and(clock()->endAt($appointment)->format('c'))->toBe('2026-10-24T23:30:00+02:00');
    });

    it('never flags ordinary times or zones without DST', function (): void {
        expect(clock()->isNonexistentLocal('2027-03-28', '00:30:00', 'Africa/Freetown'))->toBeFalse()
            ->and(clock()->isAmbiguousLocal('2026-10-24', '23:30:00', 'Africa/Freetown'))->toBeFalse()
            ->and(clock()->isNonexistentLocal('2026-10-10', '09:00:00', 'Asia/Beirut'))->toBeFalse()
            ->and(clock()->isAmbiguousLocal('2026-10-10', '09:00:00', 'Asia/Beirut'))->toBeFalse();
    });
});

describe('practice now and today', function (): void {
    it('takes now and today in the practice zone', function (): void {
        Carbon::setTestNow(Carbon::create(2026, 7, 22, 22, 30, 0, 'UTC'));
        $beirut = (int) clockTherapist('Asia/Beirut')->id;
        $toronto = (int) clockTherapist('America/Toronto')->id;

        expect(clock()->nowFor($beirut)->format('Y-m-d H:i'))->toBe('2026-07-23 01:30')
            ->and(clock()->todayFor($beirut)->toDateString())->toBe('2026-07-23')
            ->and(clock()->nowFor($toronto)->format('Y-m-d H:i'))->toBe('2026-07-22 18:30')
            ->and(clock()->todayFor($toronto)->toDateString())->toBe('2026-07-22');
    });

    it('keeps storage timestamps in the app zone', function (): void {
        Carbon::setTestNow(Carbon::create(2026, 7, 22, 22, 30, 0, 'UTC'));

        expect(clock()->storageNow()->format('Y-m-d H:i e'))->toBe('2026-07-23 01:30 Asia/Beirut');
    });
});

it('labels the stored zone with the abbreviation in force at the appointment wall clock', function (): void {
    $therapist = clockTherapist();

    expect(clock()->labelFor(clockAppointment($therapist, '2026-07-10', '09:00:00', 'Asia/Beirut')))->toBe('Beirut Time (EEST)')
        ->and(clock()->labelFor(clockAppointment($therapist, '2026-12-10', '09:00:00', 'Asia/Beirut')))->toBe('Beirut Time (EET)')
        ->and(clock()->labelFor(clockAppointment($therapist, '2026-07-10', '09:00:00', 'Africa/Freetown')))->toBe('Freetown (GMT)');
});
