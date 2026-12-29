<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingTokenService;
use App\Domains\Booking\Support\BookingFlowState;
use App\Domains\Therapists\Models\TherapistLocation;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

// ─── Feature flag, headers, language ───────────────────────────────────────

it('returns 404 for every booking route while the feature flag is off', function (): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.enabled', false);

    $this->get("/book/{$slug}")->assertNotFound();
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertNotFound();
    $this->get("/book/{$slug}/time")->assertNotFound();
    $this->get("/book/{$slug}/done")->assertNotFound();
});

it('sends noindex, no referrer and no cache on every booking page', function (): void {
    [, , $slug] = publicFlowSetUp();

    $response = $this->get("/book/{$slug}");

    $response->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('renders English left to right by default and Arabic right to left from the cookie or the switch', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $english = $this->get("/book/{$slug}")->assertSee('dir="ltr"', false)->assertSee('lang="en"', false);
    expect(bookingScreen($english))->toMatchArray(['screen' => 'landing', 'locale' => 'en', 'dir' => 'ltr']);

    $arabic = $this->withCookie('tl_locale', 'ar')->get("/book/{$slug}")->assertSee('dir="rtl"', false)->assertSee('lang="ar"', false);
    expect(bookingScreen($arabic))->toMatchArray(['screen' => 'landing', 'locale' => 'ar', 'dir' => 'rtl']);

    $switched = $this->get("/book/{$slug}?lang=ar");
    $switched->assertSee('dir="rtl"', false);
    $switched->assertCookie('tl_locale', 'ar');
});

it('ignores an unsupported language and falls back to English', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}?lang=fr")->assertSee('dir="ltr"', false);
});

it('shows the therapist and the location with directions on the landing page', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $location->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5', 'maps_url' => 'https://maps.example/x']);

    $landing = assertBookingScreen($this->get("/book/{$slug}"), 'landing', $therapist->fullName());

    expect(bookingProps($landing)['header'])->toMatchArray([
        'mode' => 'auto',
        'location' => ['id' => $location->id, 'name' => 'Hamra Clinic', 'address' => 'Hamra Street 5'],
        'directions' => 'https://maps.example/x',
    ]);
});

it('shows "available at N locations" when there are several', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);

    $header = bookingProps($this->get("/book/{$slug}"))['header'];

    expect($header['mode'])->toBe('auto')->and($header['location'])->toBeNull()->and($header['locationCount'])->toBe(2);
});

// ─── Slugs ─────────────────────────────────────────────────────────────────

it('redirects an old slug with 301 to the new one and keeps the path (edge 25)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    BookingSlugHistory::query()->create(['therapist_id' => $therapist->id, 'slug' => 'old-name', 'mode' => 'redirect', 'created_at' => now()]);

    $this->get('/book/old-name')->assertStatus(301)->assertRedirect("/book/{$slug}");
    $this->get('/book/old-name/time?date=2026-11-04')->assertStatus(301)->assertRedirect("/book/{$slug}/time?date=2026-11-04");
});

it('shows the same "link no longer active" page for a reset link and an unknown slug (edge 26)', function (): void {
    [$therapist] = publicFlowSetUp();
    BookingSlugHistory::query()->create(['therapist_id' => $therapist->id, 'slug' => 'dead-link', 'mode' => 'dead', 'created_at' => now()]);

    $dead = $this->get('/book/dead-link');
    $unknown = $this->get('/book/never-existed');

    $dead->assertNotFound();
    $unknown->assertNotFound();
    expect(bookingScreen($dead)['screen'])->toBe('inactive')
        ->and(bookingScreen($dead))->toBe(bookingScreen($unknown));
});

it('shows the closed page with the clinic phone when the therapist is not taking bookings', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    $closed = assertBookingScreen($this->get("/book/{$slug}")->assertOk(), 'closed');
    expect(bookingProps($closed)['clinicPhone'])->not->toBe('')
        ->and(bookingProps($closed)['clinicLinks']['call'])->toStartWith('tel:+');

    assertBookingScreen($this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertOk(), 'closed');
});

// ─── Locations ─────────────────────────────────────────────────────────────

it('skips the location step and auto selects when there is one location', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect(route('booking.public.time', ['slug' => $slug]));
});

it('lists locations with the next available day and disables one with no slots', function (): void {
    [$therapist, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    BookingWorkingHours::query()->where('therapist_location_id', $b->id)->delete();

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect(route('booking.public.location', ['slug' => $slug]));

    $rows = bookingProps(assertBookingScreen($this->get("/book/{$slug}/location")->assertOk(), 'location'))['rows'];

    expect($rows[0]['location']['name'])->toBe('Clinic 1')->and($rows[0]['nextDate'])->not->toBeNull()
        ->and($rows[1]['location']['name'])->toBe('Clinic 2')->and($rows[1]['nextDate'])->toBeNull();
});

it('rejects a tampered, foreign or not offered location id the same way (edge 1e)', function (): void {
    [$therapist, [$a], $slug] = publicFlowSetUp(capacities: [1, 1]);
    [, [$foreign]] = (function () {
        [$other, $locs] = createRequestSetUp();

        return [$other, $locs];
    })();

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    foreach ([999999, $foreign->id, 'abc', ''] as $id) {
        $this->post("/book/{$slug}/location", ['location_id' => $id])
            ->assertRedirect(route('booking.public.location', ['slug' => $slug]))
            ->assertSessionHasErrors('location_id');
    }
});

it('clears the date and time when the location changes (spec 7.2 step 2.4)', function (): void {
    [$therapist, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/location", ['location_id' => $a->id])->assertRedirect(route('booking.public.time', ['slug' => $slug]));
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00'])->assertRedirect(route('booking.public.details', ['slug' => $slug]));

    $this->post("/book/{$slug}/location", ['location_id' => $b->id]);

    $this->get("/book/{$slug}/details")->assertRedirect(route('booking.public.time', ['slug' => $slug]));
});

// ─── Date and time ─────────────────────────────────────────────────────────

it('lists days with slots grouped by part of day, shows the session length and zone, and disables empty days', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(['horizon_days' => 10]);
    BookingWorkingHours::query()->where('weekday', 3)->delete(); // Wednesday closed

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $props = bookingProps(assertBookingScreen($this->get("/book/{$slug}/time?date=2026-11-05")->assertOk(), 'time', '10:00 AM'));
    $days = collect($props['calendar']['weeks'])->flatten(1);

    expect(array_keys(array_filter($props['grouped'])))->toBe(['morning', 'afternoon', 'evening'])
        ->and($props['duration'])->toBe(60)
        ->and($props['zoneLabel'])->toBe('Beirut time')
        ->and($days->firstWhere('date', '2026-11-11')['open'])->toBeFalse();
});

it('shows only slots valid for the chosen patient type (edge 18)', function (): void {
    [, , $slug] = publicFlowSetUp(['new_duration_min' => 60, 'returning_duration_min' => 30, 'slot_step_min' => null]);

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'returning']);

    $time = assertBookingScreen($this->get("/book/{$slug}/time?date=2026-11-05"), 'time', '8:30 AM');
    expect(bookingProps($time)['duration'])->toBe(30);
});

it('refuses a slot that is gone and keeps the patient on the time step', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00'])
        ->assertRedirect(route('booking.public.time', ['slug' => $slug, 'date' => '2026-11-04']))
        ->assertSessionHas('booking_notice');
});

it('refuses a tampered time without a 500', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    foreach (['10:07', '03:00', 'abc', ''] as $time) {
        $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => $time])->assertSessionHas('booking_notice');
    }
});

it('limits slot listing requests per IP', function (): void {
    [, , $slug] = publicFlowSetUp();
    // Pinned: the default is now 180 per IP per minute (carrier NAT); the counting is what is tested here.
    config()->set('booking.slots_per_ip_per_minute', 60);
    $this->get("/book/{$slug}")->assertOk();
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    // The landing page runs the same engine and spent the first of the 60.
    for ($i = 0; $i < 59; $i++) {
        $this->get("/book/{$slug}/time")->assertOk();
    }

    $limited = assertBookingScreen($this->get("/book/{$slug}/time")->assertStatus(429), 'notice');
    expect(bookingProps($limited)['kind'])->toBe('rate_limited_slots');
});

it('sends an out of order visit back to the right step', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}/time")->assertRedirect(route('booking.public.landing', ['slug' => $slug]));
    $this->get("/book/{$slug}/details")->assertRedirect(route('booking.public.landing', ['slug' => $slug]));
    $this->get("/book/{$slug}/review")->assertRedirect();
    $this->get("/book/{$slug}/done")->assertRedirect(route('booking.public.landing', ['slug' => $slug]));
});

// ─── Details ───────────────────────────────────────────────────────────────

it('asks a new patient for a name and a phone only, with the bot check and a hidden honeypot', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    // Which fields the form draws, the bot check and the honeypot: resources/js/spa/lib/booking/details.test.ts.
    $props = bookingProps(assertBookingScreen($this->get("/book/{$slug}/details")->assertOk(), 'details'));

    expect($props['returning'])->toBeFalse()->and($props['otp'])->toBeFalse()
        ->and(bookingScreen($this->getJson("/book/{$slug}/details"))['turnstile_enabled'])->toBeTrue();
});

it('asks a returning patient for the phone and the file number', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug, 'returning');

    expect(bookingProps(assertBookingScreen($this->get("/book/{$slug}/details")->assertOk(), 'details'))['returning'])->toBeTrue();
});

it('maps phone errors to messages with a next step', function (string $phone, string $message): void {
    [, , $slug] = publicFlowSetUp();
    config()->set('booking.allowed_country_codes', ['LB']);
    publicFlowPickSlot($slug);

    publicFlowNewDetails($slug, 'Rami Khoury', $phone)
        ->assertRedirect(route('booking.public.details', ['slug' => $slug]))
        ->assertSessionHasErrors(['phone' => $message]);
})->with([
    'not a number' => ['abc', 'That does not look like a valid mobile number. Please check the number and the country code.'],
    'landline' => ['01 234 567', 'Please use a mobile number that has WhatsApp.'],
    'other country' => ['+33 6 12 34 56 78', 'Online booking accepts numbers from supported countries only. Please call the clinic.'],
]);

it('fails the bot check without storing anything', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    publicFlowDetails($slug, ['full_name' => 'Rami Khoury', 'phone' => '71 123 456', 'cf-turnstile-response' => ''])
        ->assertSessionHasErrors('turnstile');

    expect(BookingFlowState::for($therapist->id)->phone())->toBeNull();
});

it('shows a bot that fills the honeypot the normal request sent screen and stores nothing', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    publicFlowDetails($slug, ['full_name' => 'Rami Khoury', 'phone' => '71 123 456', 'website' => 'http://spam'])
        ->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingFlowState::for($therapist->id)->phone())->toBeNull()
        ->and(BookingRequest::query()->count())->toBe(0);

    // The screen of a real pending request, manage link box included. The link opens nothing (B1).
    $done = assertBookingScreen($this->get("/book/{$slug}/done"), 'done');
    expect(bookingProps($done)['result']['status'])->toBe('pending');
    assertBookingScreen($this->get((string) publicFlowDoneManageUrl($done))->assertNotFound(), 'manage-gone');
});

it('validates the name', function (string $name): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    publicFlowNewDetails($slug, $name)->assertSessionHasErrors('full_name');
})->with(['too short' => 'A', 'digits' => 'Rami 123', 'empty' => '', 'too long' => str_repeat('a', 101)]);

it('continues as a new patient after a miss and re-validates the slot for the longer session (edge 17)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['new_duration_min' => 60, 'returning_duration_min' => 30, 'slot_step_min' => 30]);
    publicFlowPickSlot($slug, 'returning', '2026-11-04', '10:30');
    // 10:30 to 11:30 for a new patient is blocked by an existing appointment, the returning slot (30 min) is not.
    availabilityAppointment($therapist, TherapistLocation::query()->first(), '2026-11-04', '11:00', 30);

    publicFlowReturningDetails($slug, 'P-0001', '71 555 000')->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    expect(bookingProps(assertBookingScreen($this->get("/book/{$slug}/details"), 'details'))['noMatch'])->toBeTrue();

    $this->post("/book/{$slug}/details/new")
        ->assertRedirect(route('booking.public.time', ['slug' => $slug]))
        ->assertSessionHas('booking_notice');
});

it('keeps the phone after "Continue as a new patient" and asks only for the name when the slot still fits', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug, 'returning');
    publicFlowReturningDetails($slug, 'P-9999', '71 123 456');

    $this->post("/book/{$slug}/details/new")->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    $details = bookingProps(assertBookingScreen($this->get("/book/{$slug}/details"), 'details'));
    expect($details['returning'])->toBeFalse()->and($details['phoneNational'])->toBe('71 123 456');

    publicFlowNewDetails($slug, 'Sara Aoun')->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $summary = bookingProps(assertBookingScreen($this->get("/book/{$slug}/review"), 'review'))['summary'];
    expect($summary['patient'])->toBe('Sara Aoun')->and($summary['duration'])->toBe(60)->and($summary['type'])->toBe('new');
});

// ─── Review and submit: every outcome ──────────────────────────────────────

function publicFlowToReview(string $slug, string $name = 'Rami Khoury', string $phone = '71 123 456'): void
{
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug, $name, $phone)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
}

function publicFlowSubmit(string $slug, array $extra = []): TestResponse
{
    return test()->post("/book/{$slug}/review", array_merge(['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''], $extra));
}

it('shows the review summary with the cancellation policy line, consent and the bot check', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(['cancel_cutoff_hours' => 12]);
    publicFlowToReview($slug);

    // The policy line, the consent box and the bot check: resources/js/spa/lib/booking/review.test.ts.
    $review = assertBookingScreen(
        $this->get("/book/{$slug}/review")->assertOk(),
        'review',
        $therapist->fullName(), 'Wednesday 4 November 2026', '10:00 AM', 'Beirut time', $location->name, 'Rami Khoury',
    );

    expect(bookingProps($review)['summary']['duration'])->toBe(60)
        ->and(bookingProps($review)['cutoffHours'])->toBe(12)
        ->and(bookingProps($review)['idempotencyKey'])->not->toBe('');
});

it('creates a pending request for a new patient and shows Request sent and that the clinic will confirm', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}?utm_source=instagram&utm_campaign=autumn&other=x");
    publicFlowToReview($slug);

    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $request = BookingRequest::query()->sole();
    expect($request->status)->toBe(BookingRequestStatus::Pending)
        ->and($request->full_name)->toBe('Rami Khoury')
        ->and($request->phone_verified)->toBeFalse()
        ->and($request->utm)->toBe(['utm_source' => 'instagram', 'utm_campaign' => 'autumn']);

    $done = bookingProps(assertBookingScreen($this->get("/book/{$slug}/done")->assertOk(), 'done'));
    expect($done['result']['status'])->toBe('pending')
        ->and($done['manageUrl'])->toStartWith(url('/booking/'))
        ->and($done['clinicPhone'])->not->toBe('')
        ->and($done['calendarUrls'])->toBeNull();
});

it('confirms a returning patient by phone and file number and shows "Your appointment is confirmed"', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    publicFlowPickSlot($slug, 'returning', '2026-11-04', '10:00');
    config()->set('booking.otp_enabled', true);
    publicFlowReturningVerified($slug, (string) bookingCodeFor($patient));

    $review = assertBookingScreen($this->get("/book/{$slug}/review"), 'review', 'Ah***d N.');
    assertBookingScreenLacks($review, 'Ahmad Nasser');
    expect(bookingProps($review)['summary']['type'])->toBe('returning');
    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(AppointmentSchedule::query()->sole()->patient_id)->toBe($patient->id)
        ->and(BookingRequest::query()->sole()->confirmed_directly)->toBeTrue();

    $done = bookingProps(assertBookingScreen($this->get("/book/{$slug}/done"), 'done'));
    expect($done['result']['status'])->toBe('confirmed')
        ->and($done['calendarUrls']['google'] ?? null)->toEndWith('/calendar/google')
        ->and($done['manageUrl'])->toStartWith(url('/booking/'));
});

it('shows the same done screen on a double submit and creates nothing twice', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug);

    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    // The patient goes back and sends the same review form again.
    publicFlowSubmit($slug)->assertRedirect();

    expect(BookingRequest::query()->count())->toBe(1)
        ->and(bookingProps(assertBookingScreen($this->get("/book/{$slug}/done"), 'done'))['result']['status'])->toBe('pending');
});

/**
 * The manage link the done screen shows, or null.
 */
function publicFlowDoneManageUrl(TestResponse $done): ?string
{
    $url = bookingProps($done)['manageUrl'] ?? null;

    return is_string($url) && $url !== '' ? $url : null;
}

it('rebuilds the done screen with the same manage link when a second submit reaches the replay (A11, edge 2)', function (string $type): void {
    [$therapist, , $slug] = publicFlowSetUp();

    if ($type === 'returning') {
        // v1.8: a returning patient is confirmed directly only after a code.
        config()->set('booking.otp_enabled', true);
        $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
        publicFlowPickSlot($slug, 'returning');
        publicFlowReturningVerified($slug, (string) bookingCodeFor($patient));
    } else {
        publicFlowToReview($slug);
    }

    // The review page gives the booking its idempotency key. Two submits then leave with the same session:
    // the second was sent before the first answer came back.
    $this->get("/book/{$slug}/review")->assertOk();
    $sentWith = session()->all();
    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));
    $first = publicFlowDoneManageUrl($this->get("/book/{$slug}/done"));

    session()->flush();
    session()->put($sentWith);
    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));
    $done = assertBookingScreen($this->get("/book/{$slug}/done")->assertOk(), 'done');

    $request = BookingRequest::query()->sole();
    $token = app(BookingTokenService::class)->forRequest($request->uuid);

    expect($first)->not->toBeNull()
        ->and(publicFlowDoneManageUrl($done))->toBe($first)
        ->and($first)->toBe(route('booking.manage.show', ['token' => $token]))
        ->and(hash('sha256', $token))->toBe($request->manage_token_hash)
        ->and(AppointmentSchedule::query()->count())->toBe($type === 'returning' ? 1 : 0);

    if ($type === 'returning') {
        expect(bookingProps($done)['result']['status'])->toBe('confirmed')
            ->and(bookingProps($done)['calendarUrls'])->not->toBeNull();
    }

    // The link opens the booking, and the flow starts over like after the first answer.
    $this->get($first)->assertOk();
    $this->get("/book/{$slug}/review")->assertRedirect();
})->with(['new', 'returning']);

it('never hands a replay another request token: the key is scoped to the therapist, the phone and the browser', function (): void {
    [$therapist, [$location]] = createRequestSetUp(capacities: [3]);
    $key = (string) Str::uuid();

    createRequestPhone($therapist, '71 111 111');
    $first = createRequestSubmit($therapist, $location, ['idempotencyKey' => $key]);

    // Another phone with the same key is another booking, with its own link.
    createRequestPhone($therapist, '71 222 222');
    $other = createRequestSubmit($therapist, $location, ['idempotencyKey' => $key, 'fullName' => 'Other Person']);

    // The first phone with the same key replays its own request and its own link.
    createRequestPhone($therapist, '71 111 111');
    $replay = createRequestSubmit($therapist, $location, ['idempotencyKey' => $key]);

    expect($first->status)->toBe('pending')
        ->and($other->status)->toBe('pending')
        ->and($other->request->id)->not->toBe($first->request->id)
        ->and($other->plainToken)->not->toBe($first->plainToken)
        ->and($replay->status)->toBe('replayed')
        ->and($replay->request->id)->toBe($first->request->id)
        ->and($replay->plainToken)->toBe($first->plainToken);
});

it('shows no link on a replay once the token key was rotated, rather than a dead one', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $key = (string) Str::uuid();
    createRequestPhone($therapist, '71 111 111');
    createRequestSubmit($therapist, $location, ['idempotencyKey' => $key]);

    config()->set('booking.manage_token_key', 'a-rotated-booking-manage-token-key');

    expect(createRequestSubmit($therapist, $location, ['idempotencyKey' => $key])->plainToken)->toBeNull();
});

it('shows "This time was just taken" with the next three times and lets the patient pick one', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    publicFlowToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $taken = assertBookingScreen(publicFlowSubmit($slug)->assertOk(), 'taken');

    expect(bookingProps($taken)['slots'])->toHaveCount(3)
        ->and(BookingRequest::query()->count())->toBe(0);

    $this->post("/book/{$slug}/time", ['slot' => '2026-11-04|11:00'])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->start_time)->toStartWith('11:00');
});

it('answers a second request while one is pending with the normal request sent screen and creates nothing (edge 55)', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [3]);
    publicFlowToReview($slug);
    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    // The phone stays in the session, so a second booking only asks for the name again. The details step
    // says nothing about the waiting request: nothing has proven the phone (spec 15.4 item 1).
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '12:00'])->assertRedirect(route('booking.public.details', ['slug' => $slug]));

    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(bookingProps(assertBookingScreen($this->get("/book/{$slug}/done")->assertOk(), 'done'))['result']['status'])->toBe('pending')
        ->and(BookingRequest::query()->count())->toBe(1);
});

it('shows the link paused, rate limit and closed messages', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(capacities: [10]);
    publicFlowToReview($slug);

    BookingRequest::factory()->count(30)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => 'pending', 'expires_at' => now()->addHours(5), 'date' => '2026-11-20',
    ]);
    $paused = assertBookingScreen(publicFlowSubmit($slug)->assertOk(), 'notice');
    expect(bookingProps($paused)['kind'])->toBe('link_paused')
        ->and(bookingProps($paused)['clinicPhone'])->not->toBe('');

    BookingRequest::query()->delete();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);
    assertBookingScreen(publicFlowSubmit($slug)->assertOk(), 'closed');
});

it('sends the patient back to the details step when the session lost the phone', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug);

    session()->forget('booking.flow.'.$therapist->id.'.phone');

    publicFlowSubmit($slug)->assertRedirect(route('booking.public.details', ['slug' => $slug]));
});

it('returns to review with a retry message when the bot check fails', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug);

    publicFlowSubmit($slug, ['cf-turnstile-response' => ''])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]))
        ->assertSessionHasErrors('turnstile');
    expect(BookingRequest::query()->count())->toBe(0);
});

it('requires consent', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug);

    publicFlowSubmit($slug, ['consent' => ''])->assertRedirect(route('booking.public.review', ['slug' => $slug]))->assertSessionHasErrors('consent');
});

it('shows a bot the normal request sent screen at submit and creates nothing', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug);

    publicFlowSubmit($slug, ['website' => 'http://spam'])->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->count())->toBe(0);
    $done = assertBookingScreen($this->get("/book/{$slug}/done"), 'done');
    expect(bookingProps($done)['result']['status'])->toBe('pending');
    assertBookingScreen($this->get((string) publicFlowDoneManageUrl($done))->assertNotFound(), 'manage-gone');
});

it('renders the done screen in Arabic with right to left', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug);
    publicFlowSubmit($slug);

    $done = $this->get("/book/{$slug}/done?lang=ar")->assertSee('dir="rtl"', false);
    expect(bookingScreen($done))->toMatchArray(['screen' => 'done', 'locale' => 'ar', 'dir' => 'rtl'])
        ->and(bookingProps($done)['result']['status'])->toBe('pending');
});

it('keeps picks when the patient goes back (spec 7.2 steps 1 to 3.2)', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug);

    $details = bookingProps($this->get("/book/{$slug}/details"));
    expect($details['fullName'])->toBe('Rami Khoury')->and($details['phoneNational'])->toBe('71 123 456');

    $time = bookingProps($this->get("/book/{$slug}/time")->assertOk());
    expect($time['selectedTime'])->toBe('10:00')
        ->and(collect($time['calendar']['weeks'])->flatten(1)->firstWhere('selected', true)['date'] ?? null)->toBe('2026-11-04');
});

it('uses no tracking scripts and loads only the Turnstile script from outside', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $html = $this->get("/book/{$slug}/details")->getContent();
    preg_match_all('/<script[^>]+src="([^"]+)"/', $html, $m);

    foreach ($m[1] as $src) {
        expect(str_starts_with($src, 'https://challenges.cloudflare.com/') || str_starts_with($src, url('/js/')) || str_starts_with($src, url('/build/')))->toBeTrue($src);
    }
    // The real tracking code, not the bare letters, which a random CSRF token or nonce can contain.
    expect($html)->not->toContain('google-analytics')
        ->not->toContain('gtag(')->not->toContain('googletagmanager.com')
        ->not->toContain('fbq(')->not->toContain('connect.facebook.net');
});
