<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingTherapistNotifier;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| The flood pause (spec 15.2, edge 33) at `booking.link_pause_at` live pending requests: it stops new
| patient requests only, shows up front on the landing page, and is a fact about the link, never about
| a phone. Now is Monday 2 Nov 2026 10:00 Beirut.
*/

function pauseFill(User $therapist, TherapistLocation $location, int $count): void
{
    BookingRequest::factory()->count($count)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => BookingRequestStatus::Pending->value, 'expires_at' => now()->addHours(5), 'date' => '2026-11-20',
    ]);
}

beforeEach(function (): void {
    config()->set('booking.link_pause_at', 3);
});

// ─── Submit ────────────────────────────────────────────────────────────────

it('pauses new patient requests at the configured number of live pending requests', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [10]);
    pauseFill($therapist, $location, 2);

    createRequestPhone($therapist, '71 100 001');
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);

    createRequestPhone($therapist, '71 100 002');
    expect(createRequestSubmit($therapist, $location, ['startTime' => '12:00'])->status)->toBe(R::LINK_PAUSED)
        ->and(BookingRequest::query()->count())->toBe(3);
});

it('still confirms a verified returning patient directly while the link is paused', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [10]);
    pauseFill($therapist, $location, 3);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null]);

    expect($result->status)->toBe(R::CONFIRMED)
        ->and(AppointmentSchedule::query()->count())->toBe(1)
        ->and(Notification::query()->where('type', 'booking_link_paused')->count())->toBe(0);
});

it('still confirms a portal booking while the link is paused', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [10]);
    pauseFill($therapist, $location, 3);
    $patient = createRequestPatient($therapist, '71 123 456');

    $result = app(CreateBookingRequestAction::class)->executeForPortal(
        createRequestData($therapist, $location, ['patientType' => BookingPatientType::Returning, 'patientId' => $patient->id, 'fullName' => null]),
        User::query()->findOrFail($patient->user_id),
    );

    expect($result->status)->toBe(R::CONFIRMED);
});

it('gives a phone with a request waiting the same pause answer as any other phone', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [10]);
    pauseFill($therapist, $location, 1);
    $waiting = acceptPendingForPause($therapist, $location, '71 100 001');
    pauseFill($therapist, $location, 1);

    expect(BookingRequest::query()->pending()->count())->toBe(3);

    createRequestPhone($therapist, '71 100 001');
    $repeat = createRequestSubmit($therapist, $location, ['startTime' => '14:00']);
    createRequestPhone($therapist, '71 100 999');
    $stranger = createRequestSubmit($therapist, $location, ['startTime' => '15:00']);

    expect($repeat->status)->toBe(R::LINK_PAUSED)
        ->and($stranger->status)->toBe(R::LINK_PAUSED)
        ->and($waiting->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

function acceptPendingForPause(User $therapist, TherapistLocation $location, string $phone): BookingRequest
{
    createRequestPhone($therapist, $phone);
    $result = createRequestSubmit($therapist, $location);
    expect($result->status)->toBe(R::PENDING);

    return BookingRequest::query()->findOrFail($result->request->id);
}

// ─── The therapist's notice ────────────────────────────────────────────────

it('tells the therapist the configured number, once per notice window', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [10]);
    config()->set('services.message_channel', 'log');
    pauseFill($therapist, $location, 3);

    createRequestPhone($therapist, '71 100 001');
    createRequestSubmit($therapist, $location);
    createRequestPhone($therapist, '71 100 002');
    createRequestSubmit($therapist, $location, ['startTime' => '12:00']);

    $notes = Notification::query()->where('type', 'booking_link_paused')->get();

    expect($notes)->toHaveCount(1)
        ->and($notes[0]->title)->toBe('Your booking link is paused')
        ->and($notes[0]->message)->toStartWith('3 or more booking requests are waiting, so new patient requests are paused.')
        ->and($notes[0]->message)->not->toContain('Thirty');
});

it('tells the therapist again once the notice window has passed', function (): void {
    [$therapist] = createRequestSetUp();
    config()->set('booking.link_pause_notice_hours', 2);
    $notifier = app(BookingTherapistNotifier::class);

    $notifier->linkPaused($therapist->id);
    $this->travel(90)->minutes();
    $notifier->linkPaused($therapist->id);

    expect(Notification::query()->where('type', 'booking_link_paused')->count())->toBe(1);

    $this->travel(31)->minutes();
    $notifier->linkPaused($therapist->id);

    expect(Notification::query()->where('type', 'booking_link_paused')->count())->toBe(2);
});

it('words the notice with the number from the environment setting', function (): void {
    [$therapist] = createRequestSetUp();
    config()->set('booking.link_pause_at', 45);

    app(BookingTherapistNotifier::class)->linkPaused($therapist->id);

    expect(Notification::query()->where('type', 'booking_link_paused')->sole()->message)->toContain('45 or more booking requests');
});

// ─── Landing page ──────────────────────────────────────────────────────────

it('shows the pause on the new patient choice up front and keeps the returning path open', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(capacities: [10]);
    pauseFill($therapist, $location, 3);

    $html = $this->get("/book/{$slug}")->assertOk()->getContent();

    expect($html)->toContain('data-new-paused')
        ->and($html)->toContain('Not accepting new requests right now')
        ->and($html)->toContain('The clinic has many requests waiting.')
        ->and($html)->toMatch('/<button[^>]*value="new"[^>]*disabled/')
        ->and($html)->not->toMatch('/<button[^>]*value="returning"[^>]*disabled/')
        ->and($html)->toContain('data-next-for="returning"');

    // A new patient cannot start; a returning patient goes on to the calendar.
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect(route('booking.public.landing', ['slug' => $slug]));
    expect(App\Domains\Booking\Support\BookingFlowState::for($therapist->id)->patientType())->toBeNull();

    $this->post("/book/{$slug}/type", ['patient_type' => 'returning'])->assertRedirect(route('booking.public.time', ['slug' => $slug]));
});

it('shows the normal landing page below the pause', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(capacities: [10]);
    pauseFill($therapist, $location, 2);

    $html = $this->get("/book/{$slug}")->assertOk()->getContent();

    expect($html)->not->toContain('data-new-paused')
        ->and($html)->not->toContain('Not accepting new requests right now')
        ->and($html)->toContain('data-next-for="new"');
});

it('answers Continue as a new patient with the pause while the link is paused', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(capacities: [10]);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'returning']);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    publicFlowReturningDetails($slug, '9999', '71 123 456');
    pauseFill($therapist, $location, 3);

    $this->post("/book/{$slug}/details/new")
        ->assertOk()
        ->assertSee('Not accepting new requests right now');

    expect(App\Domains\Booking\Support\BookingFlowState::for($therapist->id)->patientType())->toBe(BookingPatientType::Returning);
});
