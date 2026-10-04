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
use App\Domains\Booking\Models\BookingBlocklistEntry;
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
| T15: the file number flow and no booking messages (spec v1.6, 22 item 13)
|--------------------------------------------------------------------------
|
| A returning patient books with phone and file number and is confirmed directly. Every miss gets one
| neutral answer, misses lock the option for the hour, and nothing is ever sent to the patient.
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
 * The details page as the patient sees it, without the per request tokens.
 */
function fileFlowPage(string $slug): string
{
    return (string) preg_replace('/(name="_token" value|nonce|wire:snapshot|data-sitekey)="[^"]*"/', '', test()->get("/book/{$slug}/details")->getContent());
}

// ─── The correct pair confirms, with no message to the patient ─────────────

it('confirms a returning patient by phone and file number, emails the therapist, and sends the patient nothing', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    fileFlowToDetails($slug);

    publicFlowReturningDetails($slug, ' '.strtolower($patient->file_no).' ')->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->get("/book/{$slug}/review")->assertSee('Ah***d N.')->assertDontSee('Nasser');
    fileFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $request = BookingRequest::query()->sole();
    expect($request->status)->toBe(BookingRequestStatus::Accepted)
        ->and($request->confirmed_directly)->toBeTrue()
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($patient->id)
        ->and($this->channel->sent)->toBe([]);
    Mail::assertQueued(BookingConfirmedMail::class);

    $audit = AuditLog::query()->where('action', 'booking_request.confirmed_direct')->sole();
    expect($audit->new_values['verification'])->toBe('file_number')
        ->and(json_encode($audit->new_values))->not->toContain($patient->file_no)
        ->and(json_encode($request->getAttributes()))->not->toContain($patient->file_no)
        ->and(json_encode(AuditLog::query()->pluck('new_values')))->not->toContain($patient->file_no);
});

it('confirms a child booked with the parent phone and the child file number (edge 50)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $parent = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $child = createRequestDependent($therapist, $parent, 'Lina', 'Nasser');
    fileFlowToDetails($slug);

    publicFlowReturningDetails($slug, $child->file_no)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->get("/book/{$slug}/review")->assertSee('Li***a N.');
    fileFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(AppointmentSchedule::query()->sole()->patient_id)->toBe($child->id);
});

// ─── Every miss is one neutral answer (edges 48, 49) ───────────────────────

it('answers identically for a wrong number, a wrong phone, another therapist file, a deleted file and an unknown phone', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $mine = createRequestPatient($therapist, '71 123 456');
    $stranger = createRequestPatient($therapist, '71 777 777', 'Nour', 'Aziz');
    [$other] = availabilityScenario();
    $foreign = createRequestPatient($other, '71 222 222');
    $deleted = createRequestPatient($therapist, '71 333 333');
    $deleted->delete();

    $attempts = [
        'wrong file number' => ['71 123 456', 'P-99999999'],
        'wrong phone for the file' => ['71 123 456', $stranger->file_no],
        'another therapist file' => ['71 222 222', $foreign->file_no],
        'soft deleted file' => ['71 333 333', $deleted->file_no],
        'unknown phone' => ['71 999 999', $mine->file_no],
    ];

    $pages = [];
    foreach ($attempts as $case => [$phone, $file]) {
        fileFlowToDetails($slug);
        $response = publicFlowReturningDetails($slug, $file, $phone);
        $response->assertRedirect(route('booking.public.details', ['slug' => $slug]))->assertSessionHasNoErrors();

        // The page without the phone the patient typed, which is shown back on purpose.
        $pages[$case] = (string) preg_replace('/(id="phone"[^>]*value=")[^"]*"/', '$1"', fileFlowPage($slug));
        expect($pages[$case])->toContain('We couldn&#039;t find a file with these details.')->toContain('Continue as a new patient');
    }

    expect(array_unique($pages))->toHaveCount(1)
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and($pages['unknown phone'])->not->toContain('Nour')->not->toContain('blocked');
});

it('shows the blocked message only to someone who matched a file', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    BookingBlocklistEntry::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => app(BookingPhoneService::class)->parse('71 123 456')->hash, 'note' => null, 'created_by' => $therapist->id]);
    fileFlowToDetails($slug);

    publicFlowReturningDetails($slug, 'P-1')->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    $this->get("/book/{$slug}/details")->assertSee("We couldn't find a file with these details.")->assertDontSee('not available for this number');

    publicFlowReturningDetails($slug, $patient->file_no)->assertOk()->assertSee('Online booking is not available for this number.')->assertSee($location->phone);
});

// ─── The hour lock (edge 51) ───────────────────────────────────────────────

it('locks the file number option after five misses for a phone, even for the right number, until the hour is over', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    for ($i = 1; $i <= 4; $i++) {
        publicFlowReturningDetails($slug, 'P-'.$i);
        $this->get("/book/{$slug}/details")->assertSee('name="file_number"', false)->assertDontSee('Please continue as a new patient or contact the clinic.');
    }

    publicFlowReturningDetails($slug, 'P-5');
    $this->get("/book/{$slug}/details")
        ->assertSee("We couldn't find a file with these details.")
        ->assertSee('Please continue as a new patient or contact the clinic.')
        ->assertSee('Continue as a new patient')
        ->assertDontSee('name="file_number"', false);

    // The right number from the same phone is refused while locked, with the same answer.
    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    expect(BookingRequest::query()->count())->toBe(0);

    $this->travel(61)->minutes();
    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
});

it('locks the option for an IP after ten misses across phones, and leaves another IP alone', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    for ($i = 0; $i < 10; $i++) {
        publicFlowReturningDetails($slug, 'P-1', '71 50'.str_pad((string) $i, 4, '0', STR_PAD_LEFT));
    }

    // Before any number is typed the page shows the lock.
    $this->get("/book/{$slug}/details")->assertSee('Please continue as a new patient or contact the clinic.')->assertDontSee('name="file_number"', false);
    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.details', ['slug' => $slug]));

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77']);
    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
});

it('keeps the limits per therapist for a phone and counts only misses', function (): void {
    $hits = fn (int $therapistId, string $phone): int => Illuminate\Support\Facades\RateLimiter::attempts(
        BookingRateLimits::fileMatchPhoneKey($therapistId, app(BookingPhoneService::class)->parse($phone)->hash),
    );
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    fileFlowToDetails($slug);

    publicFlowReturningDetails($slug, $patient->file_no);
    publicFlowReturningDetails($slug, 'P-1');

    expect($hits($therapist->id, '71 123 456'))->toBe(1)
        ->and($hits($therapist->id + 1, '71 123 456'))->toBe(0)
        ->and(BookingRateLimits::FILE_MATCH_FAILS_PER_PHONE_PER_HOUR)->toBe(5)
        ->and(BookingRateLimits::FILE_MATCH_FAILS_PER_IP_PER_HOUR)->toBe(10);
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
        ->and($this->channel->sent)->toBe([]);
});

it('blocks the accept and shows a conflict when the time filled meanwhile (edge 53)', function (string $filler): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    match ($filler) {
        'a manual appointment' => availabilityAppointment($therapist, $location, '2026-11-04', '10:00'),
        'a direct confirm' => (function () use ($therapist, $location): void {
            $patient = createRequestPatient($therapist, '71 222 222');
            createRequestPhone($therapist, '71 222 222');
            expect(createRequestSubmit($therapist, $location, ['patientType' => App\Domains\Booking\Enums\BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null])->status)->toBe('confirmed');
        })(),
    };

    expect(app(BookingRequestSheetService::class)->conflictFor($request->refresh()))->toBe(BookingRequestSheetService::CONFLICT_SLOT)
        ->and(app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id))->status)->toBe(Accept::SLOT_FULL)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);
})->with(['a manual appointment', 'a direct confirm']);

// ─── Codes: off by default, the old path still works when on (spec 7.4) ────

it('has codes off by default: no code step, no code sent, no code route reachable', function (): void {
    expect(config('booking.otp_enabled'))->toBeFalse();

    [, , $slug] = publicFlowSetUp();
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowPickSlot($slug);

    $this->get("/book/{$slug}/details")->assertDontSee('We&#039;ll send a code on WhatsApp.', false)->assertDontSee('Send code');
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

it('with codes on, still confirms a returning patient by file number, without a code', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(otp: true);
    $patient = createRequestPatient($therapist, '71 123 456');
    Queue::fake([SendBookingOtpJob::class]);
    fileFlowToDetails($slug);

    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    fileFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    Queue::assertNothingPushed();
    expect(BookingRequest::query()->sole()->status)->toBe(BookingRequestStatus::Accepted);
});

// ─── The therapist reaches the patient from the pending sheet (spec 10.7) ──

it('gives each pending row a WhatsApp link with the prefilled text in the request language and a Call link', function (string $locale, string $text): void {
    [$therapist, [$location]] = acceptSetUp();
    $therapist->update(['first_name' => 'Rana', 'middle_name' => null, 'last_name' => 'Haddad']);
    $therapist->therapistProfile->update(['title' => 'dr']);
    $location->update(['name' => 'Hamra Clinic']);
    createRequestPhone($therapist, '71 123 456');
    createRequestSubmit($therapist, $location, ['fullName' => 'Rami Khoury', 'locale' => $locale]);

    $row = app(BookingRequestSheetService::class)->rows($therapist->id)[0];

    expect($row['callUrl'])->toBe('tel:+96171123456')
        ->and($row['whatsAppUrl'])->toStartWith('https://wa.me/96171123456?text=')
        ->and(rawurldecode(substr($row['whatsAppUrl'], strlen('https://wa.me/96171123456?text='))))->toBe($text);

    Livewire\Livewire::test(App\Filament\Physio\Livewire\BookingRequestsSheet::class)->set('open', true)
        ->assertSee('https://wa.me/96171123456', false)->assertSee('href="tel:+96171123456"', false);
})->with([
    'English' => ['en', 'Hi Rami, this is Dr. Rana Haddad\'s clinic about your booking request for Wednesday 4 November at 10:00 AM at Hamra Clinic.'],
    'Arabic' => ['ar', 'مرحباً Rami، معك عيادة Dr. Rana Haddad بخصوص طلب حجزك يوم الأربعاء 4 نوفمبر الساعة 10:00 ص في Hamra Clinic.'],
]);

// ─── Where the patient finds the file number (spec 7.5) ────────────────────

it('shows the file number with a copy button on the Physio patient profile', function (): void {
    [$therapist] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');

    Livewire\Livewire::withQueryParams(['patient_id' => App\Core\Support\EncryptedId::encode($patient->id)])
        ->test(App\Filament\Physio\Patients\Pages\PatientProfile::class)
        ->assertSee('data-file-no', false)
        ->assertSee($patient->file_no)
        ->assertSee('Copy file number');
});

it('shows the file number in the patient portal booking page', function (): void {
    [$therapist] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    $this->actingAs(App\Domains\Users\Models\User::query()->findOrFail($patient->user_id));

    Livewire\Livewire::test(App\Filament\Patient\Pages\BookAppointment::class)
        ->assertSee('File number:')->assertSee($patient->file_no);
});
