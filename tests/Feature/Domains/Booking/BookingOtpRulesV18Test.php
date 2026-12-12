<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\Actions\VerifyBookingOtpAction;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\DTO\VerifyBookingOtpResult;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingOtp;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\SessionPhoneResolver;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
|--------------------------------------------------------------------------
| Spec v1.8: phone codes and direct confirm
|--------------------------------------------------------------------------
|
| booking.otp_enabled is on by default. Every public patient, new or returning, proves the phone with a
| code. Whatever the flag says, a booking is confirmed directly only when the session phone passed a code
| or the booking comes from the patient portal. Both flag states are tested here, with the code attempt
| limit and the limiter keys across phone formats.
|
*/

function v18Returning(User $therapist, $location, $patient, array $overrides = []): R
{
    return createRequestSubmit($therapist, $location, array_merge([
        'patientType' => BookingPatientType::Returning,
        'fileNumber' => $patient->file_no,
        'fullName' => null,
    ], $overrides));
}

function v18WrongCode(string $code): string
{
    return $code === '111111' ? '222222' : '111111';
}

function v18Review(string $slug): Illuminate\Testing\TestResponse
{
    return test()->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);
}

it('with codes on, refuses a public returning patient whose phone did not pass a code', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.otp_enabled', true);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    expect(v18Returning($therapist, $location, $patient, ['verified' => false])->status)->toBe(R::NOT_VERIFIED)
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('with codes on, confirms a public returning patient directly once the phone passed a code', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.otp_enabled', true);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456', otpVerified: true);

    expect(v18Returning($therapist, $location, $patient)->status)->toBe(R::CONFIRMED)
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($patient->id);
});

it('with codes off, sends a public returning patient without a verified phone to pending, never confirmed', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.otp_enabled', false);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    $result = v18Returning($therapist, $location, $patient, ['verified' => false]);
    $request = BookingRequest::query()->sole();

    expect($result->status)->toBe(R::PENDING)
        ->and($request->status)->toBe(BookingRequestStatus::Pending)
        ->and($request->confirmed_directly)->toBeFalse()
        ->and($request->patient_id)->toBe($patient->id)
        ->and($request->phone_verified)->toBeFalse()
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('with codes off, still confirms a returning patient directly when the session phone is verified', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.otp_enabled', false);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456', otpVerified: true);

    expect(v18Returning($therapist, $location, $patient)->status)->toBe(R::CONFIRMED);
});

it('confirms a patient portal booking directly in both flag states, with no code', function (bool $otp): void {
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.otp_enabled', $otp);
    $patient = createRequestPatient($therapist, '71 123 456');
    $viewer = User::query()->findOrFail($patient->user_id);
    test()->actingAs($viewer);

    $result = app(CreateBookingRequestAction::class)->executeForPortal(createRequestData($therapist, $location, [
        'patientType' => BookingPatientType::Returning,
        'patientId' => $patient->id,
        'fullName' => null,
        'ip' => '127.0.0.1',
        'source' => BookingRequestSource::PatientPortal,
    ]), $viewer);

    expect($result->status)->toBe(R::CONFIRMED)
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($patient->id);
})->with([true, false]);

it('with codes on, refuses a new patient whose phone did not pass a code and holds a place once it did', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    config()->set('booking.otp_enabled', true);
    createRequestPhone($therapist, '71 123 456');

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::NOT_VERIFIED);

    createRequestPhone($therapist, '71 123 456', otpVerified: true);

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING)
        ->and(BookingRequest::query()->sole()->phone_verified)->toBeTrue();
});

it('with codes on, takes a returning patient through details, a code and then a direct confirm', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(otp: true);
    $patient = createRequestPatient($therapist, '71 123 456');
    publicFlowPickSlot($slug, 'returning');

    publicFlowReturningVerified($slug, $patient->file_no);
    Queue::assertPushed(SendBookingOtpJob::class, 1);
    v18Review($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->confirmed_directly)->toBeTrue();
});

it('with codes on, never confirms a returning patient who skips the code step', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(otp: true);
    $patient = createRequestPatient($therapist, '71 123 456');
    publicFlowPickSlot($slug, 'returning');
    Queue::fake([SendBookingOtpJob::class]);

    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    v18Review($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));

    expect(BookingRequest::query()->count())->toBe(0)->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('with codes off, sends a returning patient through the public flow to pending', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    publicFlowPickSlot($slug, 'returning');

    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    v18Review($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $request = BookingRequest::query()->sole();
    expect($request->status)->toBe(BookingRequestStatus::Pending)
        ->and($request->patient_id)->toBe($patient->id)
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('reads the verified session phone whatever the flag says', function (bool $otp): void {
    [$therapist] = createRequestSetUp();
    config()->set('booking.otp_enabled', $otp);
    createRequestPhone($therapist, '71 123 456', otpVerified: true);

    expect(app(SessionPhoneResolver::class)->resolve((int) $therapist->id)?->otpVerified)->toBeTrue();
})->with([true, false]);

// ─── The wrong attempt limit and the limiter keys ──────────────────────────

it('locks a code at the fifth wrong attempt, and the right code no longer works after it', function (): void {
    otpSetUp();
    $therapist = otpTherapist();
    $code = otpSendAndCapture($therapist->id, '71 123 456');
    $wrong = v18WrongCode($code);
    $verify = fn (string $c): VerifyBookingOtpResult => app(VerifyBookingOtpAction::class)->execute($therapist->id, '71 123 456', $c);

    expect(config('booking.otp_max_attempts'))->toBe(5);

    foreach ([4, 3, 2, 1] as $left) {
        expect($verify($wrong)->attemptsLeft)->toBe($left);
    }

    expect($verify($wrong)->status)->toBe(VerifyBookingOtpResult::LOCKED)
        ->and(BookingOtp::query()->sole()->attempts)->toBe(5)
        ->and($verify($code)->status)->toBe(VerifyBookingOtpResult::EXPIRED_OR_MISSING);
});

it('counts the wrong attempts of one code: a new code starts again at five', function (): void {
    otpSetUp();
    $therapist = otpTherapist();
    $first = otpSendAndCapture($therapist->id, '71 123 456');
    $verify = fn (string $c): VerifyBookingOtpResult => app(VerifyBookingOtpAction::class)->execute($therapist->id, '71 123 456', $c);

    $verify(v18WrongCode($first));
    $verify(v18WrongCode($first));
    $this->travel(61)->seconds();
    $second = otpSendAndCapture($therapist->id, '71 123 456', '198.51.100.9');

    expect($verify(v18WrongCode($second))->attemptsLeft)->toBe(4);
});

it('keeps one limiter key for one phone in every format it is typed', function (): void {
    otpSetUp();
    $phones = app(BookingPhoneService::class);
    $formats = ['71 123 456', '71123456', '071 123 456', '+961 71 123 456', '+96171123456', '0096171123456', '961 71-123-456'];
    $hashes = array_map(fn (string $raw): string => $phones->parse($raw)->hash, $formats);

    expect(array_unique($hashes))->toHaveCount(1);

    $keysOf = static fn (string $h): array => [
        BookingRateLimits::otpPhoneKey($h), BookingRateLimits::otpPhoneDayKey($h), BookingRateLimits::otpCooldownKey($h),
        BookingRateLimits::createdPhoneKey($h), BookingRateLimits::fileMatchPhoneKey(7, $h),
    ];

    foreach ($hashes as $hash) {
        expect($keysOf($hash))->toBe($keysOf($hashes[0]));
    }
});

it('stops a phone at three codes an hour whichever way its number is written', function (): void {
    otpSetUp();
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);
    $formats = ['71 123 456', '071123456', '+96171123456', '0096171123456'];

    foreach (array_slice($formats, 0, 3) as $i => $raw) {
        expect(otpSend($therapist->id, $raw, "198.51.100.{$i}")->status)->toBe(SendBookingOtpResult::SENT);
        $this->travel(61)->seconds();
    }

    expect(otpSend($therapist->id, $formats[3], '198.51.100.50')->status)->toBe(SendBookingOtpResult::RATE_LIMITED);
});

it('keeps the shared IP limits and says why in the config', function (): void {
    $config = (string) file_get_contents(base_path('config/booking.php'));

    expect(config('booking.slots_per_ip_per_minute'))->toBe(180)
        ->and(config('booking.submit_attempts_per_ip_per_hour'))->toBe(90)
        ->and(config('booking.submit_created_per_ip_per_day'))->toBe(30)
        ->and($config)->toContain('Lebanon')->toContain('shared IPs');
});
