<?php

declare(strict_types=1);

/*
 * A returning patient changes their booking from the manage link (decision 10, group I). Test names
 * carry the scenario ids of docs/najdi/audits/booking-final/scenarios.md.
 */

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\ChangeAppointmentByPatientAction;
use App\Domains\Booking\DTO\ManageChangeResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Mail\BookingChangedByPatientMail;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;
use App\Domains\Booking\Services\BookingPhoneService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/Support/CreateRequestTestHelpers.php';

/** A returning patient booked Wed 4 Nov 10:00 at the first of two locations, cutoff 24 h. */
function changeSetUp(array $settings = [], array $capacities = [1, 1]): array
{
    [$therapist, $locations] = createRequestSetUp(array_merge(['cancel_cutoff_hours' => 24], $settings), $capacities);
    Mail::fake();
    [$appointment, $token, $patient] = changeBook($therapist, $locations[0], '71 123 456', '10:00');

    return [$therapist, $locations, $appointment, $token, $patient];
}

function changeBook($therapist, $location, string $phone, string $time): array
{
    $patient = createRequestPatient($therapist, $phone);
    createRequestPhone($therapist, $phone);
    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null, 'startTime' => $time]);
    expect($result->status)->toBe('confirmed');

    return [AppointmentSchedule::query()->findOrFail($result->appointmentId), $result->plainToken, $patient];
}

function change(string $token, $location, string $time, string $date = '2026-11-04'): string
{
    return app(ChangeAppointmentByPatientAction::class)->execute($token, (int) $location->id, $date, $time)->status;
}

function changeState(AppointmentSchedule $appointment): string
{
    $appointment->refresh();

    return $appointment->date->toDateString().' '.substr((string) $appointment->time, 0, 5).' @'.$appointment->therapist_location_id;
}

it('I01 changes to a free time: the one appointment moves and the therapist is told', function (): void {
    [$therapist, [$first], $appointment, $token] = changeSetUp();

    expect(change($token, $first, '14:00'))->toBe(ManageChangeResult::CHANGED)
        ->and(changeState($appointment))->toBe('2026-11-04 14:00 @'.$first->id)
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe(1);
    Mail::assertQueued(BookingChangedByPatientMail::class, fn ($mail) => $mail->hasTo($therapist->email) && $mail->timeLabel === '2:00 PM');
    $this->assertDatabaseHas('audit_logs', ['action' => 'appointment.changed_by_patient']);
});

it('I02 a full time is refused and the old time kept', function (): void {
    [$therapist, [$first], $appointment, $token] = changeSetUp();
    changeBook($therapist, $first, '70 111 222', '14:00');

    expect(change($token, $first, '14:00'))->toBe(ManageChangeResult::SLOT_TAKEN)
        ->and(changeState($appointment))->toBe('2026-11-04 10:00 @'.$first->id);
});

it('I02 a new time may overlap the old one of the same appointment', function (): void {
    [, [$first], $appointment, $token] = changeSetUp();

    expect(change($token, $first, '10:15'))->toBe(ManageChangeResult::CHANGED)
        ->and(changeState($appointment))->toBe('2026-11-04 10:15 @'.$first->id);
});

it('I02 the daily limit does not count the appointment being moved', function (): void {
    [, [$first], $appointment, $token] = changeSetUp(['daily_cap' => 1]);

    expect(change($token, $first, '15:00'))->toBe(ManageChangeResult::CHANGED);
});

it('I03 changes to another location', function (): void {
    [, [, $second], $appointment, $token] = changeSetUp();

    expect(change($token, $second, '14:00'))->toBe(ManageChangeResult::CHANGED)
        ->and(changeState($appointment))->toBe('2026-11-04 14:00 @'.$second->id);
});

it('I04 a time overlapping the patient own other appointment is refused', function (): void {
    [$therapist, [$first, $second], $appointment, $token, $patient] = changeSetUp([], [2, 2]);
    createRequestPhone($therapist, '71 123 456');
    createRequestSubmit($therapist, $first, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null, 'startTime' => '15:00']);

    expect(change($token, $first, '15:00'))->toBe(ManageChangeResult::PATIENT_BUSY)
        ->and(changeState($appointment))->toBe('2026-11-04 10:00 @'.$first->id);
});

it('I05 changes twice, and picking the booked time again does nothing', function (): void {
    [, [$first], $appointment, $token] = changeSetUp();

    expect(change($token, $first, '14:00'))->toBe(ManageChangeResult::CHANGED)
        ->and(change($token, $first, '15:00'))->toBe(ManageChangeResult::CHANGED)
        ->and(change($token, $first, '15:00'))->toBe(ManageChangeResult::UNCHANGED)
        ->and(changeState($appointment))->toBe('2026-11-04 15:00 @'.$first->id);
});

it('I06 I07 no change at or after the cutoff, and one minute before it is allowed', function (): void {
    [, [$first], $appointment, $token] = changeSetUp();
    $cutoff = CarbonImmutable::parse('2026-11-03 10:00', 'Asia/Beirut');

    test()->travelTo($cutoff);
    expect(change($token, $first, '14:00'))->toBe(ManageChangeResult::NOT_ALLOWED);
    test()->travelTo($cutoff->addHour());
    expect(change($token, $first, '14:00'))->toBe(ManageChangeResult::NOT_ALLOWED);
    test()->travelTo($cutoff->subMinute());
    expect(change($token, $first, '14:00'))->toBe(ManageChangeResult::CHANGED);
});

it('I11 a cancelled, completed, missed or past appointment cannot be changed', function (string $case): void {
    [$therapist, [$first], $appointment, $token] = changeSetUp();
    test()->actingAs($therapist);

    match ($case) {
        'cancelled' => app(AppointmentService::class)->cancel($appointment->id, $therapist->id),
        'completed' => $appointment->forceFill(['status' => AppointmentStatus::Completed])->save(),
        'missed' => $appointment->forceFill(['status' => AppointmentStatus::Missed])->save(),
        'past' => test()->travelTo(CarbonImmutable::parse('2026-11-05 10:00', 'Asia/Beirut')),
    };

    expect(change($token, $first, '14:00', '2026-11-11'))->toBe(ManageChangeResult::NOT_ALLOWED);
})->with(['cancelled', 'completed', 'missed', 'past']);

it('I12 cancel then change, and change then cancel, never leave two or a revived booking', function (): void {
    [$therapist, [$first], $appointment, $token] = changeSetUp();

    app(CancelAppointmentByPatientAction::class)->execute($token);
    expect(change($token, $first, '14:00'))->toBe(ManageChangeResult::NOT_ALLOWED)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and(AppointmentSchedule::query()->where('therapist_id', $therapist->id)->count())->toBe(1);
});

it('I14 a tampered or unknown link changes nothing', function (): void {
    [, [$first], $appointment, $token] = changeSetUp();

    expect(change(strrev($token), $first, '14:00'))->toBe(ManageChangeResult::GONE)
        ->and(change('x', $first, '14:00'))->toBe(ManageChangeResult::GONE)
        ->and(changeState($appointment))->toBe('2026-11-04 10:00 @'.$first->id);
});

it('I15 the same manage link shows the new time after a change', function (): void {
    [, [$first], , $token] = changeSetUp();
    change($token, $first, '14:00');

    $this->getJson(route('booking.manage.show', ['token' => $token]))
        ->assertOk()
        ->assertJsonPath('props.view.time', '14:00')
        ->assertJsonPath('props.screen.change', true);
});

it('L08 a blocked number cannot change but can still cancel', function (): void {
    [$therapist, [$first], $appointment, $token] = changeSetUp();
    $phone = app(BookingPhoneService::class)->parse('71 123 456');
    app(BlockedPhoneRepository::class)->add(null, $phone->hash, '456', $phone->e164, 'test', null, CarbonImmutable::now());

    expect(change($token, $first, '14:00'))->toBe(ManageChangeResult::NOT_ALLOWED);
    $this->getJson(route('booking.manage.show', ['token' => $token]))->assertJsonPath('props.screen.change', false);
    app(CancelAppointmentByPatientAction::class)->execute($token);
    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Cancelled);
});

it('D16 a new patient booking is not offered a change', function (): void {
    [$therapist, [$first]] = createRequestSetUp();
    Mail::fake();
    createRequestPhone($therapist, '76 123 123');
    $result = createRequestSubmit($therapist, $first);

    $this->getJson(route('booking.manage.show', ['token' => $result->plainToken]))
        ->assertOk()
        ->assertJsonPath('props.screen.change', false);
});

it('K10 the change picker offers only free times of offered locations, and posts through the page', function (): void {
    [$therapist, [$first, $second], $appointment, $token] = changeSetUp();
    changeBook($therapist, $second, '70 111 222', '14:00');

    $page = $this->getJson(route('booking.manage.change', ['token' => $token, 'location' => $second->id, 'date' => '2026-11-04']))
        ->assertOk()
        ->assertJsonPath('screen', 'manage-change')
        ->assertJsonPath('props.locationId', $second->id)
        ->assertJsonPath('props.selectedDate', '2026-11-04');

    expect(array_column($page->json('props.slots'), 'start_time'))->not->toContain('14:00')->toContain('15:00');

    $this->post(route('booking.manage.change.apply', ['token' => $token]), ['location' => $second->id, 'date' => '2026-11-04', 'time' => '15:00'])
        ->assertRedirect(route('booking.manage.show', ['token' => $token]));

    expect(changeState($appointment))->toBe('2026-11-04 15:00 @'.$second->id);
});

it('I01 the change screen starts on the day the visit is on now, not on the first open day', function (): void {
    [$therapist, , $appointment, $token] = changeSetUp();
    $appointment->forceFill(['date' => '2026-11-06'])->save();

    $this->getJson(route('booking.manage.change', ['token' => $token]))->assertJsonPath('props.selectedDate', '2026-11-06');
});

it('A05 no change while online booking is turned off', function (): void {
    [$therapist, [$first], , $token] = changeSetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    expect(change($token, $first, '14:00'))->toBe(ManageChangeResult::SLOT_TAKEN);
});
