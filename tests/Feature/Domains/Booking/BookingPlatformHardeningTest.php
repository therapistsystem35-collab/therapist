<?php

declare(strict_types=1);

use App\Domains\Booking\BookingServiceProvider;
use App\Domains\Booking\Support\BookingConfigGuard;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Therapists\Models\TherapistLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/**
 * Part B lane 2: the production boot guard (B4, B5) and the rate limit fixes (B6).
 */
beforeEach(function (): void {
    $this->argv = $_SERVER['argv'] ?? [];
});

afterEach(function (): void {
    $_SERVER['argv'] = $this->argv;
    app()->detectEnvironment(fn () => 'testing');
});

/**
 * Production with booking on, every secret set and codes off: a valid setup, changed per test.
 */
function guardProduction(string $command = 'queue:work'): void
{
    $_SERVER['argv'] = ['artisan', $command];
    config()->set('booking.enabled', true);
    config()->set('booking.otp_enabled', false);
    config()->set('booking.allowed_country_codes', '*');
    config()->set('booking.phone_hash_key', 'phone-key');
    config()->set('booking.manage_token_key', 'manage-key');
    config()->set('booking.ip_hash_key', 'ip-key');
    config()->set('booking.code_hash_key', 'code-key');
    app()->detectEnvironment(fn () => 'production');
}

// ─── B4, B5: production boot guard ─────────────────────────────────────────

it('boots production with booking on and every secret set', function (): void {
    guardProduction();

    BookingConfigGuard::check(app());

    expect(BookingConfigGuard::problems())->toBe([]);
});

it('refuses to boot production with a booking secret missing, naming each one', function (): void {
    guardProduction();
    config()->set('booking.phone_hash_key', '');
    config()->set('booking.ip_hash_key', null);

    expect(fn () => (new BookingServiceProvider(app()))->boot())
        ->toThrow(RuntimeException::class, 'Missing secret: BOOKING_PHONE_HASH_KEY, BOOKING_IP_HASH_KEY.');
});

it('refuses to boot production with codes on for every country', function (): void {
    guardProduction();
    config()->set('booking.otp_enabled', true);

    expect(fn () => BookingConfigGuard::check(app()))->toThrow(RuntimeException::class, 'BOOKING_ALLOWED_COUNTRIES');

    config()->set('booking.allowed_country_codes', ['LB']);
    BookingConfigGuard::check(app());

    expect(BookingConfigGuard::problems())->toBe([]);
});

it('never stops the app while booking is off or outside production', function (): void {
    guardProduction();
    config()->set('booking.manage_token_key', '');
    config()->set('booking.otp_enabled', true);
    config()->set('booking.enabled', false);

    BookingConfigGuard::check(app());

    config()->set('booking.enabled', true);
    app()->detectEnvironment(fn () => 'staging');

    BookingConfigGuard::check(app());

    expect(BookingConfigGuard::problems())->toHaveCount(2);
});

it('lets the deploy commands run so the env can be fixed', function (string $command): void {
    guardProduction($command);
    config()->set('booking.manage_token_key', '');

    BookingConfigGuard::check(app());

    expect(BookingConfigGuard::problems())->not->toBe([]);
})->with(['config:cache', 'config:clear', 'migrate', 'optimize', 'down', 'up', 'package:discover']);

// ─── B6: rate limits ───────────────────────────────────────────────────────

it('keys the booking route throttle on the hashed IP, never the raw one', function (): void {
    $limit = RateLimiter::limiter('booking-public')(Request::create('/book/x', server: ['REMOTE_ADDR' => '198.51.100.9']));

    expect($limit->key)->toBe('booking-route:'.BookingRateLimits::ipHash('198.51.100.9'))
        ->and($limit->key)->not->toContain('198.51.100.9')
        ->and($limit->maxAttempts)->toBe((int) config('booking.route_throttle_per_minute'));
});

it('answers a disabled booking link with 404 before the throttle counts it', function (): void {
    config()->set('booking.enabled', false);
    config()->set('booking.route_throttle_per_minute', 1);

    foreach (range(1, 3) as $ignored) {
        $this->get('/book/some-clinic')->assertNotFound();
        $this->get('/booking/'.str_repeat('a', 48))->assertNotFound();
    }

    // The same limit with the feature on: the second page is refused.
    [, , $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}")->assertOk();
    $this->get("/book/{$slug}")->assertStatus(429);
});

it('counts the landing page in the slot listing limit and answers with the neutral notice', function (): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.slots_per_ip_per_minute', 2);

    $this->get("/book/{$slug}")->assertOk();
    $this->get("/book/{$slug}")->assertOk();

    assertBookingNotice($this->get("/book/{$slug}")->assertStatus(429), 'rate_limited_slots');
});

it('counts the location step in the same bucket as the date and time step', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);
    config()->set('booking.slots_per_ip_per_minute', 1);

    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect(route('booking.public.location', ['slug' => $slug]));
    $this->get("/book/{$slug}/location")->assertOk();

    assertBookingNotice($this->get("/book/{$slug}/location")->assertStatus(429), 'rate_limited_slots');

    $this->post("/book/{$slug}/location", ['location_id' => TherapistLocation::query()->value('id')])
        ->assertRedirect(route('booking.public.time', ['slug' => $slug]));
    $this->get("/book/{$slug}/time")->assertStatus(429);
});

it('gives no extra place when a refund lands on a counter that already expired', function (): void {
    config()->set('booking.submit_created_per_ip_per_day', 1);
    $ipHash = BookingRateLimits::ipHash('198.51.100.52');

    expect(BookingRateLimits::spendCreatedIp($ipHash))->toBeTrue();

    $this->travel(1)->days();
    $this->travel(1)->seconds();
    BookingRateLimits::refundCreatedIp($ipHash);

    expect(RateLimiter::attempts(BookingRateLimits::createdIpKey($ipHash)))->toBe(0)
        ->and(BookingRateLimits::spendCreatedIp($ipHash))->toBeTrue()
        ->and(BookingRateLimits::spendCreatedIp($ipHash))->toBeFalse();
});

it('gives back exactly one place per refund', function (): void {
    config()->set('booking.submit_per_phone_per_day', 3);
    $phoneHash = hash('sha256', 'refund-phone');

    expect(BookingRateLimits::spendCreatedPhone($phoneHash))->toBeTrue()
        ->and(BookingRateLimits::spendCreatedPhone($phoneHash))->toBeTrue();

    BookingRateLimits::refundCreatedPhone($phoneHash);
    BookingRateLimits::refundCreatedPhone($phoneHash);
    BookingRateLimits::refundCreatedPhone($phoneHash);

    expect(RateLimiter::attempts(BookingRateLimits::createdPhoneKey($phoneHash)))->toBe(0);
});
