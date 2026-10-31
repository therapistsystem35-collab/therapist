<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as R;
use App\Domains\Booking\DTO\CreateBookingRequestResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
| What the patient asked for is honoured (spec 6.2.3): the pending sheet and the accept re-check a
| request with the length stored on it and its exact start, and apply the therapist's time rules as they
| are now. Reference: Monday 2 Nov 2026 10:00 Beirut, open 08:00 to 20:00 every day, 15 minute steps,
| new patients 60 minutes. The request asks for Wednesday 4 Nov.
*/

function recheckAccept(BookingRequest $request): R
{
    return app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id));
}

function recheckConflict(BookingRequest $request): ?string
{
    return app(BookingRequestSheetService::class)->conflictFor($request->refresh());
}

function recheckSettings(User $therapist, array $changes): void
{
    BookingSettings::query()->where('therapist_id', $therapist->id)->update($changes);
}

// ─── A3: settings change between submit and accept ─────────────────────────

it('keeps the asked for length when the session is shortened, so the accept never books past a later appointment', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    // After the submit: a manual appointment at 10:30, inside the 60 minutes asked for.
    availabilityAppointment($therapist, $location, '2026-11-04', '10:30', 30);
    // At 30 minutes the time would look free; the request is still for 60.
    recheckSettings($therapist, ['new_duration_min' => 30]);

    expect(recheckConflict($request))->toBe(BookingRequestSheetService::CONFLICT_SLOT);

    $result = recheckAccept($request);

    expect($result->status)->toBe(R::SLOT_FULL)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->count())->toBe(1);
});

it('keeps the asked for length when the session is made longer, so a request that still fits is accepted for its own length', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    // After the submit: an appointment right after the hour asked for.
    availabilityAppointment($therapist, $location, '2026-11-04', '11:00');
    recheckSettings($therapist, ['new_duration_min' => 90]);

    expect(recheckConflict($request))->toBeNull();

    $result = recheckAccept($request);

    expect($result->status)->toBe(R::ACCEPTED)
        ->and($result->appointment?->duration)->toBe(60)
        ->and(substr((string) $result->appointment?->time, 0, 5))->toBe('10:00');
});

it('tests the exact start asked for when the start time spacing changed', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    // 10:15 is on the 15 minute grid of the submit, not on the 30 minute grid of now.
    $request = acceptPending($therapist, $location, overrides: ['startTime' => '10:15']);
    recheckSettings($therapist, ['slot_step_min' => 30]);

    expect(recheckConflict($request))->toBeNull();

    $result = recheckAccept($request);

    expect($result->status)->toBe(R::ACCEPTED)
        ->and(substr((string) $result->appointment?->time, 0, 5))->toBe('10:15');
});

it('still refuses an off grid start that the therapist\'s time no longer allows', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location, overrides: ['startTime' => '10:15']);
    recheckSettings($therapist, ['slot_step_min' => 30]);
    availabilityAppointment($therapist, $location, '2026-11-04', '11:00');

    expect(recheckConflict($request))->toBe(BookingRequestSheetService::CONFLICT_SLOT)
        ->and(recheckAccept($request)->status)->toBe(R::SLOT_FULL);
});

it('accepts a request for a day past a horizon that was shrunk after the submit', function (): void {
    [$therapist, [$location]] = acceptSetUp(['horizon_days' => 30]);
    $request = acceptPending($therapist, $location, overrides: ['date' => '2026-11-20']);
    recheckSettings($therapist, ['horizon_days' => 7]);

    // Patients can no longer ask for that day, but the request made before stays acceptable.
    expect(app(App\Domains\Booking\Interface\Services\IAvailabilityService::class)
        ->slotsForDate(availabilityQuery($therapist, $location, '2026-11-20')))->toBe([])
        ->and(recheckConflict($request))->toBeNull()
        ->and(recheckAccept($request)->status)->toBe(R::ACCEPTED);
});

it('applies a buffer added after the submit, as it applies to the therapist\'s time now', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    availabilityAppointment($therapist, $location, '2026-11-04', '11:00');

    expect(recheckConflict($request))->toBeNull();

    // 10:00 to 11:00 plus 15 minutes now runs into the 11:00 appointment.
    recheckSettings($therapist, ['buffer_min' => 15]);

    expect(recheckConflict($request))->toBe(BookingRequestSheetService::CONFLICT_SLOT)
        ->and(recheckAccept($request)->status)->toBe(R::SLOT_FULL)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

// ─── A13: daily cap at accept (edge 31) ────────────────────────────────────

it('does not count pending requests toward the daily cap, refuses the accept that would pass it and shows that row as a conflict', function (): void {
    [$therapist, [$location]] = acceptSetUp(['daily_cap' => 1], capacities: [3]);
    $first = acceptPending($therapist, $location, '71 100 001', 'First Person');
    $second = acceptPending($therapist, $location, '71 100 002', 'Second Person', ['startTime' => '14:00']);

    // Two waiting requests do not fill a cap of one.
    expect(recheckConflict($first))->toBeNull()
        ->and(recheckConflict($second))->toBeNull()
        ->and(recheckAccept($first)->status)->toBe(R::ACCEPTED);

    // The accepted online appointment fills the day.
    expect(recheckConflict($second))->toBe(BookingRequestSheetService::CONFLICT_SLOT);

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('This time no longer fits your schedule')
        ->assertSeeHtml('brs__row--conflict');

    $result = recheckAccept($second);

    expect($result->status)->toBe(R::SLOT_FULL)
        ->and($second->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->count())->toBe(1);
});

it('applies the daily cap with the request\'s own length on another day as well', function (): void {
    [$therapist, [$location]] = acceptSetUp(['daily_cap' => 1], capacities: [3]);
    $wednesday = acceptPending($therapist, $location, '71 100 001', 'First Person');
    $thursday = acceptPending($therapist, $location, '71 100 002', 'Second Person', ['date' => '2026-11-05']);

    expect(recheckAccept($wednesday)->status)->toBe(R::ACCEPTED)
        ->and(recheckConflict($thursday))->toBeNull()
        ->and(recheckAccept($thursday)->status)->toBe(R::ACCEPTED);
});

// ─── A10: appointment type ─────────────────────────────────────────────────

it('books a new patient\'s first visit as an initial session', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    $result = recheckAccept($request);

    expect($result->status)->toBe(R::ACCEPTED)
        ->and($result->appointment?->refresh()->type)->toBe(AppointmentType::Initial);
});

it('books a returning patient\'s direct confirm as a follow-up', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location, [
        'patientType' => BookingPatientType::Returning,
        'fileNumber' => $patient->file_no,
        'fullName' => null,
    ]);

    expect($result->status)->toBe(CreateBookingRequestResult::CONFIRMED)
        ->and(AppointmentSchedule::query()->findOrFail($result->appointmentId)->type)->toBe(AppointmentType::FollowUp);
});

it('books a portal booking as a follow-up', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);

    $result = app(App\Domains\Booking\Actions\CreateBookingRequestAction::class)->executeForPortal(
        createRequestData($therapist, $location, ['patientType' => BookingPatientType::Returning, 'patientId' => $patient->id, 'fullName' => null]),
        $viewer,
    );

    expect($result->status)->toBe(CreateBookingRequestResult::CONFIRMED)
        ->and(AppointmentSchedule::query()->findOrFail($result->appointmentId)->type)->toBe(AppointmentType::FollowUp);
});
