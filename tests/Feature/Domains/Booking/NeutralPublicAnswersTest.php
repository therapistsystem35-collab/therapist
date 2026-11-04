<?php

declare(strict_types=1);

use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Jobs\NotifyTherapistOfBookingRequestJob;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| Part B lane 1: no public answer tells whether a phone has a request waiting, reached a limit or has
| strikes before the phone is proven (spec 15.4 item 1, edges 25, 55), and old name links never drop a form.
*/

if (! function_exists('neutralToReview')) {
    function neutralToReview(string $slug, string $phone, string $name = 'Rami Khoury'): void
    {
        publicFlowPickSlot($slug);
        publicFlowNewDetails($slug, $name, $phone)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
        test()->get("/book/{$slug}/review")->assertOk();
    }
}

if (! function_exists('neutralSubmit')) {
    function neutralSubmit(string $slug, array $extra = []): Illuminate\Testing\TestResponse
    {
        return test()->post("/book/{$slug}/review", array_merge(['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''], $extra));
    }
}

if (! function_exists('neutralDoneScreen')) {
    /**
     * The done screen of one booking from a fresh browser: what it says and carries, and the manage token it shows.
     *
     * @return array{0: string, 1: ?string}
     */
    function neutralDoneScreen(string $slug, string $phone, array $extra = []): array
    {
        test()->flushSession();
        neutralToReview($slug, $phone);
        neutralSubmit($slug, $extra)->assertRedirect(route('booking.public.done', ['slug' => $slug]));
        $page = test()->get("/book/{$slug}/done")->assertOk();
        $screen = (string) json_encode(bookingScreen($page), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [$screen, neutralManageToken($page)];
    }
}

if (! function_exists('neutralNormalise')) {
    /**
     * Token values (manage links, the result's token and key) replaced by a placeholder, so two screens
     * compare on everything else.
     */
    function neutralNormalise(string $screen): string
    {
        $screen = (string) preg_replace('#/booking/[A-Za-z0-9_-]{48}#', '/booking/TOKEN', $screen);

        return (string) preg_replace('/"(token|key)":"[^"]*"/', '"$1":"T"', $screen);
    }
}

if (! function_exists('neutralManageToken')) {
    function neutralManageToken(Illuminate\Testing\TestResponse $done): ?string
    {
        return preg_match('#/booking/([A-Za-z0-9_-]{48})#', (string) (bookingProps($done)['manageUrl'] ?? ''), $m) === 1 ? $m[1] : null;
    }
}

// ─── B1: the done screen of a duplicate, a limit and a bot ─────────────────

it('renders a real, a duplicate, a created per phone limit and a bot done screen identically apart from the token (B1, edge 55)', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [3]);
    config()->set('booking.submit_per_phone_per_day', 2);

    [$real, $realToken] = neutralDoneScreen($slug, '71 123 456');
    [$duplicate, $duplicateToken] = neutralDoneScreen($slug, '71 123 456');
    [$bot, $botToken] = neutralDoneScreen($slug, '71 777 888', ['website' => 'http://spam']);

    // A number that already made its two requests today, at other clinics.
    $limited = app(BookingPhoneService::class)->parse('71 555 666');
    BookingRateLimits::spendCreatedPhone($limited->hash);
    BookingRateLimits::spendCreatedPhone($limited->hash);
    [$daily, $dailyToken] = neutralDoneScreen($slug, '71 555 666');

    $request = BookingRequest::query()->sole();
    $realProps = json_decode($real, true)['props'];

    // The real screen keeps its manage link, length and directions; every decoy matches it.
    expect(BookingRequest::query()->count())->toBe(1)
        ->and($realProps['manageUrl'])->not->toBeEmpty()
        ->and($realProps['summary']['duration'])->toBe(60)
        ->and($realProps['summary']['directions'])->not->toBeEmpty()
        ->and(neutralNormalise($duplicate))->toBe(neutralNormalise($real))
        ->and(neutralNormalise($bot))->toBe(neutralNormalise($real))
        ->and(neutralNormalise($daily))->toBe(neutralNormalise($real));

    // Every decoy has the shape of a real token and is none of them; the real request's token never leaks.
    foreach ([$duplicateToken, $botToken, $dailyToken] as $decoy) {
        expect($decoy)->toMatch('/^[A-Za-z0-9_-]{48}$/')->not->toBe($realToken)
            ->and(BookingRequest::query()->where('manage_token_hash', hash('sha256', (string) $decoy))->exists())->toBeFalse();
    }

    expect(hash('sha256', (string) $realToken))->toBe($request->manage_token_hash)
        ->and($duplicate)->not->toContain((string) $realToken);
});

it('opens a decoy link on the very page an unknown token opens (B1)', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [3]);

    neutralDoneScreen($slug, '71 123 456');
    [, $decoy] = neutralDoneScreen($slug, '71 123 456');

    $opened = $this->get("/booking/{$decoy}");
    $unknown = $this->get('/booking/'.str_repeat('a', 48));

    expect(bookingScreen($opened->assertNotFound())['screen'])->toBe('manage-gone');
    expect($opened->status())->toBe($unknown->status())
        ->and(bookingScreen($opened))->toBe(bookingScreen($unknown));
});

it('finishes the booking after a decoy the way it does after a real request', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [3]);

    neutralDoneScreen($slug, '71 123 456');
    $realReview = $this->get("/book/{$slug}/review");

    neutralDoneScreen($slug, '71 123 456');
    $decoyReview = $this->get("/book/{$slug}/review");

    expect($decoyReview->status())->toBe($realReview->status())
        ->and($decoyReview->headers->get('Location'))->toBe($realReview->headers->get('Location'));
});

it('keeps one decoy link for one booking, as a replay keeps the real one', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(capacities: [3]);
    neutralDoneScreen($slug, '71 123 456');

    $this->flushSession();
    neutralToReview($slug, '71 123 456');
    $sentWith = session()->all();
    neutralSubmit($slug);
    $first = $this->get("/book/{$slug}/done");

    session()->flush();
    session()->put($sentWith);
    neutralSubmit($slug);

    expect(neutralManageToken($this->get("/book/{$slug}/done")))->toBe(neutralManageToken($first))
        ->and(BookingRequest::query()->where('therapist_id', $therapist->id)->count())->toBe(1);
});

it('answers a proven phone at the created per phone limit plainly, and an unproven one with a sent request', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    config()->set('booking.otp_enabled', true);
    config()->set('booking.submit_per_phone_per_day', 1);
    $phone = createRequestPhone($therapist, '71 123 456', otpVerified: true);
    BookingRateLimits::spendCreatedPhone($phone->hash);

    $proven = createRequestSubmit($therapist, $location);

    config()->set('booking.otp_enabled', false);
    session()->forget(App\Domains\Booking\Services\BookingOtpService::SESSION_PREFIX.$therapist->id);
    $unproven = createRequestSubmit($therapist, $location);

    expect($proven->status)->toBe(R::RATE_LIMITED)
        ->and($proven->retryAfterSeconds)->toBeGreaterThan(0)
        ->and($unproven->status)->toBe(R::DAILY_LIMIT_DISGUISED)
        ->and($unproven->created())->toBeFalse()
        ->and($unproven->plainToken)->toBeNull()
        ->and(BookingRequest::query()->count())->toBe(0)
        ->and(RateLimiter::attempts(BookingRateLimits::createdPhoneKey($phone->hash)))->toBe(1);
});

it('answers a taken time the same for a phone with a request waiting and for a fresh one', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    createRequestPhone($therapist, '71 123 456');
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);

    // 03:00 is outside the working hours: no phone can have it.
    $waiting = createRequestSubmit($therapist, $location, ['startTime' => '03:00']);
    createRequestPhone($therapist, '71 999 000');
    $fresh = createRequestSubmit($therapist, $location, ['startTime' => '03:00']);

    expect($waiting->status)->toBe(R::SLOT_UNAVAILABLE)->and($fresh->status)->toBe(R::SLOT_UNAVAILABLE)
        ->and(array_map(fn ($slot) => $slot->date.' '.$slot->startTime, $waiting->nextSlots))
        ->toBe(array_map(fn ($slot) => $slot->date.' '.$slot->startTime, $fresh->nextSlots));
});

it('puts the therapist notice of a new request on the queue, so a decoy and a real answer cost alike', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    Queue::fake([NotifyTherapistOfBookingRequestJob::class]);
    app()->setLocale('ar');
    createRequestPhone($therapist, '71 123 456');

    $result = createRequestSubmit($therapist, $location);

    expect($result->status)->toBe(R::PENDING)
        ->and(Notification::query()->where('type', 'booking_request')->count())->toBe(0);
    Queue::assertPushed(NotifyTherapistOfBookingRequestJob::class, fn (NotifyTherapistOfBookingRequestJob $job): bool => $job->bookingRequestId === $result->request->id && $job->locale === 'ar');

    // The duplicate queues nothing.
    createRequestSubmit($therapist, $location, ['startTime' => '14:00']);
    Queue::assertPushed(NotifyTherapistOfBookingRequestJob::class, 1);

    // The worker writes the notice in the language of the submit.
    app()->setLocale('en');
    Queue::pushed(NotifyTherapistOfBookingRequestJob::class)->first()->handle(app(App\Domains\Booking\Services\BookingNotificationService::class));

    expect(Notification::query()->where('type', 'booking_request')->sole()->message)->toContain('تشرين الثاني')
        ->and(app()->getLocale())->toBe('en');
});

// ─── B2: nothing about the phone before proof ──────────────────────────────

it('tells a struck new patient the link is paused, like everyone else, during a flood pause', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['strike_limit' => 1], [3]);
    config()->set('booking.link_pause_at', 1);
    createRequestPhone($therapist, '71 111 111');
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);

    $struck = app(BookingPhoneService::class)->parse('71 123 456');
    BookingStrike::factory()->create(['therapist_id' => $therapist->id, 'phone_hash' => $struck->hash]);

    createRequestPhone($therapist, '71 123 456');
    $paused = createRequestSubmit($therapist, $location, ['startTime' => '14:00']);
    createRequestPhone($therapist, '71 222 222');
    $other = createRequestSubmit($therapist, $location, ['startTime' => '14:00']);

    expect($paused->status)->toBe(R::LINK_PAUSED)->and($other->status)->toBe(R::LINK_PAUSED);
});

it('with codes on, sends a struck phone its code, and tells the strike only after the code is proved', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['strike_limit' => 1], otp: true);
    BookingStrike::factory()->create(['therapist_id' => $therapist->id, 'phone_hash' => app(BookingPhoneService::class)->parse('71 123 456')->hash]);
    Queue::fake([SendBookingOtpJob::class]);

    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    Queue::assertPushed(SendBookingOtpJob::class, 1);
    $code = Queue::pushed(SendBookingOtpJob::class)->last()->code;

    $this->post("/book/{$slug}/code", ['code' => $code === '111111' ? '222222' : '111111'])
        ->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    assertBookingNotice($this->post("/book/{$slug}/code", ['code' => $code])->assertOk(), 'blocked');
});

it('with codes on, tells a request already waiting only after the code is proved', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(capacities: [3], otp: true);
    createRequestPhone($therapist, '71 123 456', otpVerified: true);
    expect(createRequestSubmit($therapist, $location)->status)->toBe(R::PENDING);
    $this->flushSession();
    Queue::fake([SendBookingOtpJob::class]);

    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    $code = Queue::pushed(SendBookingOtpJob::class)->last()->code;

    assertBookingNotice($this->post("/book/{$slug}/code", ['code' => $code])->assertOk(), 'pending_limit');
    expect(BookingRequest::query()->count())->toBe(1);
});

it('gives a struck phone with a wrong file number the same neutral miss as an unknown phone', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['strike_limit' => 1]);
    createRequestPatient($therapist, '70 111 222');
    BookingStrike::factory()->create(['therapist_id' => $therapist->id, 'phone_hash' => app(BookingPhoneService::class)->parse('70 111 222')->hash]);

    $screen = function (string $phone) use ($slug): string {
        $this->flushSession();
        publicFlowPickSlot($slug, 'returning');
        publicFlowReturningDetails($slug, 'P-9999', $phone)->assertRedirect(route('booking.public.details', ['slug' => $slug]));

        $page = $this->get("/book/{$slug}/details")->assertOk();
        expect(bookingProps($page)['noMatch'])->toBeTrue();

        return json_encode(bookingScreen($page), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    };

    // Only the typed number, kept in its field, differs between the two screens.
    $struck = str_replace('70 111 222', 'N', $screen('70 111 222'));
    $unknown = str_replace('70 333 444', 'N', $screen('70 333 444'));

    expect($struck)->toBe($unknown);
});

// ─── B8: old name links ────────────────────────────────────────────────────

it('moves only a GET or HEAD of an old name link, and answers a post there like an unknown link (B8, edge 25)', function (string $path, array $fields): void {
    [$therapist, , $slug] = publicFlowSetUp();
    BookingSlugHistory::query()->create(['therapist_id' => $therapist->id, 'slug' => 'old-name', 'mode' => 'redirect', 'created_at' => now()]);
    BookingSlugHistory::query()->create(['therapist_id' => $therapist->id, 'slug' => 'reset-name', 'mode' => 'dead', 'created_at' => now()]);

    $this->get('/book/old-name')->assertStatus(301)->assertRedirect("/book/{$slug}");
    $this->call('HEAD', '/book/old-name/time')->assertStatus(301)->assertRedirect("/book/{$slug}/time");

    $moved = $this->post("/book/old-name{$path}", $fields);
    $reset = $this->post("/book/reset-name{$path}", $fields);
    $unknown = $this->post("/book/never-existed{$path}", $fields);

    expect(bookingScreen($moved->assertNotFound())['screen'])->toBe('inactive');
    expect($moved->headers->get('Location'))->toBeNull()
        ->and($reset->status())->toBe(404)->and($unknown->status())->toBe(404);

    $same = fn ($response, string $name): string => str_replace($name, 'SLUG', (string) json_encode(bookingScreen($response), JSON_UNESCAPED_UNICODE));
    expect($same($moved, 'old-name'))->toBe($same($unknown, 'never-existed'))->toBe($same($reset, 'reset-name'));
    expect(BookingRequest::query()->count())->toBe(0);
})->with([
    'type' => ['/type', ['patient_type' => 'new']],
    'details' => ['/details', ['phone' => '71 123 456', 'full_name' => 'Rami Khoury', 'country' => 'LB', 'cf-turnstile-response' => 'tok']],
    'review' => ['/review', ['consent' => '1', 'cf-turnstile-response' => 'tok']],
]);
