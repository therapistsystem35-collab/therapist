<?php

declare(strict_types=1);

use App\Domains\Booking\Actions\VerifyBookingOtpAction;
use App\Domains\Booking\DTO\VerifyBookingOtpResult;
use App\Domains\Booking\Models\BookingOtp;
use App\Domains\Booking\Services\BookingOtpService;
use App\Domains\Booking\Services\BookingPhoneService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require_once __DIR__.'/Support/OtpTestHelpers.php';

beforeEach(function (): void {
    otpSetUp();
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(10, 0));
});

function otpVerify(int $therapistId, string $phone, string $code): VerifyBookingOtpResult
{
    return app(VerifyBookingOtpAction::class)->execute($therapistId, $phone, $code);
}

function otpWrongCode(string $code): string
{
    return $code === '111111' ? '222222' : '111111';
}

it('verifies the right code, marks it used and opens a verified session', function (): void {
    $therapist = otpTherapist();
    $code = otpSendAndCapture($therapist->id, '71 123 456');

    $result = otpVerify($therapist->id, '+961 71 123 456', $code);

    expect($result->status)->toBe(VerifyBookingOtpResult::VERIFIED)
        ->and(BookingOtp::query()->sole()->verified_at)->not->toBeNull();

    $verified = app(BookingOtpService::class)->verifiedPhone($therapist->id);
    expect($verified)->not->toBeNull()
        ->and($verified->phoneHash)->toBe(app(BookingPhoneService::class)->parse('71 123 456')->hash)
        ->and($verified->e164)->toBe('+96171123456')
        ->and($verified->otpVerified)->toBeTrue();

    // The verified session lasts 30 minutes.
    $this->travel(31)->minutes();
    expect(app(BookingOtpService::class)->verifiedPhone($therapist->id))->toBeNull();
    $this->travelBack();
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(10, 0));

    // A used code cannot be used twice.
    expect(otpVerify($therapist->id, '71 123 456', $code)->status)->toBe(VerifyBookingOtpResult::EXPIRED_OR_MISSING);
});

it('binds the verified session to one therapist, ends it after 30 minutes and can forget it', function (): void {
    $therapist = otpTherapist();
    $other = otpTherapist();
    otpVerify($therapist->id, '71 123 456', otpSendAndCapture($therapist->id, '71 123 456'));
    $service = app(BookingOtpService::class);

    expect($service->verifiedPhone($other->id))->toBeNull();

    $this->travel(29)->minutes();
    expect($service->verifiedPhone($therapist->id))->not->toBeNull();

    $this->travel(61)->seconds();
    expect($service->verifiedPhone($therapist->id))->toBeNull();

    otpVerify($therapist->id, '71 123 456', otpSendAndCapture($therapist->id, '71 123 456'));
    $service->forgetVerified($therapist->id);
    expect($service->verifiedPhone($therapist->id))->toBeNull();
});

it('counts down wrong codes and locks the code at the 5th wrong attempt', function (): void {
    $therapist = otpTherapist();
    $code = otpSendAndCapture($therapist->id, '71 123 456');
    $wrong = otpWrongCode($code);

    foreach ([4, 3, 2, 1] as $left) {
        $result = otpVerify($therapist->id, '71 123 456', $wrong);
        expect($result->status)->toBe(VerifyBookingOtpResult::WRONG_CODE)->and($result->attemptsLeft)->toBe($left);
    }

    expect(otpVerify($therapist->id, '71 123 456', $wrong)->status)->toBe(VerifyBookingOtpResult::LOCKED);

    $otp = BookingOtp::query()->sole();
    expect($otp->attempts)->toBe(5)->and($otp->invalidated_at)->not->toBeNull();

    // Even the right code is refused now.
    expect(otpVerify($therapist->id, '71 123 456', $code)->status)->toBe(VerifyBookingOtpResult::EXPIRED_OR_MISSING)
        ->and(app(BookingOtpService::class)->verifiedPhone($therapist->id))->toBeNull();
});

it('counts malformed input as a wrong attempt', function (): void {
    $therapist = otpTherapist();
    otpSendAndCapture($therapist->id, '71 123 456');

    expect(otpVerify($therapist->id, '71 123 456', 'abc')->attemptsLeft)->toBe(4)
        ->and(otpVerify($therapist->id, '71 123 456', '12345')->attemptsLeft)->toBe(3);
});

it('expires the code after 5 minutes', function (): void {
    $therapist = otpTherapist();
    $code = otpSendAndCapture($therapist->id, '71 123 456');

    $this->travel(5)->minutes();

    expect(otpVerify($therapist->id, '71 123 456', $code)->status)->toBe(VerifyBookingOtpResult::EXPIRED_OR_MISSING);
});

it('still accepts the code just before it expires', function (): void {
    $therapist = otpTherapist();
    $code = otpSendAndCapture($therapist->id, '71 123 456');

    $this->travel(4)->minutes();
    $this->travel(59)->seconds();

    expect(otpVerify($therapist->id, '71 123 456', $code)->status)->toBe(VerifyBookingOtpResult::VERIFIED);
});

it('lets only the newest code win', function (): void {
    $therapist = otpTherapist();
    $old = otpSendAndCapture($therapist->id, '71 123 456');
    $this->travel(61)->seconds();
    $new = otpSendAndCapture($therapist->id, '71 123 456');

    if ($old !== $new) {
        expect(otpVerify($therapist->id, '71 123 456', $old)->status)->toBe(VerifyBookingOtpResult::WRONG_CODE);
    }

    expect(otpVerify($therapist->id, '71 123 456', $new)->status)->toBe(VerifyBookingOtpResult::VERIFIED)
        ->and(BookingOtp::query()->orderBy('id')->first()->invalidated_at)->not->toBeNull();
});

it('refuses a code sent for another phone or another therapist', function (): void {
    $therapist = otpTherapist();
    $other = otpTherapist();
    $code = otpSendAndCapture($therapist->id, '71 123 456');

    expect(otpVerify($therapist->id, '71 654 321', $code)->status)->toBe(VerifyBookingOtpResult::EXPIRED_OR_MISSING)
        ->and(otpVerify($other->id, '71 123 456', $code)->status)->toBe(VerifyBookingOtpResult::EXPIRED_OR_MISSING)
        ->and(otpVerify($therapist->id, 'not a phone', $code)->status)->toBe(VerifyBookingOtpResult::EXPIRED_OR_MISSING);
});

it('stores codes hashed, never in plain text', function (): void {
    $therapist = otpTherapist();
    $code = otpSendAndCapture($therapist->id, '71 123 456');

    $raw = (string) DB::table('booking_otps')->value('code_hash');

    expect($raw)->not->toBe($code)
        ->and($raw)->not->toContain($code)
        ->and(Hash::check($code, $raw))->toBeTrue()
        ->and(BookingOtp::query()->sole()->toArray())->not->toHaveKey('code_hash');
});

it('S02 five wrong codes per phone per hour across all codes, then even the right code is refused with a neutral answer', function (): void {
    $therapist = otpTherapist();
    $first = otpSendAndCapture($therapist->id, '71 123 456');

    foreach (range(1, 3) as $i) {
        otpVerify($therapist->id, '71 123 456', otpWrongCode($first));
    }

    $this->travel(61)->seconds();
    $second = otpSendAndCapture($therapist->id, '71 123 456');
    otpVerify($therapist->id, '71 123 456', otpWrongCode($second));
    otpVerify($therapist->id, '71 123 456', otpWrongCode($second));

    // The fifth wrong code of the hour: the right one is no longer looked at.
    expect(otpVerify($therapist->id, '71 123 456', $second)->status)->toBe(VerifyBookingOtpResult::TOO_MANY)
        ->and(app(BookingOtpService::class)->verifiedPhone($therapist->id))->toBeNull();

    // Another phone is not touched.
    $other = otpSendAndCapture($therapist->id, '71 222 333', '198.51.100.9');
    expect(otpVerify($therapist->id, '71 222 333', $other)->status)->toBe(VerifyBookingOtpResult::VERIFIED);

    // The hour passes: a new code works.
    $this->travel(61)->minutes();
    $third = otpSendAndCapture($therapist->id, '71 123 456');
    expect(otpVerify($therapist->id, '71 123 456', $third)->status)->toBe(VerifyBookingOtpResult::VERIFIED);
});

it('the hourly wrong code limit comes from config', function (): void {
    config()->set('booking.otp_wrong_per_phone_per_hour', 2);
    $therapist = otpTherapist();
    $code = otpSendAndCapture($therapist->id, '71 123 456');

    otpVerify($therapist->id, '71 123 456', otpWrongCode($code));
    otpVerify($therapist->id, '71 123 456', otpWrongCode($code));

    expect(otpVerify($therapist->id, '71 123 456', $code)->status)->toBe(VerifyBookingOtpResult::TOO_MANY);
});
