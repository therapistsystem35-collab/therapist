<?php

declare(strict_types=1);

use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Services\BookingManageLinkService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| B11: the manage link (spec 13, 15.4.7 and 8). Looked up by the sha256 of the token through the unique
| index, never compared in PHP. Unknown and past its days are one answer: same status, same headers, same
| page, the same single query. Every answer, errors and redirects included, is private: noindex, no
| referrer, no cache.
*/

if (! function_exists('lookupPrivateHeaders')) {
    function lookupPrivateHeaders(TestResponse $response): void
    {
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer');
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
    }
}

if (! function_exists('lookupHeaders')) {
    /**
     * Every header but the clock, the session cookie and the route throttle's running count (it moves with
     * every request from the IP, whatever the token), nonces blanked.
     *
     * @return array<string, mixed>
     */
    function lookupHeaders(TestResponse $response): array
    {
        $headers = $response->headers->all();
        unset($headers['date'], $headers['set-cookie'], $headers['x-ratelimit-remaining']);
        ksort($headers);

        return array_map(fn (array $values): array => array_map(fn ($v) => preg_replace("/'nonce-[^']*'/", "'nonce-'", (string) $v), $values), $headers);
    }
}

if (! function_exists('lookupBody')) {
    function lookupBody(TestResponse $response, string $token): string
    {
        return (string) preg_replace('/(nonce|_token|content)="[^"]*"/', '$1=""', str_replace($token, 'TOKEN', (string) $response->getContent()));
    }
}

if (! function_exists('lookupPending')) {
    /**
     * @return array{0: string, 1: BookingRequest}
     */
    function lookupPending(App\Domains\Users\Models\User $therapist, App\Domains\Therapists\Models\TherapistLocation $location, string $phone = '71 123 456', string $time = '10:00'): array
    {
        createRequestPhone($therapist, $phone);
        $result = createRequestSubmit($therapist, $location, ['startTime' => $time]);
        expect($result->status)->toBe(R::PENDING);

        return [(string) $result->plainToken, $result->request];
    }
}

it('answers an unknown token and one past its days with the same status, headers and page on every manage route', function (string $method, string $suffix): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    [$valid] = lookupPending($therapist, $location, '71 111 111', '12:00');
    [$expired, $request] = lookupPending($therapist, $location);
    BookingRequest::query()->whereKey($request->id)->update(['status' => BookingRequestStatus::Rejected->value, 'decided_at' => now()->subDays(8)]);
    $unknown = substr(str_repeat('Zq9_', 12), 0, 48);

    $gone = $this->call($method, "/booking/{$expired}{$suffix}");
    $none = $this->call($method, "/booking/{$unknown}{$suffix}");
    $live = $this->call($method, "/booking/{$valid}{$suffix}");

    expect($gone->status())->toBe(404)->and($none->status())->toBe(404)
        ->and(lookupHeaders($gone))->toBe(lookupHeaders($none))
        ->and(lookupBody($gone, $expired))->toBe(lookupBody($none, $unknown));
    $gone->assertSee('This link is not active');

    foreach ([$gone, $none, $live] as $response) {
        lookupPrivateHeaders($response);
    }

    expect($live->status())->not->toBe(404);
})->with([
    'page' => ['GET', ''],
    'cancel confirm' => ['GET', '/cancel/request'],
    'cancel' => ['POST', '/cancel/request'],
    'calendar' => ['GET', '/calendar/google'],
]);

it('treats every way a link runs out like an unknown token', function (Closure $expire): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    [$token, $request] = lookupPending($therapist, $location);
    $expire($request, $this);

    $gone = $this->get("/booking/{$token}");
    $none = $this->get('/booking/'.str_repeat('Q', 48));

    expect($gone->status())->toBe(404)
        ->and(lookupHeaders($gone))->toBe(lookupHeaders($none))
        ->and(lookupBody($gone, $token))->toBe(lookupBody($none, str_repeat('Q', 48)));
})->with([
    'pending past its expiry and its days' => [fn (BookingRequest $r) => BookingRequest::query()->whereKey($r->id)->update(['expires_at' => now()->subDays(8)])],
    'expired' => [fn (BookingRequest $r) => BookingRequest::query()->whereKey($r->id)->update(['status' => BookingRequestStatus::Expired->value, 'decided_at' => now()->subDays(8)])],
    'cancelled by the patient' => [fn (BookingRequest $r) => BookingRequest::query()->whereKey($r->id)->update(['status' => BookingRequestStatus::CancelledByPatient->value, 'decided_at' => now()->subDays(8)])],
    'void' => [fn (BookingRequest $r) => BookingRequest::query()->whereKey($r->id)->update(['status' => BookingRequestStatus::Void->value, 'decided_at' => now()->subDays(8)])],
    'therapist gone' => [fn (BookingRequest $r) => App\Domains\Users\Models\User::query()->whereKey($r->therapist_id)->delete()],
]);

it('treats a confirmed appointment past its days like an unknown token', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    $token = (string) createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null])->plainToken;

    $this->get("/booking/{$token}")->assertOk();
    $this->travel(12)->days();

    $gone = $this->get("/booking/{$token}");
    $none = $this->get('/booking/'.str_repeat('Q', 48));

    expect($gone->status())->toBe(404)->and(lookupHeaders($gone))->toBe(lookupHeaders($none))
        ->and(lookupBody($gone, $token))->toBe(lookupBody($none, str_repeat('Q', 48)));
});

it('looks a link past its days up with the same single query as an unknown token', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $request] = lookupPending($therapist, $location);
    BookingRequest::query()->whereKey($request->id)->update(['status' => BookingRequestStatus::Rejected->value, 'decided_at' => now()->subDays(8)]);
    $links = app(BookingManageLinkService::class);

    $queries = function (string $token) use ($links): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $state = $links->viewFor($token)->state;
        DB::disableQueryLog();

        return [$state, array_map(fn (array $q): string => $q['query'], DB::getQueryLog())];
    };

    [$goneState, $gone] = $queries($token);
    [$noneState, $none] = $queries(str_repeat('Q', 48));

    expect($goneState)->toBe(ManageLinkView::GONE)->and($noneState)->toBe(ManageLinkView::GONE)
        ->and($gone)->toHaveCount(1)->and($gone)->toBe($none)
        ->and($gone[0])->toContain('"manage_token_hash" = ?');
});

it('keeps the private headers on redirects and the limit page', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token] = lookupPending($therapist, $location);

    // Not cancellable as an appointment: back to the page.
    lookupPrivateHeaders($this->get("/booking/{$token}/cancel/appointment")->assertRedirect(route('booking.manage.show', ['token' => $token])));
    lookupPrivateHeaders($this->post("/booking/{$token}/cancel/request")->assertRedirect(route('booking.manage.show', ['token' => $token])));

    config()->set('booking.manage_per_ip_per_minute', 1);
    App\Domains\Booking\Support\BookingRateLimits::attemptManage(App\Domains\Booking\Support\BookingRateLimits::ipHash('127.0.0.1'));
    lookupPrivateHeaders($this->get("/booking/{$token}")->assertStatus(429));
    lookupPrivateHeaders($this->get("/booking/{$token}/cancel/request")->assertStatus(429));
});

it('keeps the private headers on a server error', function (): void {
    createRequestSetUp();
    $this->mock(App\Domains\Booking\Interface\IBookingRequestRepository::class)->shouldReceive('findByTokenHash')->andThrow(new RuntimeException('boom'));

    lookupPrivateHeaders($this->get('/booking/'.str_repeat('Q', 48))->assertStatus(500));
});

it('keeps the private headers on the route throttle answer', function (): void {
    createRequestSetUp();
    config()->set('booking.route_throttle_per_minute', 1);

    $this->get('/booking/'.str_repeat('Q', 48));

    lookupPrivateHeaders($this->get('/booking/'.str_repeat('Q', 48))->assertStatus(429));
});

it('keeps the private headers on the appointment link throttle answer', function (): void {
    config()->set('appointment_links.per_minute', 1);

    $this->get('/map/'.str_repeat('Q', 22));

    lookupPrivateHeaders($this->get('/map/'.str_repeat('Q', 22))->assertStatus(429));
});
