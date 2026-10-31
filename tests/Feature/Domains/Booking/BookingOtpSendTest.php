<?php

declare(strict_types=1);

use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingOtp;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Users\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/OtpTestHelpers.php';

beforeEach(function (): void {
    $this->channel = otpSetUp();
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(10, 0));
});

function otpHashOf(string $phone): string
{
    return app(BookingPhoneService::class)->parse($phone)->hash;
}

// ─── 7.2 Send ──────────────────────────────────────────────────────────────

it('creates one hashed code and dispatches exactly one job with the template SID and the code as variable 1', function (): void {
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    $result = otpSend($therapist->id, '71 123 456');

    expect($result->status)->toBe(SendBookingOtpResult::SENT)
        ->and($result->retryAfterSeconds)->toBe(60);
    Queue::assertPushed(SendBookingOtpJob::class, 1);

    $job = Queue::pushed(SendBookingOtpJob::class)->first();
    expect($job->e164)->toBe('+96171123456')
        ->and($job->code)->toMatch('/^\d{6}$/');

    $otp = BookingOtp::query()->sole();
    expect($otp->therapist_id)->toBe($therapist->id)
        ->and($otp->phone_hash)->toBe(otpHashOf('71 123 456'))
        ->and($otp->attempts)->toBe(0)
        ->and(Hash::check($job->code, $otp->code_hash))->toBeTrue()
        ->and($otp->expires_at->getTimestamp())->toBe(now()->addMinutes(5)->getTimestamp());

    $job->handle($this->channel);

    expect($this->channel->sent)->toHaveCount(1)
        ->and($this->channel->sent[0]->to)->toBe('whatsapp:+96171123456')
        ->and($this->channel->sent[0]->contentSid)->toBe('HXbookingotpen000000000000000000')
        ->and($this->channel->sent[0]->variables)->toBe(['1' => $job->code]);
});

it('invalidates earlier active codes for the same phone and therapist only', function (): void {
    $therapist = otpTherapist();
    $other = otpTherapist();
    otpSendAndCapture($therapist->id, '71 123 456');
    otpSendAndCapture($other->id, '71 222 333', '198.51.100.9');
    $this->travel(61)->seconds();

    otpSendAndCapture($therapist->id, '71 123 456');

    $mine = BookingOtp::query()->where('therapist_id', $therapist->id)->orderBy('id')->get();
    expect($mine)->toHaveCount(2)
        ->and($mine[0]->invalidated_at)->not->toBeNull()
        ->and($mine[1]->invalidated_at)->toBeNull()
        ->and(BookingOtp::query()->where('therapist_id', $other->id)->value('invalidated_at'))->toBeNull();
});

it('sends nothing and looks nothing up when the honeypot is filled', function (): void {
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    $result = otpSend($therapist->id, '71 123 456', honeypot: 'https://spam.example');

    expect($result->status)->toBe(App\Domains\Booking\DTO\BookingDetailsResult::HONEYPOT);
    Queue::assertNothingPushed();
    expect(BookingOtp::query()->count())->toBe(0);
});

it('refuses a failed Turnstile check without sending', function (): void {
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    expect(otpSend($therapist->id, '71 123 456', token: '')->status)->toBe(SendBookingOtpResult::TURNSTILE_FAILED);
    Queue::assertNothingPushed();
});

it('refuses an invalid phone with its reason', function (string $phone, string $reason): void {
    config()->set('booking.allowed_country_codes', ['LB']);
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    $result = otpSend($therapist->id, $phone);

    expect($result->status)->toBe(SendBookingOtpResult::INVALID_PHONE)->and($result->phoneError)->toBe($reason);
    Queue::assertNothingPushed();
})->with([
    ['01 123 456', 'not_mobile'],
    ['+33 6 12 34 56 78', 'country_not_allowed'],
    ['12', 'invalid'],
]);

it('sends a code to a phone at the strike limit like any other, and tells the strike only once the code is proved (B2)', function (): void {
    $therapist = otpTherapist(['strike_limit' => 2]);
    $other = otpTherapist();
    $hash = otpHashOf('71 123 456');
    BookingStrike::factory()->count(2)->create(['therapist_id' => $therapist->id, 'phone_hash' => $hash]);

    // Before proof the struck phone hears what any phone hears, and a code really goes out.
    $code = otpSendAndCapture($therapist->id, '71 123 456');
    Queue::assertPushed(SendBookingOtpJob::class, 1);
    expect(BookingOtp::query()->where('therapist_id', $therapist->id)->count())->toBe(1);

    $wrong = app(App\Domains\Booking\Actions\VerifyBookingOtpAction::class)->execute($therapist->id, '71 123 456', $code === '111111' ? '222222' : '111111');
    $right = app(App\Domains\Booking\Actions\VerifyBookingOtpAction::class)->execute($therapist->id, '71 123 456', $code);

    expect($wrong->status)->toBe(App\Domains\Booking\DTO\VerifyBookingOtpResult::WRONG_CODE)
        ->and($wrong->refusal)->toBeNull()
        ->and($right->status)->toBe(App\Domains\Booking\DTO\VerifyBookingOtpResult::VERIFIED)
        ->and($right->refusal)->toBe(App\Domains\Booking\DTO\CreateBookingRequestResult::BLOCKED);

    // Another therapist's strikes count for nothing here (after the per phone cooldown).
    $this->travel(61)->seconds();
    $elsewhere = otpSendAndCapture($other->id, '71 123 456', '198.51.100.9');
    expect(app(App\Domains\Booking\Actions\VerifyBookingOtpAction::class)->execute($other->id, '71 123 456', $elsewhere)->refusal)->toBeNull();
});

it('returns unavailable when booking is closed', function (Closure $close): void {
    $therapist = otpTherapist();
    $close($therapist);
    Queue::fake([SendBookingOtpJob::class]);

    expect(otpSend($therapist->id, '71 123 456')->status)->toBe(SendBookingOtpResult::UNAVAILABLE);
    Queue::assertNothingPushed();
    expect(BookingOtp::query()->count())->toBe(0);
})->with([
    'feature flag off' => [fn () => config()->set('booking.enabled', false)],
    'booking disabled' => [fn (User $t) => BookingSettings::query()->where('therapist_id', $t->id)->update(['enabled' => false])],
    'subscription locked out' => [fn (User $t) => $t->therapistProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save()],
    'unknown therapist' => [fn (User $t) => BookingSettings::query()->where('therapist_id', $t->id)->delete()],
]);

it('returns exactly the same result for an existing patient\'s phone and an unknown phone', function (): void {
    $therapist = otpTherapist();
    User::factory()->patient()->create(['phone' => '+96171123456']);
    Queue::fake([SendBookingOtpJob::class]);

    $known = otpSend($therapist->id, '71 123 456', '198.51.100.1');
    $unknown = otpSend($therapist->id, '71 654 321', '198.51.100.2');

    expect($known)->toEqual($unknown)->and($known->status)->toBe(SendBookingOtpResult::SENT);
    Queue::assertPushed(SendBookingOtpJob::class, 2);
});

// ─── Booking OTP template (review fix 1) ───────────────────────────────────

it('picks the booking template for the app locale and never the password reset one', function (string $locale, string $sid): void {
    $therapist = otpTherapist();
    app()->setLocale($locale);
    Queue::fake([SendBookingOtpJob::class]);

    otpSend($therapist->id, '71 123 456');

    $job = Queue::pushed(SendBookingOtpJob::class)->sole();
    $job->handle($this->channel);

    expect($job->contentSid)->toBe($sid)
        ->and($this->channel->sent[0]->contentSid)->toBe($sid)
        ->and($this->channel->sent[0]->contentSid)->not->toBe('HXpasswordresetotp00000000000000')
        ->and($this->channel->sent[0]->variables)->toBe(['1' => $job->code]);
})->with([
    'English' => ['en', 'HXbookingotpen000000000000000000'],
    'Arabic' => ['ar', 'HXbookingotpar000000000000000000'],
    'unsupported locale falls back to English' => ['fr', 'HXbookingotpen000000000000000000'],
]);

it('returns unavailable and reports once when the template for the locale is missing', function (string $locale, string $emptyKey): void {
    $therapist = otpTherapist();
    app()->setLocale($locale);
    config()->set('services.twilio.whatsapp_booking_otp_template_'.$emptyKey, '');
    $reports = 0;
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$reports): void {
        $reports += $e->message === 'booking.otp_template_missing' ? 1 : 0;
    });
    Queue::fake([SendBookingOtpJob::class]);

    foreach (['71 123 456', '71 654 321', '71 111 222'] as $phone) {
        expect(otpSend($therapist->id, $phone)->status)->toBe(SendBookingOtpResult::UNAVAILABLE);
    }

    Queue::assertNothingPushed();
    expect(BookingOtp::query()->count())->toBe(0)
        ->and($reports)->toBe(1)
        ->and(\Illuminate\Support\Facades\DB::table('system_errors')->count())->toBe(1);

    // Nothing was counted against the limits while closed.
    config()->set('services.twilio.whatsapp_booking_otp_template_'.$emptyKey, 'HXrestored0000000000000000000000');
    expect(otpSend($therapist->id, '71 123 456')->status)->toBe(SendBookingOtpResult::SENT);
})->with([
    'English missing' => ['en', 'en'],
    'Arabic missing, English set: no fallback' => ['ar', 'ar'],
]);

it('still sends with no template when the channel is log', function (): void {
    $therapist = otpTherapist();
    config()->set('services.message_channel', 'log');
    config()->set('services.twilio.whatsapp_booking_otp_template_en', '');
    Queue::fake([SendBookingOtpJob::class]);

    expect(otpSend($therapist->id, '71 123 456')->status)->toBe(SendBookingOtpResult::SENT)
        ->and(Queue::pushed(SendBookingOtpJob::class)->sole()->contentSid)->toBeNull();
});

// ─── 7.3 Limits ────────────────────────────────────────────────────────────

it('enforces a 60 second cooldown per phone', function (): void {
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    expect(otpSend($therapist->id, '71 123 456')->status)->toBe(SendBookingOtpResult::SENT);

    $limited = otpSend($therapist->id, '71 123 456', '198.51.100.50');
    expect($limited->status)->toBe(SendBookingOtpResult::RATE_LIMITED)
        ->and($limited->retryAfterSeconds)->toBeGreaterThan(0)->toBeLessThanOrEqual(60);

    $this->travel(61)->seconds();

    expect(otpSend($therapist->id, '71 123 456')->status)->toBe(SendBookingOtpResult::SENT);
    Queue::assertPushed(SendBookingOtpJob::class, 2);
});

it('allows 3 sends per phone per hour, across therapists, then resets', function (): void {
    $a = otpTherapist();
    $b = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    foreach ([$a, $b, $a] as $i => $therapist) {
        expect(otpSend($therapist->id, '71 123 456', "198.51.100.{$i}")->status)->toBe(SendBookingOtpResult::SENT);
        $this->travel(61)->seconds();
    }

    $limited = otpSend($b->id, '71 123 456', '198.51.100.99');
    expect($limited->status)->toBe(SendBookingOtpResult::RATE_LIMITED)
        ->and($limited->retryAfterSeconds)->toBeGreaterThan(60);

    $this->travel(1)->hours();

    expect(otpSend($b->id, '71 123 456')->status)->toBe(SendBookingOtpResult::SENT);
});

it('allows 6 sends per phone per day, then blocks the 7th until the day runs out', function (): void {
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    foreach (range(1, 6) as $n) {
        expect(otpSend($therapist->id, '71 123 456', "198.51.100.{$n}")->status)->toBe(SendBookingOtpResult::SENT);
        $this->travel(61)->seconds();

        // The hourly cap of 3 resets here; only the daily cap is left in the way.
        if ($n % 3 === 0) {
            $this->travel(1)->hours();
        }
    }

    $seventh = otpSend($therapist->id, '71 123 456', '198.51.100.77');

    expect($seventh->status)->toBe(SendBookingOtpResult::RATE_LIMITED)
        ->and($seventh->retryAfterSeconds)->toBeGreaterThan(3600);
    Queue::assertPushed(SendBookingOtpJob::class, 6);

    $this->travel(24)->hours();

    expect(otpSend($therapist->id, '71 123 456', '198.51.100.78')->status)->toBe(SendBookingOtpResult::SENT);
});

it('allows 10 sends per IP per hour, then resets', function (): void {
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    for ($i = 0; $i < (int) config('booking.otp_per_ip_per_hour'); $i++) {
        expect(otpSend($therapist->id, '71'.str_pad((string) $i, 6, '0', STR_PAD_LEFT))->status)->toBe(SendBookingOtpResult::SENT);
    }

    expect(otpSend($therapist->id, '71 999 999')->status)->toBe(SendBookingOtpResult::RATE_LIMITED)
        ->and(otpSend($therapist->id, '71 999 999', '198.51.100.200')->status)->toBe(SendBookingOtpResult::SENT);

    $this->travel(1)->hours();

    expect(otpSend($therapist->id, '71 999 998')->status)->toBe(SendBookingOtpResult::SENT);
});

it('does not count invalid attempts against the limits', function (): void {
    $therapist = otpTherapist();
    Queue::fake([SendBookingOtpJob::class]);

    for ($i = 0; $i < 12; $i++) {
        otpSend($therapist->id, '01 123 456');
    }

    expect(otpSend($therapist->id, '71 654 321')->status)->toBe(SendBookingOtpResult::SENT);
});
