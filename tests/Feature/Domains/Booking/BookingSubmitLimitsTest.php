<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Support\BookingRateLimits;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/**
 * Spec 15.2 and 15.3: the submit limits count what was created, the attempts cap counts every submit,
 * a new patient has one live pending request, and a returning patient has the therapist's upcoming
 * bookings setting.
 */
function limitsPhone(int $n): string
{
    return sprintf('71 %03d %03d', 100 + $n, 200 + $n);
}

/** A returning patient's submit with the given file number. */
function limitsReturning(App\Domains\Users\Models\User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $fileNumber, array $overrides = []): R
{
    return createRequestSubmit($therapist, $location, array_merge([
        'patientType' => BookingPatientType::Returning,
        'fileNumber' => $fileNumber,
        'fullName' => null,
    ], $overrides));
}

// ─── 3A: created counters ──────────────────────────────────────────────────

it('keeps the limit numbers in config with the agreed defaults', function (): void {
    expect(config('booking.submit_created_per_ip_per_day'))->toBe(10)
        ->and(config('booking.submit_per_phone_per_day'))->toBe(5)
        ->and(config('booking.submit_attempts_per_ip_per_hour'))->toBe(30)
        ->and(config('booking.otp_per_phone_per_day'))->toBe(6)
        ->and(config('booking.otp_per_phone_per_hour'))->toBe(3)
        ->and(config('booking.otp_per_ip_per_hour'))->toBe(10)
        ->and(config('booking.slots_per_ip_per_minute'))->toBe(60)
        ->and(config('booking.manage_per_ip_per_minute'))->toBe(30)
        ->and(config('booking.file_match_fails_per_phone_per_hour'))->toBe(5)
        ->and(config('booking.file_match_fails_per_ip_per_hour'))->toBe(10)
        ->and(config('booking.route_throttle_per_minute'))->toBe(120);
});

it('does not spend the created counters on a failed file match, and spends them on a created request', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    $patient = createRequestPatient($therapist, '71 123 456');
    $phone = createRequestPhone($therapist, '71 123 456');
    $ipHash = BookingRateLimits::ipHash('198.51.100.20');

    $miss = limitsReturning($therapist, $location, 'P-9999', ['ip' => '198.51.100.20']);

    expect($miss->status)->toBe(R::FILE_NOT_FOUND)
        ->and(RateLimiter::attempts(BookingRateLimits::createdIpKey($ipHash)))->toBe(0)
        ->and(RateLimiter::attempts(BookingRateLimits::createdPhoneKey($phone->hash)))->toBe(0)
        ->and(RateLimiter::attempts(BookingRateLimits::attemptsKey($ipHash)))->toBe(1);

    $hit = limitsReturning($therapist, $location, $patient->file_no, ['ip' => '198.51.100.20']);

    expect($hit->status)->toBe(R::CONFIRMED)
        ->and(RateLimiter::attempts(BookingRateLimits::createdIpKey($ipHash)))->toBe(1)
        ->and(RateLimiter::attempts(BookingRateLimits::createdPhoneKey($phone->hash)))->toBe(1)
        ->and(RateLimiter::attempts(BookingRateLimits::attemptsKey($ipHash)))->toBe(2);
});

it('gives the places back for every outcome that creates nothing', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    $phone = createRequestPhone($therapist, '71 123 456');
    $ipHash = BookingRateLimits::ipHash('198.51.100.21');

    expect(createRequestSubmit($therapist, $location, ['ip' => '198.51.100.21'])->status)->toBe(R::PENDING)
        ->and(createRequestSubmit($therapist, $location, ['ip' => '198.51.100.21', 'startTime' => '14:00'])->status)->toBe(R::PENDING_LIMIT)
        ->and(createRequestSubmit($therapist, $location, ['ip' => '198.51.100.21', 'startTime' => '16:00'])->status)->toBe(R::PENDING_LIMIT)
        ->and(RateLimiter::attempts(BookingRateLimits::createdIpKey($ipHash)))->toBe(1)
        ->and(RateLimiter::attempts(BookingRateLimits::createdPhoneKey($phone->hash)))->toBe(1)
        ->and(RateLimiter::attempts(BookingRateLimits::attemptsKey($ipHash)))->toBe(3);
});

it('limits created requests to ten per IP per day and counts slot taken and pending limit answers for nothing', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [10]);
    $ip = '198.51.100.30';

    foreach (range(1, 9) as $n) {
        createRequestPhone($therapist, limitsPhone($n));
        expect(createRequestSubmit($therapist, $location, ['ip' => $ip])->status)->toBe(R::PENDING);
    }

    // Slot gone: nothing is created, so nothing is spent.
    createRequestPhone($therapist, limitsPhone(50));
    foreach (range(1, 5) as $_) {
        expect(createRequestSubmit($therapist, $location, ['ip' => $ip, 'startTime' => '03:00'])->status)->toBe(R::SLOT_UNAVAILABLE);
    }

    expect(createRequestSubmit($therapist, $location, ['ip' => $ip])->status)->toBe(R::PENDING);

    createRequestPhone($therapist, limitsPhone(51));
    $eleventh = createRequestSubmit($therapist, $location, ['ip' => $ip]);

    expect($eleventh->status)->toBe(R::RATE_LIMITED)
        ->and($eleventh->retryAfterSeconds)->toBeGreaterThan(3600)->toBeLessThanOrEqual(86400)
        ->and(BookingRequest::query()->count())->toBe(10);

    // Another IP is unaffected, and the same IP is allowed again after the day.
    expect(createRequestSubmit($therapist, $location, ['ip' => '198.51.100.31'])->status)->toBe(R::PENDING);

    $this->travel(25)->hours();

    createRequestPhone($therapist, limitsPhone(52));
    expect(createRequestSubmit($therapist, $location, ['ip' => $ip, 'date' => '2026-11-06'])->status)->toBe(R::PENDING);
});

it('blocks submit_per_phone_per_day across therapists', function (): void {
    config()->set('booking.submit_per_phone_per_day', 2);
    $statuses = [];

    foreach (range(1, 3) as $_) {
        [$therapist, [$location]] = createRequestSetUp();
        createRequestPhone($therapist, '71 123 456');
        $statuses[] = createRequestSubmit($therapist, $location)->status;
    }

    expect($statuses)->toBe([R::PENDING, R::PENDING, R::RATE_LIMITED]);

    // Another phone is unaffected.
    createRequestPhone($therapist, '71 999 888');

    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);

    // The same phone is allowed again after the day. (createRequestSetUp resets the clock, so it comes first.)
    [$next, [$nextLocation]] = createRequestSetUp();
    createRequestPhone($next, '71 123 456');
    $this->travel(25)->hours();

    expect(createRequestSubmit($next, $nextLocation, ['date' => '2026-11-06'])->status)->toBe(R::PENDING);
});

it('uses five created requests per phone per day by default, direct confirms included', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 10], [10]);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    $statuses = [];

    foreach (['08:00', '09:00', '10:00', '11:00', '12:00', '13:00'] as $time) {
        $statuses[] = limitsReturning($therapist, $location, $patient->file_no, ['startTime' => $time])->status;
    }

    expect($statuses)->toBe([R::CONFIRMED, R::CONFIRMED, R::CONFIRMED, R::CONFIRMED, R::CONFIRMED, R::RATE_LIMITED]);
});

it('blocks the attempts cap after thirty attempts, failed matches included', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    $ip = '198.51.100.40';

    foreach (range(1, 30) as $_) {
        expect(limitsReturning($therapist, $location, 'P-9999', ['ip' => $ip])->status)->toBe(R::FILE_NOT_FOUND);
    }

    $blocked = limitsReturning($therapist, $location, 'P-9999', ['ip' => $ip]);

    expect($blocked->status)->toBe(R::RATE_LIMITED)
        ->and($blocked->retryAfterSeconds)->toBeGreaterThan(0)->toBeLessThanOrEqual(3600)
        ->and(RateLimiter::attempts(BookingRateLimits::createdIpKey(BookingRateLimits::ipHash($ip))))->toBe(0);

    expect(limitsReturning($therapist, $location, 'P-9999', ['ip' => '198.51.100.41'])->status)->toBe(R::FILE_NOT_FOUND);

    $this->travel(61)->minutes();

    expect(limitsReturning($therapist, $location, 'P-9999', ['ip' => $ip])->status)->toBe(R::FILE_NOT_FOUND);
});

it('does not spend the attempts cap on a bot, a failed bot check or an invalid form', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    createRequestPhone($therapist);
    $ip = '198.51.100.42';

    createRequestSubmit($therapist, $location, ['ip' => $ip, 'honeypot' => 'spam']);
    createRequestSubmit($therapist, $location, ['ip' => $ip, 'consent' => false]);

    expect(RateLimiter::attempts(BookingRateLimits::attemptsKey(BookingRateLimits::ipHash($ip))))->toBe(0);
});

it('hands out a place in the created counters only once when one place is left', function (): void {
    config()->set('booking.submit_created_per_ip_per_day', 3);
    $ipHash = BookingRateLimits::ipHash('198.51.100.50');

    expect(BookingRateLimits::spendCreatedIp($ipHash))->toBeTrue()
        ->and(BookingRateLimits::spendCreatedIp($ipHash))->toBeTrue()
        ->and(BookingRateLimits::spendCreatedIp($ipHash))->toBeTrue()
        ->and(BookingRateLimits::spendCreatedIp($ipHash))->toBeFalse()
        ->and(BookingRateLimits::spendCreatedIp($ipHash))->toBeFalse()
        ->and(RateLimiter::attempts(BookingRateLimits::createdIpKey($ipHash)))->toBe(3);

    BookingRateLimits::refundCreatedIp($ipHash);

    expect(BookingRateLimits::spendCreatedIp($ipHash))->toBeTrue()
        ->and(BookingRateLimits::spendCreatedIp($ipHash))->toBeFalse();
});

it('never takes a refund below zero', function (): void {
    $ipHash = BookingRateLimits::ipHash('198.51.100.51');

    BookingRateLimits::refundCreatedIp($ipHash);
    BookingRateLimits::refundCreatedIp($ipHash);

    expect(RateLimiter::attempts(BookingRateLimits::createdIpKey($ipHash)))->toBe(0);
});

// ─── 3B: per-therapist rules ───────────────────────────────────────────────

it('blocks a new patient second submit while one is pending, and allows it again after a reject, an expiry or a cancel', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    createRequestPhone($therapist, '71 123 456');

    $first = createRequestSubmit($therapist, $location);

    expect($first->status)->toBe(R::PENDING)
        ->and(createRequestSubmit($therapist, $location, ['startTime' => '12:00'])->status)->toBe(R::PENDING_LIMIT);

    foreach ([BookingRequestStatus::Rejected, BookingRequestStatus::Expired, BookingRequestStatus::CancelledByPatient] as $n => $ended) {
        BookingRequest::query()->where('status', BookingRequestStatus::Pending->value)->update(['status' => $ended->value]);

        $again = createRequestSubmit($therapist, $location, ['startTime' => ['12:00', '14:00', '16:00'][$n]]);

        expect($again->status)->toBe(R::PENDING)
            ->and(createRequestSubmit($therapist, $location, ['startTime' => '18:00'])->status)->toBe(R::PENDING_LIMIT);
    }
});

function limitsSubmitNew(string $slug): Illuminate\Testing\TestResponse
{
    test()->get("/book/{$slug}");
    test()->post("/book/{$slug}/type", ['patient_type' => 'new']);
    test()->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);

    return publicFlowNewDetails($slug, 'Someone New', '71 123 456');
}

it('shows the new patient the pending limit message', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [3]);
    $review = ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''];

    limitsSubmitNew($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->post("/book/{$slug}/review", $review)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    // Codes off: the typed number gets the answer on the details step, as the submit would give it.
    $this->flushSession();

    limitsSubmitNew($slug)->assertOk()
        ->assertSee('You already have a request waiting')
        ->assertSee('The clinic will contact you to confirm it.')
        ->assertDontSee('for this clinic');
});

it('stops a returning patient at the setting value and allows another after one is cancelled', function (int $setting): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => $setting], [1]);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    $times = ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00'];

    foreach (array_slice($times, 0, $setting) as $time) {
        expect(limitsReturning($therapist, $location, $patient->file_no, ['startTime' => $time])->status)->toBe(R::CONFIRMED);
    }

    expect(limitsReturning($therapist, $location, $patient->file_no, ['startTime' => $times[$setting]])->status)->toBe(R::UPCOMING_LIMIT)
        ->and(AppointmentSchedule::query()->count())->toBe($setting);

    AppointmentSchedule::query()->orderBy('id')->first()->update(['status' => 'cancelled']);

    expect(limitsReturning($therapist, $location, $patient->file_no, ['startTime' => $times[$setting]])->status)->toBe(R::CONFIRMED);
})->with([1, 4]);

it('follows a changed setting straight away', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 1], [1]);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    expect(limitsReturning($therapist, $location, $patient->file_no, ['startTime' => '08:00'])->status)->toBe(R::CONFIRMED)
        ->and(limitsReturning($therapist, $location, $patient->file_no, ['startTime' => '09:00'])->status)->toBe(R::UPCOMING_LIMIT);

    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['max_upcoming_per_phone' => 2]);

    expect(limitsReturning($therapist, $location, $patient->file_no, ['startTime' => '09:00'])->status)->toBe(R::CONFIRMED);
});

it('counts online appointments only, as it did before the setting was on the tab', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 1], [1]);
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');

    // A manual appointment of the same patient does not use up the online allowance.
    availabilityAppointment($therapist, $location, '2026-11-10', '10:00', 45, ['patient_id' => $patient->id]);

    expect(limitsReturning($therapist, $location, $patient->file_no)->status)->toBe(R::CONFIRMED);
});

// ─── 3A.6: route throttle ──────────────────────────────────────────────────

it('throttles the public booking routes per IP as a backstop', function (): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.route_throttle_per_minute', 3);

    foreach (range(1, 3) as $_) {
        $this->get("/book/{$slug}")->assertOk();
    }

    $this->get("/book/{$slug}")->assertStatus(429);
    $this->get('/booking/'.str_repeat('a', 48))->assertStatus(429);

    $this->travel(61)->seconds();

    $this->get("/book/{$slug}")->assertOk();
});

it('leaves a normal pass through the flow far below the route throttle', function (): void {
    expect(config('booking.route_throttle_per_minute'))->toBeGreaterThanOrEqual(60);
});
