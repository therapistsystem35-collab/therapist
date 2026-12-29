<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\DTO\AcceptBookingRequestResult as Accept;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Mail\BookingConfirmedMail;
use App\Domains\Booking\Mail\BookingRequestMail;
use App\Domains\Booking\Models\BookingOtp;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingRequestSheetService;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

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

function fileFlowSubmit(string $slug): TestResponse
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
    publicFlowReturningVerified($slug, ' '.strtolower(substr(bookingCodeFor($patient), 0, 4)).' '.substr(bookingCodeFor($patient), 4).' ');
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
        ->and(json_encode($request->getAttributes()))->not->toContain(bookingCodeFor($patient))
        ->and(json_encode(AuditLog::query()->pluck('new_values')))->not->toContain($patient->file_no)
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain(bookingCodeFor($patient));
});

it('asks who the booking is for when the phone reaches more than one file, with first names only, and confirms the chosen dependent (edge 50)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(otp: true);
    $parent = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $child = createRequestDependent($therapist, $parent, 'Lina', 'Nasser');
    fileFlowToDetails($slug);

    publicFlowReturningDetails($slug, bookingCodeFor($parent))->assertRedirect(route('booking.public.patient', ['slug' => $slug]));
    $screen = bookingScreen($this->get("/book/{$slug}/patient"));
    $page = json_encode($screen, JSON_UNESCAPED_UNICODE);

    expect($screen['props']['patients'])->toHaveCount(2)
        ->and(array_column($screen['props']['patients'], 'firstName'))->toBe(['Ahmad', 'Lina'])
        ->and($page)->not->toContain('Nasser')
        ->and($page)->not->toContain(bookingCodeFor($parent))
        // The choices carry encrypted ids only, never the raw patient id (a page-wide `30"` search also matched "10:30").
        ->and(collect($screen['props']['patients'])->flatten()->all())->not->toContain($child->id)->not->toContain((string) $child->id);

    // The review is out of reach until a file is chosen.
    $this->get("/book/{$slug}/review")->assertRedirect(route('booking.public.patient', ['slug' => $slug]));

    $this->post("/book/{$slug}/patient", ['patient' => EncryptedId::encode((int) $child->id)])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    assertBookingScreen($this->get("/book/{$slug}/review"), 'review', 'Li***a N.');
    fileFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(AppointmentSchedule::query()->sole()->patient_id)->toBe($child->id);
});

it('skips the choice when only one file is reachable: a guardian with no own file here and one dependent', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(otp: true);
    [$other] = availabilityScenario();
    // The guardian has a file at another therapist only; here only the dependent exists.
    $guardianFile = createRequestPatient($other, '71 123 456', 'Ahmad', 'Nasser');
    $child = Patient::factory()->create([
        'user_id' => User::factory()->patient()->create(['first_name' => 'Lina', 'last_name' => 'Nasser', 'phone' => null])->id,
        'therapist_id' => $therapist->id,
    ]);
    GuardianPatient::factory()->create(['guardian_user_id' => $guardianFile->user_id, 'patient_id' => $child->id, 'relationship' => 'mother']);
    fileFlowToDetails($slug);

    publicFlowReturningVerified($slug, bookingCodeFor($guardianFile));
    fileFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(AppointmentSchedule::query()->sole()->patient_id)->toBe($child->id);
});

it('treats a tampered, foreign or unreachable patient id as one neutral miss and counts it', function (string $case): void {
    [$therapist, , $slug] = publicFlowSetUp();
    [$other] = availabilityScenario();
    $parent = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    createRequestDependent($therapist, $parent, 'Lina', 'Nasser');
    $foreign = createRequestPatient($other, '71 222 222');
    fileFlowToDetails($slug);
    publicFlowReturningDetails($slug, bookingCodeFor($parent))->assertRedirect(route('booking.public.patient', ['slug' => $slug]));

    $value = match ($case) {
        'garbage' => 'not-an-id',
        'foreign file' => EncryptedId::encode((int) $foreign->id),
        'raw numeric id' => (string) $parent->id,
        'missing' => '',
    };
    $key = BookingRateLimits::fileMatchPhoneKey(app(BookingPhoneService::class)->parse('71 123 456')->hash);

    $this->post("/book/{$slug}/patient", ['patient' => $value])
        ->assertRedirect(route('booking.public.details', ['slug' => $slug]))
        ->assertSessionHas('booking_details', 'no_match');

    expect(RateLimiter::attempts($key))->toBe(1)
        ->and(BookingRequest::query()->count())->toBe(0);
    // The match is gone: the choice screen and the review are out of reach.
    $this->get("/book/{$slug}/review")->assertRedirect(route('booking.public.details', ['slug' => $slug]));
})->with(['garbage', 'foreign file', 'raw numeric id', 'missing']);

it('rejects the submit when the code was regenerated after the details step', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    publicFlowReturningVerified($slug, bookingCodeFor($patient));
    app(AccountBookingCodeService::class)->regenerate($patient->user->fresh());

    fileFlowSubmit($slug);

    expect(BookingRequest::query()->count())->toBe(0)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('books at a second therapist with the same code once that therapist has a file for the same account', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$second, , [$secondLocation]] = availabilityScenario();
    availabilityHours($second, $secondLocation, [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
    $first = createRequestPatient($therapist, '71 123 456');
    $code = bookingCodeFor($first);

    // The second therapist adds the same phone: PatientService reuses the account, so the code stays.
    $secondFile = Patient::factory()->create(['user_id' => $first->user_id, 'therapist_id' => $second->id]);

    expect(bookingCodeFor($secondFile))->toBe($code)
        ->and(User::query()->whereNotNull('booking_code_hash')->count())->toBe(1);

    foreach ([[$therapist, $location, $first], [$second, $secondLocation, $secondFile]] as [$owner, $place, $file]) {
        createRequestPhone($owner, '71 123 456');
        $result = createRequestSubmit($owner, $place, ['patientType' => BookingPatientType::Returning, 'bookingCode' => $code, 'fullName' => null]);

        expect($result->status)->toBe('confirmed');
        expect(AppointmentSchedule::query()->where('therapist_id', $owner->id)->sole()->patient_id)->toBe($file->id);
    }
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
        'wrong phone for the file' => ['71 123 456', bookingCodeFor($stranger)],
        'another therapist file' => ['71 222 222', bookingCodeFor($foreign)],
        'soft deleted file' => ['71 333 333', bookingCodeFor($deleted)],
        'unknown phone' => ['71 999 999', bookingCodeFor($mine)],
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
    publicFlowReturningDetails($slug, bookingCodeFor($patient))->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    expect(BookingRequest::query()->count())->toBe(0);

    $this->travel(61)->minutes();
    publicFlowReturningDetails($slug, bookingCodeFor($patient))->assertRedirect(route('booking.public.review', ['slug' => $slug]));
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
    publicFlowReturningDetails($slug, bookingCodeFor($patient))->assertRedirect(route('booking.public.details', ['slug' => $slug]));

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77']);
    publicFlowReturningDetails($slug, bookingCodeFor($patient))->assertRedirect(route('booking.public.review', ['slug' => $slug]));
});

it('counts a phone\'s misses across all therapists, and counts only misses', function (): void {
    $hits = fn (string $phone): int => RateLimiter::attempts(
        BookingRateLimits::fileMatchPhoneKey(app(BookingPhoneService::class)->parse($phone)->hash),
    );
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    publicFlowReturningDetails($slug, bookingCodeFor($patient));
    publicFlowReturningDetails($slug, 'P-1');

    expect($hits('71 123 456'))->toBe(1)
        ->and($hits('71 999 999'))->toBe(0)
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
        ->and($this->channel->sent[0]->template?->template)->toBe(WhatsAppTemplate::BookingConfirmed)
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
            expect(createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'bookingCode' => bookingCodeFor($patient), 'fullName' => null])->status)->toBe('confirmed');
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
    expect(BookingOtp::query()->count())->toBe(0);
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
    publicFlowReturningVerified($slug, bookingCodeFor($patient));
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
    expect(RateLimiter::attempts(
        BookingRateLimits::fileMatchPhoneKey(app(BookingPhoneService::class)->parse('71 123 456')->hash),
    ))->toBe(0);

    // The file number typed in the code field is a miss like any other.
    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    expect(bookingProps($this->get("/book/{$slug}/details"))['noMatch'])->toBeTrue();

    $match = publicFlowReturningDetails($slug, bookingCodeFor($patient));
    $match->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    expect((string) $match->headers->get('Location'))->not->toContain(bookingCodeFor($patient));

    $done = fileFlowSubmit($slug);
    expect((string) $done->headers->get('Location'))->not->toContain(bookingCodeFor($patient))
        ->and(BookingRequest::query()->sole()->status)->toBe(BookingRequestStatus::Accepted);
});

// ─── Where the patient finds the file number (spec 7.5) ────────────────────

it('shows the file number in the patient portal booking page', function (): void {
    [$therapist] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $this->actingAs(User::query()->findOrFail($patient->user_id))
        ->getJson('/api/patient/booking/options')
        ->assertOk()
        ->assertJsonFragment(['fileNo' => $patient->file_no]);
});
