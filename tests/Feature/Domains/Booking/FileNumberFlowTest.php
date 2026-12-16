<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as Accept;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Booking\Support\BookingRateLimits;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
|--------------------------------------------------------------------------
| T15: the returning patient flow and no booking messages (spec v1.6, 22 item 13; HUS-89, HUS-90)
|--------------------------------------------------------------------------
|
| A returning patient books with phone and booking code (never the file number) and is confirmed directly.
| Every miss gets one neutral answer, misses lock the option for the hour, and nothing is ever sent to the
| patient.
|
*/

beforeEach(function (): void {
    $this->channel = new OtpRecordingChannel;
    app()->instance(IMessageChannel::class, $this->channel);
    Mail::fake();
});

function fileFlowToDetails(string $slug): void
{
    publicFlowPickSlot($slug, 'returning');
}

function fileFlowSubmit(string $slug): Illuminate\Testing\TestResponse
{
    return test()->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
}

/**
 * The details screen as the patient gets it, without the phone the patient typed (shown back on purpose).
 */
function fileFlowPage(string $slug): string
{
    $page = test()->get("/book/{$slug}/details");
    $screen = bookingScreen($page);
    unset($screen['props']['phoneNational'], $screen['props']['old']);

    return (string) json_encode($screen, JSON_UNESCAPED_UNICODE);
}

// ─── The correct pair confirms, with no message to the patient ─────────────

it('confirms a returning patient by phone and booking code, emails the therapist, and sends the patient nothing', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(otp: true);
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    fileFlowToDetails($slug);

    // v1.8: a returning patient is confirmed directly only after a code; codes are on by default.
    publicFlowReturningVerified($slug, ' '.strtolower(substr((string) $patient->booking_code, 0, 4)).' '.substr((string) $patient->booking_code, 4).' ');
    $review = assertBookingScreen($this->get("/book/{$slug}/review"), 'review', 'Ah***d N.');
    assertBookingScreenLacks($review, 'Nasser');
    fileFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $request = BookingRequest::query()->sole();
    expect($request->status)->toBe(BookingRequestStatus::Accepted)
        ->and($request->confirmed_directly)->toBeTrue()
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($patient->id)
        ->and($this->channel->sent)->toBe([]);
    Mail::assertQueued(BookingConfirmedMail::class);

    $audit = AuditLog::query()->where('action', 'booking_request.confirmed_direct')->sole();
    expect($audit->new_values['verification'])->toBe('booking_code')
        ->and(json_encode($audit->new_values))->not->toContain($patient->file_no)
        ->and(json_encode($request->getAttributes()))->not->toContain($patient->file_no)
        ->and(json_encode($request->getAttributes()))->not->toContain((string) $patient->booking_code)
        ->and(json_encode(AuditLog::query()->pluck('new_values')))->not->toContain($patient->file_no)
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain((string) $patient->booking_code);
});

it('confirms a child booked with the parent phone and the child booking code (edge 50)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(otp: true);
    $parent = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $child = createRequestDependent($therapist, $parent, 'Lina', 'Nasser');
    fileFlowToDetails($slug);

    publicFlowReturningVerified($slug, (string) $child->booking_code);
    assertBookingScreen($this->get("/book/{$slug}/review"), 'review', 'Li***a N.');
    fileFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(AppointmentSchedule::query()->sole()->patient_id)->toBe($child->id);
});

// ─── Every miss is one neutral answer (edges 48, 49) ───────────────────────

it('answers identically for a wrong code, the file number, a wrong phone, another therapist file, a deleted file and an unknown phone', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $mine = createRequestPatient($therapist, '71 123 456');
    $stranger = createRequestPatient($therapist, '71 777 777', 'Nour', 'Aziz');
    [$other] = availabilityScenario();
    $foreign = createRequestPatient($other, '71 222 222');
    $deleted = createRequestPatient($therapist, '71 333 333');
    $deleted->delete();

    $attempts = [
        'wrong code' => ['71 123 456', 'AAAA9999'],
        'the file number in place of the code' => ['71 123 456', $mine->file_no],
        'wrong phone for the file' => ['71 123 456', (string) $stranger->booking_code],
        'another therapist file' => ['71 222 222', (string) $foreign->booking_code],
        'soft deleted file' => ['71 333 333', (string) $deleted->booking_code],
        'unknown phone' => ['71 999 999', (string) $mine->booking_code],
    ];

    $pages = [];
    foreach ($attempts as $case => [$phone, $file]) {
        fileFlowToDetails($slug);
        $response = publicFlowReturningDetails($slug, $file, $phone);
        $response->assertRedirect(route('booking.public.details', ['slug' => $slug]))->assertSessionHasNoErrors();

        // The page without the phone the patient typed, which is shown back on purpose.
        $pages[$case] = fileFlowPage($slug);
        expect($pages[$case])->toContain('"noMatch":true');
    }

    expect(array_unique($pages))->toHaveCount(1)
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and($pages['unknown phone'])->not->toContain('Nour')->not->toContain('blocked');
});

// ─── The hour lock (edge 51) ───────────────────────────────────────────────

it('locks the returning option after five misses for a phone, even for the right code, until the hour is over', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    for ($i = 1; $i <= 4; $i++) {
        publicFlowReturningDetails($slug, 'P-'.$i);
        expect(bookingProps($this->get("/book/{$slug}/details")))->toMatchArray(['returning' => true, 'noMatch' => true, 'locked' => false]);
    }

    // Locked: the miss and the lock copy, Continue as a new patient, and no booking code field.
    publicFlowReturningDetails($slug, 'P-5');
    expect(bookingProps($this->get("/book/{$slug}/details")))->toMatchArray(['returning' => true, 'locked' => true]);

    // The right code from the same phone is refused while locked, with the same answer.
    publicFlowReturningDetails($slug, (string) $patient->booking_code)->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    expect(BookingRequest::query()->count())->toBe(0);

    $this->travel(61)->minutes();
    publicFlowReturningDetails($slug, (string) $patient->booking_code)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
});

it('locks the option for an IP after ten misses across phones, and leaves another IP alone', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    // Pinned: the default is now 30 per IP per hour (carrier NAT); the lock itself is what is tested here.
    config()->set('booking.file_match_fails_per_ip_per_hour', 10);
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    for ($i = 0; $i < 10; $i++) {
        publicFlowReturningDetails($slug, 'P-1', '71 50'.str_pad((string) $i, 4, '0', STR_PAD_LEFT));
    }

    // Before any number is typed the page shows the lock.
    expect(bookingProps($this->get("/book/{$slug}/details"))['locked'])->toBeTrue();
    publicFlowReturningDetails($slug, (string) $patient->booking_code)->assertRedirect(route('booking.public.details', ['slug' => $slug]));

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77']);
    publicFlowReturningDetails($slug, (string) $patient->booking_code)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
});

it('keeps the limits per therapist for a phone and counts only misses', function (): void {
    $hits = fn (int $therapistId, string $phone): int => Illuminate\Support\Facades\RateLimiter::attempts(
        BookingRateLimits::fileMatchPhoneKey($therapistId, app(BookingPhoneService::class)->parse($phone)->hash),
    );
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    publicFlowReturningDetails($slug, (string) $patient->booking_code);
    publicFlowReturningDetails($slug, 'P-1');

    expect($hits($therapist->id, '71 123 456'))->toBe(1)
        ->and($hits($therapist->id + 1, '71 123 456'))->toBe(0)
        ->and(config('booking.file_match_fails_per_phone_per_hour'))->toBe(5)
        ->and(config('booking.file_match_fails_per_ip_per_hour'))->toBe(30);
});

// ─── New patients: pending, no hold, the therapist decides (edges 52, 53) ──

it('lets two new patients request the same time; both wait, and accepting one blocks the other at capacity 1', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $first = acceptPending($therapist, $location, '71 100 001', 'Rami Khoury');
    $second = acceptPending($therapist, $location, '71 100 002', 'Sara Aoun');

    expect($first->phone_verified)->toBeFalse()->and($second->phone_verified)->toBeFalse();
    Mail::assertQueued(BookingRequestMail::class, 2);

    $rows = collect(app(BookingRequestSheetService::class)->rows($therapist->id))->keyBy('id');
    expect($rows[$first->id]['sameTime'])->toBe(1)->and($rows[$second->id]['canAccept'])->toBeTrue();

    expect(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($first->id))->status)->toBe(Accept::ACCEPTED);

    $rows = collect(app(BookingRequestSheetService::class)->rows($therapist->id))->keyBy('id');
    expect($rows[$second->id]['conflict'])->toBe(BookingRequestSheetService::CONFLICT_SLOT)
        ->and($rows[$second->id]['canAccept'])->toBeFalse()
        ->and(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($second->id))->status)->toBe(Accept::SLOT_FULL)
        ->and($second->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(AppointmentSchedule::query()->count())->toBe(1)
        // Spec v1.7: only the accepted new patient gets booking_confirmed; the blocked one gets nothing.
        ->and($this->channel->sent)->toHaveCount(1)
        ->and($this->channel->sent[0]->template?->template)->toBe(App\Domains\Automation\Enums\WhatsAppTemplate::BookingConfirmed)
        ->and($this->channel->sent[0]->to)->toBe('+96171100001');
});

it('blocks the accept and shows a conflict when the time filled meanwhile (edge 53)', function (string $filler): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    match ($filler) {
        'a manual appointment' => availabilityAppointment($therapist, $location, '2026-11-04', '10:00'),
        'a direct confirm' => (function () use ($therapist, $location): void {
            $patient = createRequestPatient($therapist, '71 222 222');
            createRequestPhone($therapist, '71 222 222');
            expect(createRequestSubmit($therapist, $location, ['patientType' => App\Domains\Booking\Enums\BookingPatientType::Returning, 'bookingCode' => $patient->booking_code, 'fullName' => null])->status)->toBe('confirmed');
        })(),
    };

    expect(app(BookingRequestSheetService::class)->conflictFor($request->refresh()))->toBe(BookingRequestSheetService::CONFLICT_SLOT)
        ->and(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id))->status)->toBe(Accept::SLOT_FULL)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);
})->with(['a manual appointment', 'a direct confirm']);

// ─── Codes: off by default, the old path still works when on (spec 7.4) ────

it('has codes on by default in config, with the env key kept to switch them off', function (): void {
    // tests/Pest.php pins BOOKING_OTP_ENABLED=false for every test, so the shipped default is read with the env
    // key removed, from a fresh evaluation of the config file.
    $previous = [getenv('BOOKING_OTP_ENABLED'), $_ENV['BOOKING_OTP_ENABLED'] ?? null, $_SERVER['BOOKING_OTP_ENABLED'] ?? null];
    putenv('BOOKING_OTP_ENABLED');
    unset($_ENV['BOOKING_OTP_ENABLED'], $_SERVER['BOOKING_OTP_ENABLED']);

    try {
        $default = (require base_path('config/booking.php'))['otp_enabled'];
    } finally {
        $previous[0] === false ? putenv('BOOKING_OTP_ENABLED') : putenv('BOOKING_OTP_ENABLED='.$previous[0]);
        $previous[1] === null ? null : $_ENV['BOOKING_OTP_ENABLED'] = $previous[1];
        $previous[2] === null ? null : $_SERVER['BOOKING_OTP_ENABLED'] = $previous[2];
    }

    expect($default)->toBeTrue();

    // The env key still switches it off, for local and staging.
    putenv('BOOKING_OTP_ENABLED=false');
    $_ENV['BOOKING_OTP_ENABLED'] = 'false';

    try {
        expect((require base_path('config/booking.php'))['otp_enabled'])->toBeFalse();
    } finally {
        putenv('BOOKING_OTP_ENABLED=false');
    }
});

it('with codes off, has no code step and no code sent for a new patient', function (): void {
    [, , $slug] = publicFlowSetUp();
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowPickSlot($slug);

    expect(bookingProps($this->get("/book/{$slug}/details"))['otp'])->toBeFalse();
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->get("/book/{$slug}/code")->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    Queue::assertNothingPushed();
    expect(App\Domains\Booking\Models\BookingOtp::query()->count())->toBe(0);
});

it('with codes on, takes a new patient through the code and saves a verified pending request', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);

    // Without the code the review is out of reach.
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    $this->get("/book/{$slug}/review")->assertRedirect(route('booking.public.code', ['slug' => $slug]));

    $code = Queue::pushed(SendBookingOtpJob::class)->last()->code;
    $this->post("/book/{$slug}/code", ['code' => $code])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    fileFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->phone_verified)->toBeTrue();
});

it('confirms a returning patient directly and sends no code, even with codes on', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(otp: true);
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    Queue::fake([SendBookingOtpJob::class]);
    publicFlowReturningVerified($slug, (string) $patient->booking_code);
    Queue::assertNotPushed(SendBookingOtpJob::class);
    fileFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $request = BookingRequest::query()->sole();
    expect($request->status)->toBe(BookingRequestStatus::Accepted)
        ->and($request->confirmed_directly)->toBeTrue()
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($patient->id);
});

// ─── The therapist reaches the patient from the pending sheet (spec 10.7) ──

// ─── The file number is no longer accepted on the public page (HUS-90) ─────

it('refuses the file number field: only the booking code is read, and the code never reaches a URL', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    // The old field alone is an empty code: a typing error under the code field, nothing matched or counted.
    publicFlowDetails($slug, ['file_number' => $patient->file_no, 'phone' => '71 123 456'])
        ->assertRedirect(route('booking.public.details', ['slug' => $slug]))
        ->assertSessionHasErrors('booking_code');
    expect(Illuminate\Support\Facades\RateLimiter::attempts(
        BookingRateLimits::fileMatchPhoneKey($therapist->id, app(BookingPhoneService::class)->parse('71 123 456')->hash),
    ))->toBe(0);

    // The file number typed in the code field is a miss like any other.
    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    expect(bookingProps($this->get("/book/{$slug}/details"))['noMatch'])->toBeTrue();

    $match = publicFlowReturningDetails($slug, (string) $patient->booking_code);
    $match->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    expect((string) $match->headers->get('Location'))->not->toContain((string) $patient->booking_code);

    $done = fileFlowSubmit($slug);
    expect((string) $done->headers->get('Location'))->not->toContain((string) $patient->booking_code)
        ->and(BookingRequest::query()->sole()->status)->toBe(BookingRequestStatus::Accepted);
});

// ─── Where the patient finds the file number (spec 7.5) ────────────────────

it('shows the file number in the patient portal booking page', function (): void {
    [$therapist] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $this->actingAs(App\Domains\Users\Models\User::query()->findOrFail($patient->user_id))
        ->getJson('/api/patient/booking/options')
        ->assertOk()
        ->assertJsonFragment(['fileNo' => $patient->file_no]);
});
