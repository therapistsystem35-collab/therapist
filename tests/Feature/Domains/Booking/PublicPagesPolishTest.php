<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

/*
| Part C, lane 2: the public patient pages. The bot check timing (P-T1), the clinic phone button (P-T3),
| the consent box (P-T4), the flow (C7) and accessibility in markup (C9). Now is Monday 2 Nov 2026 10:00
| Beirut (publicFlowSetUp). Pest renders the pages and never runs their scripts: the JavaScript is checked
| here for the hooks it relies on, and in a browser by hand (see the lane report).
*/

function polishToReview(string $slug): void
{
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
}

// ─── P-T1: the bot check never answers a press with "still checking" ───────

it('names the returning button Confirm booking while it waits', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    publicFlowPickSlot($slug, 'returning');
    publicFlowReturningDetails($slug, (string) bookingCodeFor($patient))->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    // A returning summary makes the button "Confirm booking": resources/js/spa/lib/booking/review.test.ts.
    expect(bookingProps($this->get("/book/{$slug}/review"))['summary']['type'])->toBe('returning');
});

it('waits the same way on the details step, new and returning', function (string $type): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug, $type);

    // Checking… until the token, a press held: resources/js/spa/lib/booking/turnstile.test.ts.
    $details = $this->get("/book/{$slug}/details")->assertOk();
    expect(bookingScreen($details))->toMatchArray(['screen' => 'details', 'turnstile_enabled' => true])
        ->and(bookingProps($details)['otp'])->toBeFalse();
})->with(['new', 'returning']);

it('keeps the sign in pages on the auth SPA host', function (): void {
    $html = $this->get('/login')->getContent();

    expect($html)
        ->toContain('id="root"')
        ->toContain('data-portal="auth"')
        ->not->toMatch('/<button[^>]*data-turnstile-submit/');
});

it('still posts without JavaScript, and a failed server check says what to do next, linked to the button', function (): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);

    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => '', 'website' => ''])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    // Under the bot check, by the button: resources/js/spa/components/booking/screens/parts.tsx (TurnstileBox).
    expect(bookingProps($this->get("/book/{$slug}/review"))['errors']['turnstile'][0])->toContain('Please wait until the button is ready and press it again.')
        ->and(BookingRequest::query()->count())->toBe(0);
});

it('leaves the bot check timeout to Cloudflare, with no config or env key', function (): void {
    expect(config('booking.turnstile_timeout_seconds'))->toBeNull()
        ->and((string) file_get_contents(base_path('.env.example')))->not->toContain('TURNSTILE_TIMEOUT');
});

// ─── P-T3: the clinic phone never breaks ───────────────────────────────────

it('keeps the clinic number on one line, left to right, apart from its label', function (string $lang): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);

    // The number in its own left to right span: PhoneButtons in resources/js/spa/components/booking/screens/parts.tsx.
    $done = bookingProps($this->get("/book/{$slug}/done?lang={$lang}"));

    expect($done['clinicLinks']['call'])->toStartWith('tel:+961')
        ->and($done['clinicPhone'])->toMatch('/^\+961[0-9 ]+$/');
})->with(['en', 'ar']);

// ─── P-T4: no stray tick in the consent box ────────────────────────────────

// ─── C7: the flow ──────────────────────────────────────────────────────────

it('marks the location picked before when the patient comes back to the location step', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);
    $second = TherapistLocation::query()->orderByDesc('id')->firstOrFail();

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect(route('booking.public.location', ['slug' => $slug]));

    expect(bookingProps($this->get("/book/{$slug}/location"))['selected'])->toBeNull();

    $this->post("/book/{$slug}/location", ['location_id' => $second->id])->assertRedirect(route('booking.public.time', ['slug' => $slug]));

    // Pressed and named "your current choice": resources/js/spa/lib/booking/location.test.ts.
    expect(bookingProps($this->get("/book/{$slug}/location"))['selected'])->toBe($second->id);
});

it('keeps the patient on "This time was just taken" when they switch language there', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    polishToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $taken = $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])
        ->assertOk();
    expect(bookingScreen($taken)['screen'])->toBe('taken');
    $offered = array_map(static fn (array $slot): string => $slot['date'].'|'.$slot['start_time'], bookingProps($taken)['slots']);

    // The switch is a GET to the screen route, not to /review, which would send the patient elsewhere.
    expect(bookingProps($taken)['switchUrl'])->toBe('/book/'.$slug.'/screen');

    $arabic = $this->get(route('booking.public.screen', ['slug' => $slug]).'?lang=ar')->assertOk()->assertSee('dir="rtl"', false);
    expect(bookingScreen($arabic))->toMatchArray(['screen' => 'taken', 'locale' => 'ar']);
    $again = array_map(static fn (array $slot): string => $slot['date'].'|'.$slot['start_time'], bookingProps($arabic)['slots']);

    expect($again)->toBe($offered)->not->toBe([]);

    // Picking one answers the screen: the route then resumes the flow.
    $this->post("/book/{$slug}/time", ['slot' => $offered[0]])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->get(route('booking.public.screen', ['slug' => $slug]))->assertRedirect(route('booking.public.review', ['slug' => $slug]));
});

it('keeps the patient on a notice answered from a post when they switch language there', function (): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);
    config()->set('booking.submit_attempts_per_ip_per_hour', 0);

    $notice = assertBookingNotice($this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])
        ->assertStatus(429), 'rate_limited');

    expect(bookingProps($notice)['switchUrl'])->toBe('/book/'.$slug.'/screen');

    $arabic = assertBookingNotice($this->get(route('booking.public.screen', ['slug' => $slug]).'?lang=ar')->assertStatus(429), 'rate_limited')
        ->assertSee('dir="rtl"', false);
    expect(bookingScreen($arabic)['locale'])->toBe('ar');
});

it('sends the screen route back into the flow when nothing was answered from a post', function (): void {
    [, , $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}");

    $this->get(route('booking.public.screen', ['slug' => $slug]))->assertRedirect(route('booking.public.landing', ['slug' => $slug]));
});

it('captures UTM on whichever page the visit opens, not only the landing page', function (): void {
    [, , $slug] = publicFlowSetUp();

    // The first hit is the date step (a shared link to it): it sends the patient to the start, UTM kept.
    $this->get("/book/{$slug}/time?utm_source=instagram&utm_campaign=autumn")->assertRedirect(route('booking.public.landing', ['slug' => $slug]));
    // A later page with other UTM does not overwrite the first visit's.
    $this->get("/book/{$slug}?utm_source=other");

    polishToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])
        ->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->utm)->toBe(['utm_source' => 'instagram', 'utm_campaign' => 'autumn']);
});

it('tells the patient what to do next after a file miss', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug, 'returning');
    publicFlowReturningDetails($slug, 'P-0001', '71 555 000');

    // The miss, then "check both numbers and try again, or continue as a new patient": copy.test.ts.
    expect(bookingProps($this->get("/book/{$slug}/details")))->toMatchArray(['returning' => true, 'noMatch' => true, 'locked' => false]);
});

it('gives every public error a next step', function (string $key): void {
    $next = ['Please', 'try', 'call', 'contact', 'pick', 'check', 'continue', 'wait', 'enter', 'ask', 'use', 'refresh'];
    $text = strtolower((string) __("booking.{$key}"));

    expect(collect($next)->contains(fn (string $word): bool => str_contains($text, strtolower($word))))->toBeTrue($key);
})->with([
    'errors.pick_type', 'errors.location_unavailable', 'errors.slot_gone', 'errors.slot_gone_new', 'errors.turnstile',
    'errors.phone_invalid', 'errors.phone_country', 'errors.phone_not_mobile', 'errors.otp_rate_limited', 'errors.code_wrong',
    'errors.code_locked', 'errors.code_expired', 'errors.verify_again', 'errors.booking_code', 'errors.name', 'errors.consent',
    'time.no_slots', 'time.no_slots_month', 'time.no_days_next', 'taken.none', 'details.locked', 'details.no_match_next',
    'notice.closed_lead', 'notice.blocked_lead', 'notice.pending_limit_lead', 'notice.upcoming_limit_lead', 'notice.link_paused_lead',
    'notice.rate_limited_lead', 'notice.rate_limited_slots_lead', 'inactive.next', 'closed.lead', 'manage.gone_lead',
    'manage.notice_not_allowed', 'manage.inside_cutoff', 'landing.no_locations_next',
]);

it('offers the clinic phone when no other time is free after a taken one', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(['horizon_days' => 2]);
    foreach ([['08:00', '10:00'], ['11:00', '20:00']] as [$from, $until]) {
        BookingBlock::query()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => null, 'start_date' => '2026-11-04', 'end_date' => '2026-11-04', 'start_time' => $from, 'end_time' => $until]);
    }
    polishToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    // No times left, so the screen says to pick another day or call: copy.test.ts.
    $taken = $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertOk();

    expect(bookingScreen($taken)['screen'])->toBe('taken')
        ->and(bookingProps($taken)['slots'])->toBe([])
        ->and(bookingProps($taken)['clinicLinks']['call'])->not->toBeEmpty();
});

// ─── C9: accessibility that markup can show ────────────────────────────────

it('makes the month one tab stop with arrow keys, a hint, and a live line for the times', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    // One tab stop, the arrow keys, the hint and the live line: resources/js/spa/lib/booking/time.test.ts.
    $time = $this->get("/book/{$slug}/time");

    expect(bookingScreen($time)['screen'])->toBe('time')
        ->and(collect(bookingProps($time)['grouped'])->flatten(1)->count())->toBeGreaterThan(1);
});

it('labels every field on the details step and links each error to its field', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug, 'Rami Khoury', 'abc');

    // The labels, hints and error links: resources/js/spa/lib/booking/details.test.ts.
    $details = $this->get("/book/{$slug}/details");
    expect(bookingProps($details))->toMatchArray(['returning' => false, 'locked' => false])
        ->and(bookingProps($details)['errors'])->toHaveKey('phone');
});

it('serves unknown map URLs through the public SPA host', function (): void {
    $html = $this->get('/map/'.str_repeat('a', 22))->assertNotFound()->getContent();

    expect($html)
        ->toContain('id="root"')
        ->toContain('data-portal="public"')
        ->toContain('lang="en" dir="ltr"');
});
