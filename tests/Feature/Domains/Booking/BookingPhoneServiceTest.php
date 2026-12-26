<?php

declare(strict_types=1);

use App\Domains\Booking\Exceptions\InvalidBookingPhoneException;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/OtpTestHelpers.php';

beforeEach(fn () => otpSetUp());

function bookingPhones(): BookingPhoneService
{
    return app(BookingPhoneService::class);
}

it('accepts Lebanese mobiles in local and international input', function (string $local, string $international, string $e164): void {
    $a = bookingPhones()->parse($local);
    $b = bookingPhones()->parse($international);

    expect($a->e164)->toBe($e164)
        ->and($b->e164)->toBe($e164)
        ->and($a->regionCode)->toBe('LB')
        ->and($a->comparable)->toBe($b->comparable)
        ->and($a->hash)->toBe($b->hash);
})->with([
    '03' => ['03 123 456', '+961 3 123 456', '+9613123456'],
    '70' => ['70 123 456', '+961 70 123 456', '+96170123456'],
    '71' => ['71123456', '0096171123456', '+96171123456'],
    '76' => ['076 123 456', '+96176123456', '+96176123456'],
    '78' => ['78 812 345', '+961 78 812 345', '+96178812345'],
    '79' => ['79123456', '+96179123456', '+96179123456'],
    '81' => ['81 123 456', '+961 81 123 456', '+96181123456'],
]);

it('produces the same comparable value UserObserver writes to users.phone_normalized', function (string $input): void {
    $phone = bookingPhones()->parse($input);

    $fromLocal = User::factory()->create(['phone' => null]);
    $fromLocal->forceFill(['phone' => $input])->save();
    expect($fromLocal->fresh()->phone_normalized)->toBe($phone->comparable);
    $fromLocal->forceDelete();

    $fromE164 = User::factory()->create(['phone' => $phone->e164]);
    expect($fromE164->fresh()->phone_normalized)->toBe($phone->comparable)
        ->and(bookingPhones()->findPhoneOwner($phone)?->id)->toBe($fromE164->id);
})->with(['03 123 457', '70 123 457', '71 123 457', '76 123 457', '78 812 347', '79 123 457', '81 123 457']);

it('returns the oldest account when legacy rows share one normalized phone', function (): void {
    $phone = bookingPhones()->parse('71 123 458');
    $older = User::factory()->create(['phone' => '+96171123458']);
    $newer = User::factory()->create(['phone' => null]);
    $newer->forceFill(['phone' => '71 123 458'])->save();

    expect($newer->fresh()->phone_normalized)->toBe($older->fresh()->phone_normalized)
        ->and(bookingPhones()->findPhoneOwner($phone)?->id)->toBe($older->id);
});

it('matches users.phone_normalized for an allowed non Lebanese mobile', function (): void {
    config()->set('booking.allowed_country_codes', ['LB', 'FR']);
    $phone = bookingPhones()->parse('+33 6 12 34 56 78');
    $user = User::factory()->create(['phone' => '+33612345678']);

    expect($phone->regionCode)->toBe('FR')
        ->and($phone->e164)->toBe('+33612345678')
        ->and($user->fresh()->phone_normalized)->toBe($phone->comparable)
        ->and(bookingPhones()->findPhoneOwner($phone)?->id)->toBe($user->id);
});

it('refuses invalid numbers, other countries and landlines with a reason', function (string $input, string $reason): void {
    // The allowlist narrowed to Lebanon, as a clinic can set it (the default lets every country in).
    config()->set('booking.allowed_country_codes', ['LB']);

    try {
        bookingPhones()->parse($input);
        $this->fail('Expected InvalidBookingPhoneException');
    } catch (InvalidBookingPhoneException $e) {
        $digits = (string) preg_replace('/\D+/', '', $input);
        expect($e->reason)->toBe($reason);
        if ($digits !== '') {
            expect($e->getMessage())->not->toContain($digits);
        }
    }
})->with([
    'letters' => ['call me', InvalidBookingPhoneException::INVALID],
    'too short' => ['71 12', InvalidBookingPhoneException::INVALID],
    'unallocated 72 prefix' => ['72 123 456', InvalidBookingPhoneException::INVALID],
    'empty' => ['', InvalidBookingPhoneException::INVALID],
    'France not allowed' => ['+33 6 12 34 56 78', InvalidBookingPhoneException::COUNTRY_NOT_ALLOWED],
    'US not allowed' => ['+1 202 555 0123', InvalidBookingPhoneException::COUNTRY_NOT_ALLOWED],
    'Beirut landline' => ['01 123 456', InvalidBookingPhoneException::NOT_MOBILE],
]);

// ─── Lebanese mobile override (review fix 2) ───────────────────────────────

it('accepts Lebanese mobiles libphonenumber rejects, with the same e164, comparable and hash', function (string $local, string $international, string $e164, string $comparable): void {
    $a = bookingPhones()->parse($local);
    $b = bookingPhones()->parse($international);
    $user = User::factory()->create(['phone' => $e164]);

    expect($a->e164)->toBe($e164)
        ->and($a->regionCode)->toBe('LB')
        ->and($a->comparable)->toBe($comparable)
        ->and($b->e164)->toBe($e164)
        ->and($b->hash)->toBe($a->hash)
        ->and($a->hash)->toBe(hash_hmac('sha256', $comparable, 'test-booking-phone-hash-key'))
        ->and($user->fresh()->phone_normalized)->toBe($comparable)
        ->and(bookingPhones()->findPhoneOwner($a)?->id)->toBe($user->id);
})->with([
    '78 123 456 (rejected by libphonenumber)' => ['78 123 456', '+961 78 123 456', '+96178123456', '78123456'],
    '78 000 001' => ['78000001', '+96178000001', '+96178000001', '78000001'],
    '81 123 456' => ['81 123 456', '+961 81 123 456', '+96181123456', '81123456'],
    '81 999 999' => ['81999999', '96181999999', '+96181999999', '81999999'],
]);

it('keeps Lebanese landlines rejected', function (string $landline): void {
    try {
        bookingPhones()->parse($landline);
        $this->fail('Expected InvalidBookingPhoneException');
    } catch (InvalidBookingPhoneException $e) {
        expect($e->reason)->toBe(InvalidBookingPhoneException::NOT_MOBILE);
    }
})->with(['01 123 456', '04 123 456', '05 123 456', '06 123 456', '07 123 456', '08 123 456', '09 123 456', '+961 1 123 456']);

it('does not apply the Lebanese override when Lebanon is not allowed', function (): void {
    config()->set('booking.allowed_country_codes', ['FR']);

    expect(fn () => bookingPhones()->parse('78 123 456'))->toThrow(InvalidBookingPhoneException::class);
});

it('does not apply the Lebanese override to foreign numbers', function (): void {
    config()->set('booking.allowed_country_codes', ['LB']);

    expect(fn () => bookingPhones()->parse('+33 6 12 34 56 78'))->toThrow(InvalidBookingPhoneException::class)
        ->and(fn () => bookingPhones()->parse('+44 78 1234 5678'))->toThrow(InvalidBookingPhoneException::class);
});

it('keeps the hash stable and keyed', function (): void {
    $first = bookingPhones()->parse('71 123 456')->hash;

    expect(bookingPhones()->parse('+96171123456')->hash)->toBe($first)
        ->and($first)->toBe(hash_hmac('sha256', '71123456', 'test-booking-phone-hash-key'))
        ->and(strlen($first))->toBe(64);

    config()->set('booking.phone_hash_key', 'another-key');

    expect(bookingPhones()->parse('71 123 456')->hash)->not->toBe($first);
});

it('throws a clear error when the hash key is missing', function (?string $key): void {
    config()->set('booking.phone_hash_key', $key);

    expect(fn () => bookingPhones()->parse('71 123 456'))
        ->toThrow(RuntimeException::class, 'BOOKING_PHONE_HASH_KEY is not set');
})->with([null, '', '   ']);

it('finds no owner for an unknown phone', function (): void {
    expect(bookingPhones()->findPhoneOwner(bookingPhones()->parse('71 999 888')))->toBeNull();
});
