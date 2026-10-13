<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentStatusChanged;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\Actions\ResetStrikesAction;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Services\BookingPhoneService;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/OtpTestHelpers.php';

/**
 * A directly confirmed online appointment on Wed 4 Nov 10:00, 45 minutes, for one phone.
 *
 * @return array{0: AppointmentSchedule, 1: BookingRequest, 2: string}
 */
function strikeAppointment(App\Domains\Users\Models\User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $phone = '71 123 456', string $date = '2026-11-04', string $time = '10:00'): array
{
    $patient = App\Domains\Patients\Models\Patient::query()->where('therapist_id', $therapist->id)->whereHas('user', fn ($q) => $q->where('phone_normalized', ltrim(preg_replace('/\D/', '', $phone), '0')))->first()
        ?? createRequestPatient($therapist, $phone);
    createRequestPhone($therapist, $phone);
    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null, 'date' => $date, 'startTime' => $time]);
    expect($result->status)->toBe(R::CONFIRMED);

    return [AppointmentSchedule::query()->findOrFail($result->appointmentId), $result->request, app(BookingPhoneService::class)->parse($phone)->hash];
}

function markMissed(AppointmentSchedule $appointment, App\Domains\Users\Models\User $therapist): void
{
    app(AppointmentService::class)->markNoShow($appointment->id, $therapist->id);
}

// ─── Strike recording (spec 14.2, 14.3) ────────────────────────────────────

it('records a strike when an online appointment is marked missed within 7 days after it ended', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    [$appointment, $request, $hash] = strikeAppointment($therapist, $location);

    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(12, 0));
    markMissed($appointment, $therapist);

    $strike = BookingStrike::query()->sole();
    expect($strike->therapist_id)->toBe($therapist->id)
        ->and($strike->phone_hash)->toBe($hash)
        ->and($strike->appointment_schedule_id)->toBe($appointment->id);

    $log = AuditLog::query()->where('action', 'booking_strike.added')->sole();
    expect($log->actor_type)->toBe(AuditActorType::System)->and($log->user_id)->toBeNull()
        ->and(json_encode($log->new_values))->not->toContain($hash)->not->toContain('+961');
});

it('removes the strike when the appointment is moved off missed', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    [$appointment] = strikeAppointment($therapist, $location);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(12, 0));
    markMissed($appointment, $therapist);
    expect(BookingStrike::query()->count())->toBe(1);

    app(AppointmentService::class)->complete($appointment->id, $therapist->id);

    expect(BookingStrike::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking_strike.removed')->count())->toBe(1);
});

it('does not double a strike when the same status is written twice', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    [$appointment] = strikeAppointment($therapist, $location);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(12, 0));
    markMissed($appointment, $therapist);

    app(App\Domains\Booking\Actions\SyncStrikeForAppointmentAction::class)->execute($appointment->id);
    app(App\Domains\Booking\Actions\SyncStrikeForAppointmentAction::class)->execute($appointment->id);

    expect(BookingStrike::query()->count())->toBe(1)->and(AuditLog::query()->where('action', 'booking_strike.added')->count())->toBe(1);
});

it('records no strike when the appointment is marked missed more than 7 days after it ended (edge 40)', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    [$appointment] = strikeAppointment($therapist, $location);

    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 14)->setTime(12, 0));
    markMissed($appointment, $therapist);

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Missed)
        ->and(BookingStrike::query()->count())->toBe(0);
});

it('counts the window to the minute: end plus 7 days is in, a minute later is out', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 5], [2]);
    [$a] = strikeAppointment($therapist, $location, '71 111 111');
    [$b] = strikeAppointment($therapist, $location, '71 222 222');

    // Both end at 10:45 on 4 Nov. Day 7 at 10:45 is the last moment in.
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 11)->setTime(10, 45));
    markMissed($a, $therapist);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 11)->setTime(10, 46));
    markMissed($b, $therapist);

    expect(BookingStrike::query()->pluck('appointment_schedule_id')->all())->toBe([$a->id]);
});

it('never records a strike for a manual appointment or a missed one of another source', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    $manual = availabilityAppointment($therapist, $location, '2026-11-04', '10:00', 45);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(12, 0));

    markMissed($manual, $therapist);

    expect($manual->refresh()->status)->toBe(AppointmentStatus::Missed)->and(BookingStrike::query()->count())->toBe(0);
});

it('does not record strikes for other statuses', function (string $to): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    [$appointment] = strikeAppointment($therapist, $location);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(12, 0));

    match ($to) {
        'completed' => app(AppointmentService::class)->complete($appointment->id, $therapist->id),
        'cancelled' => app(AppointmentService::class)->cancel($appointment->id, $therapist->id),
    };

    expect(BookingStrike::query()->count())->toBe(0);
})->with(['completed', 'cancelled']);

it('removes the strike with the appointment when it is hard deleted', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    [$appointment] = strikeAppointment($therapist, $location);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(12, 0));
    markMissed($appointment, $therapist);

    $appointment->delete();

    expect(BookingStrike::query()->count())->toBe(0);
});

it('does nothing while the feature flag is off', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    [$appointment] = strikeAppointment($therapist, $location);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(12, 0));
    config()->set('booking.enabled', false);

    markMissed($appointment, $therapist);

    expect(BookingStrike::query()->count())->toBe(0);
});

it('dispatches the status changed event after commit for every status write', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $appointment = availabilityAppointment($therapist, $location, '2026-11-04', '10:00', 45);
    Event::fake([AppointmentStatusChanged::class]);

    app(AppointmentService::class)->cancel($appointment->id, $therapist->id);

    Event::assertDispatched(AppointmentStatusChanged::class, fn ($e) => $e->appointmentId === $appointment->id
        && $e->therapistId === $therapist->id && $e->from === AppointmentStatus::Scheduled && $e->to === AppointmentStatus::Cancelled);
});

// ─── The strike limit blocks online booking (spec 14.3, edge 22) ───────────

it('blocks the phone for this therapist at the strike limit end to end, pending and direct, and only for them', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 2], [3]);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(10, 0));

    foreach (['2026-11-03', '2026-11-04'] as $date) {
        [$appointment] = strikeAppointment($therapist, $location, '71 123 456', $date);
        $this->travelTo(Carbon\CarbonImmutable::parse($date.' 12:00', 'Asia/Beirut'));
        markMissed($appointment, $therapist);
        $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(10, 0));
    }

    expect(BookingStrike::query()->count())->toBe(2);

    $patient = App\Domains\Patients\Models\Patient::query()->where('therapist_id', $therapist->id)->first();
    createRequestPhone($therapist, '71 123 456');
    $direct = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null, 'date' => '2026-11-06']);
    $pending = createRequestSubmit($therapist, $location, ['date' => '2026-11-06', 'startTime' => '12:00']);

    expect($direct->status)->toBe(R::BLOCKED)->and($pending->status)->toBe(R::BLOCKED);

    // Another therapist is unaffected.
    [$other, , [$otherLocation]] = availabilityScenario();
    availabilityHours($other, $otherLocation, [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
    createRequestPhone($other, '71 123 456');
    expect(createRequestSubmit($other, $otherLocation, ['date' => '2026-11-06'])->status)->toBe(R::PENDING);
});

it('stops the OTP send for a phone at the strike limit', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 1]);
    otpSetUp();
    $phone = app(BookingPhoneService::class)->parse('71 123 456');
    $appointment = availabilityAppointment($therapist, $location, '2026-10-01', '10:00');
    BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $phone->hash, 'appointment_schedule_id' => $appointment->id, 'created_at' => now()]);

    expect(otpSend($therapist->id, '71 123 456', '203.0.113.5', 'tok')->status)->toBe(SendBookingOtpResult::BLOCKED);
});

it('never affects manual booking by the therapist (spec 14.6)', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 1]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $hash = app(BookingPhoneService::class)->parse('71 123 456')->hash;
    $appointment = availabilityAppointment($therapist, $location, '2026-10-01', '10:00');
    BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $hash, 'appointment_schedule_id' => $appointment->id, 'created_at' => now()]);

    $created = app(AppointmentService::class)->create(new App\Domains\Appointments\DTO\CreateAppointmentData(
        therapistId: $therapist->id, patientId: $patient->id, guestPatientName: null, date: '2026-11-10', time: '10:00', duration: 45,
        type: App\Domains\Appointments\Enums\AppointmentType::FollowUp, injuryId: null, notes: null,
        locationType: App\Domains\Appointments\Enums\AppointmentLocationType::Clinic, therapistLocationId: $location->id,
    ));

    expect($created->status)->toBe(AppointmentStatus::Scheduled);
});

// ─── Reset ─────────────────────────────────────────────────────────────────

it('resets the strikes of one phone, so it can book again, and audits it', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 1]);
    $hash = app(BookingPhoneService::class)->parse('71 123 456')->hash;
    $otherHash = app(BookingPhoneService::class)->parse('71 999 999')->hash;
    $a = availabilityAppointment($therapist, $location, '2026-10-01', '10:00');
    $b = availabilityAppointment($therapist, $location, '2026-10-02', '10:00');
    BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $hash, 'appointment_schedule_id' => $a->id, 'created_at' => now()]);
    BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $otherHash, 'appointment_schedule_id' => $b->id, 'created_at' => now()]);

    createRequestPhone($therapist, '71 123 456');
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::BLOCKED);

    $removed = app(ResetStrikesAction::class)->execute($hash);

    createRequestPhone($therapist, '71 123 456');
    expect($removed)->toBe(1)
        ->and(BookingStrike::query()->count())->toBe(1)
        ->and(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);

    $log = AuditLog::query()->where('action', 'booking_strike.reset')->sole();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)->and($log->user_id)->toBe($therapist->id)
        ->and(json_encode($log->new_values))->not->toContain($hash);

    app(ResetStrikesAction::class)->execute($hash);
    expect(AuditLog::query()->where('action', 'booking_strike.reset')->count())->toBe(1);
});

it('resets only the signed in therapist strikes', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    [$other, , [$otherLocation]] = availabilityScenario();
    $hash = app(BookingPhoneService::class)->parse('71 123 456')->hash;
    $appointment = availabilityAppointment($other, $otherLocation, '2026-10-01', '10:00');
    BookingStrike::query()->create(['therapist_id' => $other->id, 'phone_hash' => $hash, 'appointment_schedule_id' => $appointment->id, 'created_at' => now()]);

    expect(app(ResetStrikesAction::class)->execute($hash))->toBe(0)->and(BookingStrike::query()->count())->toBe(1);
});

it('needs a signed in physiotherapist to reset strikes', function (): void {
    acceptSetUp();
    auth()->logout();

    expect(fn () => app(ResetStrikesAction::class)->execute('x'))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});
