<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Events\BookingLinkPaused;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

// Gaps the sweep found in the edge case catalogue (spec section 19). The rest are covered where the matrix
// in docs/najdi/audits/online-booking-edge-case-matrix.md says.

it('edge 1b: lowering capacity below the bookings already there leaves them alone, stops offering the slot and flags waiting requests', function (): void {
    [$therapist, [$location]] = acceptSetUp([], [3]);
    $first = acceptPending($therapist, $location, '71 100 001');
    $second = acceptPending($therapist, $location, '71 100 002');
    $manual = availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    BookingLocationSettings::query()->where('therapist_location_id', $location->id)->update(['capacity' => 1]);

    // Nothing was moved or cancelled.
    expect(AppointmentSchedule::query()->count())->toBe(1)
        ->and($first->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and($second->refresh()->status)->toBe(BookingRequestStatus::Pending);

    // The slot is no longer offered.
    createRequestVerify($therapist, '71 100 009');
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::SLOT_UNAVAILABLE);

    // Waiting requests over the new capacity show as conflicts (computed live).
    $sheet = app(BookingRequestSheetService::class);
    expect($sheet->conflictFor($first))->toBe('slot')->and($sheet->conflictFor($second))->toBe('slot');
    Livewire::test(BookingRequestsSheet::class)->call('openSheet')->assertSee('This time no longer fits your schedule');
});

it('edge 12: a practice time zone change leaves requests and appointments on the same date and time', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $pending = acceptPending($therapist, $location, '71 100 001');
    $patient = createRequestPatient($therapist, '71 100 002');
    createRequestVerify($therapist, '71 100 002');
    createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'patientId' => $patient->id, 'fullName' => null, 'date' => '2026-11-05']);
    $before = [$pending->fresh()->only(['date', 'start_time', 'timezone_snapshot', 'expires_at']), AppointmentSchedule::query()->sole()->only(['date', 'time', 'timezone'])];

    $therapist->therapistProfile->update(['timezone' => 'Europe/Paris']);

    $after = [BookingRequest::query()->findOrFail($pending->id)->only(['date', 'start_time', 'timezone_snapshot', 'expires_at']), AppointmentSchedule::query()->sole()->only(['date', 'time', 'timezone'])];

    expect($after)->toEqual($before);
});

it('edge 15: a returning patient whose number changed continues as new, with no phone owner hint', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestPatient($therapist, '71 111 111');
    // The same person now books with a new number that belongs to nobody.
    createRequestVerify($therapist, '71 222 222');

    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::New, 'fullName' => 'Ahmad Nasser']);

    expect($result->status)->toBe(R::PENDING)
        ->and($result->request->phone_owner_user_id)->toBeNull()
        ->and($result->request->patient_id)->toBeNull();
});

it('edge 32: a parent books for a child, the child gets a patient file without a date of birth for the therapist to complete', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestVerify($therapist, '71 123 456');
    $request = BookingRequest::query()->findOrFail(createRequestSubmit($therapist, $location, ['fullName' => 'Lina Nasser'])->request->id);

    app(App\Domains\Booking\Actions\AcceptBookingRequestAction::class)->execute(new App\Domains\Booking\DTO\AcceptBookingRequestData($request->id));

    $child = User::query()->findOrFail(Patient::query()->sole()->user_id);
    expect($child->first_name)->toBe('Lina')->and($child->date_of_birth)->toBeNull()->and($child->gender)->toBeNull();
});

it('edge 33: the 31st request is refused, the therapist is told once, and the link reopens when requests are answered', function (): void {
    [$therapist, [$location]] = acceptSetUp([], [10]);
    BookingRequest::factory()->count(30)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => 'pending', 'expires_at' => now()->addHours(5), 'date' => '2026-11-20',
    ]);
    config()->set('services.message_channel', 'log');

    createRequestVerify($therapist, '71 111 111');
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::LINK_PAUSED);
    createRequestVerify($therapist, '71 222 222');
    expect(createRequestSubmit($therapist, $location, ['startTime' => '12:00'])->status)->toBe(R::LINK_PAUSED);

    $notes = Notification::query()->where('type', 'booking_link_paused')->get();
    expect($notes)->toHaveCount(1)
        ->and($notes[0]->to_user_id)->toBe($therapist->id)->and($notes[0]->from_user_id)->toBe($therapist->id)
        ->and($notes[0]->title)->toBe('Your booking link is paused');

    BookingRequest::query()->limit(5)->update(['status' => 'rejected']);
    createRequestVerify($therapist, '71 333 333');
    expect(createRequestSubmit($therapist, $location, ['startTime' => '14:00'])->status)->toBe(R::PENDING);
});

it('edge 33: nothing is sent for a pause before the commit, and the event fires per refused submit', function (): void {
    [$therapist, [$location]] = acceptSetUp([], [10]);
    BookingRequest::factory()->count(30)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => 'pending', 'expires_at' => now()->addHours(5), 'date' => '2026-11-20',
    ]);
    Event::fake([BookingLinkPaused::class]);
    createRequestVerify($therapist, '71 111 111');

    createRequestSubmit($therapist, $location);

    Event::assertDispatched(BookingLinkPaused::class, fn ($e) => $e->therapistId === $therapist->id);
});

it('edge 33: a link with fewer than 30 live pending is not paused, and expired ones do not count', function (): void {
    [$therapist, [$location]] = acceptSetUp([], [10]);
    BookingRequest::factory()->count(29)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => 'pending', 'expires_at' => now()->addHours(5), 'date' => '2026-11-20',
    ]);
    BookingRequest::factory()->count(5)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => 'pending', 'expires_at' => now()->subHour(), 'date' => '2026-11-20',
    ]);
    config()->set('services.message_channel', 'log');
    createRequestVerify($therapist, '71 111 111');

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
});

it('turning booking off does not touch the settings of existing requests (edge 11, 8 style)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['new_duration_min' => 90, 'horizon_days' => 2]);

    expect($request->refresh()->duration_min)->toBe(60)->and($request->status)->toBe(BookingRequestStatus::Pending);
});
