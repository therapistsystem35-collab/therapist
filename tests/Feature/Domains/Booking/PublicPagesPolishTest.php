<?php

declare(strict_types=1);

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

/**
 * The submit button of the form that carries the bot check.
 */
function polishSubmitButton(string $html): string
{
    preg_match('/<button[^>]*data-turnstile-submit[^>]*>.*?<\/button>/s', $html, $m);

    return $m[0] ?? '';
}

// ─── P-T1: the bot check never answers a press with "still checking" ───────

it('renders the review button waiting for the bot check: Checking label, aria-disabled, never disabled', function (): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);

    $html = $this->get("/book/{$slug}/review")->assertOk()->getContent();
    $button = polishSubmitButton($html);

    expect($button)->toContain('type="submit"')
        ->toContain('aria-disabled="true"')
        ->toContain('data-turnstile-state="checking"')
        ->toContain('aria-describedby="turnstile-status"')
        ->toMatch('/<span data-label-ready>\s*Send request\s*<\/span>/')
        ->toMatch('/data-label-checking>.*Checking…/s')
        ->not->toMatch('/\sdisabled[\s>=]/');

    // One form, one waiting button: the consent box still answers first.
    expect(preg_match_all('/<button[^>]*data-turnstile-submit/', $html))->toBe(1)
        ->and($html)->toContain('data-required-message="Please agree to the cancellation policy to continue."');
});

it('names the returning button Confirm booking while it waits', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    publicFlowPickSlot($slug, 'returning');
    publicFlowReturningDetails($slug, $patient->file_no)->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    expect(polishSubmitButton($this->get("/book/{$slug}/review")->getContent()))->toMatch('/<span data-label-ready>\s*Confirm booking\s*<\/span>/');
});

it('waits the same way on the details step, new and returning', function (string $type): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug, $type);

    $button = polishSubmitButton($this->get("/book/{$slug}/details")->assertOk()->getContent());

    expect($button)->toContain('aria-disabled="true"')->toContain('data-turnstile-state="checking"')
        ->toMatch('/<span data-label-ready>\s*Continue\s*<\/span>/');
})->with(['new', 'returning']);

it('has a live status line, a hidden failure box with Try again, and named callbacks for every outcome', function (): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);

    $html = $this->get("/book/{$slug}/review")->getContent();

    expect($html)->toMatch('/id="turnstile-status"\s+class="turnstile-status-text"\s+aria-live="polite"\s+role="status"/')
        ->toMatch('/<div class="tlb-alert tlb-alert--error[^"]*" id="turnstile-failed" role="alert" hidden data-turnstile-failed>/')
        ->toContain('data-turnstile-retry')
        ->toContain('We could not check that you are a person. Press Try again.')
        ->toContain('data-callback="theralink_turnstileOnSuccess"')
        ->toContain('data-before-interactive-callback="theralink_turnstileBeforeInteractive"')
        ->toContain('data-error-callback="theralink_turnstileOnError"')
        ->toContain('data-timeout-callback="theralink_turnstileOnTimeout"')
        ->toContain('data-expired-callback="theralink_turnstileOnExpired"');

    // Nothing the old "press again" flow needed is left.
    expect($html)->not->toContain('data-turnstile-wait')->not->toContain('We are still checking that you are a person');
});

it('defines the callbacks before the Cloudflare script loads, holds early presses and sends them on success', function (): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);

    $html = $this->get("/book/{$slug}/review")->getContent();
    $machine = strpos($html, 'window.theralink_turnstileOnSuccess');
    $api = strpos($html, 'challenges.cloudflare.com/turnstile/v0/api.js');

    expect($machine)->not->toBeFalse()->and($api)->not->toBeFalse()->and($machine)->toBeLessThan($api)
        ->and($html)->toContain('var gate = false;')
        ->toContain('var timeoutMs = 20000;')
        // Caught in the capture phase, before booking-public.js marks the form as sending.
        ->toContain("document.addEventListener('submit', function (event) {")
        ->toContain('}, true);')
        ->toContain('form.requestSubmit(')
        ->toContain('window.turnstile.reset(box)');
});

it('takes the client timeout from config, and 0 leaves it to Cloudflare', function (): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);

    config()->set('booking.turnstile_timeout_seconds', 45);
    expect($this->get("/book/{$slug}/review")->getContent())->toContain('var timeoutMs = 45000;');

    config()->set('booking.turnstile_timeout_seconds', 0);
    expect($this->get("/book/{$slug}/review")->getContent())->toContain('var timeoutMs = 0;');
});

it('keeps the sign in pages on their disabling gate', function (): void {
    $html = $this->get('/login')->getContent();

    expect($html)->toContain('var gate = true;')->not->toMatch('/<button[^>]*data-turnstile-submit/');
});

it('still posts without JavaScript, and a failed server check says what to do next, linked to the button', function (): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);

    // Without scripting the stylesheet gives the button its own label back; no inline style on the page.
    expect($this->get("/book/{$slug}/review")->getContent())->not->toContain('<style')
        ->and((string) file_get_contents(resource_path('css/booking-public.css')))->toContain('@media (scripting: none)');

    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => '', 'website' => ''])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    $html = $this->get("/book/{$slug}/review")->getContent();

    expect($html)->toContain('id="turnstile-error"')
        ->toContain('Please wait until the button is ready and press it again.')
        ->and(polishSubmitButton($html))->toContain('aria-describedby="turnstile-status turnstile-error"');
    expect(BookingRequest::query()->count())->toBe(0);
});

it('keeps the bot check timeout as a plain config default, not an env key', function (): void {
    expect((string) file_get_contents(config_path('booking.php')))->toContain("'turnstile_timeout_seconds' => 20,")
        ->and((string) file_get_contents(base_path('.env.example')))->not->toContain('TURNSTILE_TIMEOUT');
});

it('styles the waiting button at full contrast and swaps the two labels in CSS', function (): void {
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));

    expect($css)->toContain("[data-turnstile-submit][data-turnstile-state='checking'] [data-label-ready]")
        ->toContain("[data-turnstile-submit]:not([data-turnstile-state='checking']) [data-label-checking]")
        ->toMatch("/\.tlb-btn--primary\[data-turnstile-state='checking'\] \{\s*background: var\(--tl-blue-dark\);/");
});

// ─── P-T3: the clinic phone never breaks ───────────────────────────────────

it('keeps the clinic number on one line, left to right, apart from its label', function (string $lang): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '']);

    $html = $this->get("/book/{$slug}/done?lang={$lang}")->getContent();
    preg_match('/<a [^>]*data-call-clinic>.*?<\/a>/s', $html, $call);

    expect($call[0] ?? '')->toContain('href="tel:+961')
        ->toMatch('/<span class="whitespace-nowrap tabular-nums \[overflow-wrap:normal\]" dir="ltr" data-clinic-number>\+961[0-9 ]+<\/span>/')
        ->not->toContain(':phone')
        // The button itself follows the page direction; only the number is left to right.
        ->not->toMatch('/<a [^>]*dir="ltr"[^>]*data-call-clinic/');
})->with(['en', 'ar']);

it('stacks the contact buttons full width on a phone and keeps every number inline on one line', function (): void {
    $button = (string) file_get_contents(resource_path('views/booking/partials/phone-button.blade.php'));
    $details = (string) file_get_contents(resource_path('views/booking/details.blade.php'));
    $code = (string) file_get_contents(resource_path('views/booking/code.blade.php'));

    expect($button)->toContain('class="flex flex-col gap-3 sm:flex-row')->toContain('w-full sm:w-auto')
        ->and($details)->toContain('font-semibold whitespace-nowrap [overflow-wrap:normal]" dir="ltr"')
        ->and($code)->toContain('font-semibold whitespace-nowrap [overflow-wrap:normal]" dir="ltr"');
});

// ─── P-T4: no stray tick in the consent box ────────────────────────────────

it('draws the consent box with its own checkbox only, and no corner tick', function (): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);

    $html = $this->get("/book/{$slug}/review")->getContent();
    preg_match('/<label[^>]*data-consent-row>.*?<\/label>/s', $html, $row);

    expect($row[0] ?? '')->toContain('type="checkbox"')
        ->not->toContain('<svg')
        ->not->toContain('✓')
        ->not->toContain('data-chosen');

    // The corner tick is drawn for a picked card (data-chosen) only, never for a card holding a checked box.
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));
    expect($css)->not->toContain('.tlb-choice:has(:checked)::before')
        ->toContain(".tlb-choice[data-chosen='true']::before");
});

// ─── C7: the flow ──────────────────────────────────────────────────────────

it('marks the location picked before when the patient comes back to the location step', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);
    $second = TherapistLocation::query()->orderByDesc('id')->firstOrFail();

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect(route('booking.public.location', ['slug' => $slug]));

    $before = $this->get("/book/{$slug}/location")->getContent();
    expect($before)->not->toContain('data-chosen="true"');

    $this->post("/book/{$slug}/location", ['location_id' => $second->id])->assertRedirect(route('booking.public.time', ['slug' => $slug]));

    $html = $this->get("/book/{$slug}/location")->getContent();

    expect(substr_count($html, 'data-chosen="true"'))->toBe(1)
        ->and($html)->toMatch('/data-chosen="true">\s*<button type="submit" name="location_id" value="'.$second->id.'"[^>]*aria-current="true"/')
        ->and($html)->toContain(', your current choice');
});

it('keeps the patient on "This time was just taken" when they switch language there', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    polishToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $taken = $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])
        ->assertOk()->assertSee('This time was just taken')->getContent();
    preg_match_all('/name="slot" value="([^"]+)"/', $taken, $offered);

    // The switch is a GET to the screen route, not to /review, which would send the patient elsewhere.
    expect($taken)->toContain('href="'.route('booking.public.screen', ['slug' => $slug]).'?lang=ar"');

    $arabic = $this->get(route('booking.public.screen', ['slug' => $slug]).'?lang=ar')->assertOk()->getContent();
    preg_match_all('/name="slot" value="([^"]+)"/', $arabic, $again);

    expect($arabic)->toContain('dir="rtl"')->toContain(__('booking.taken.title', [], 'ar'))
        ->and($again[1])->toBe($offered[1])->not->toBe([]);

    // Picking one answers the screen: the route then resumes the flow.
    $this->post("/book/{$slug}/time", ['slot' => $offered[1][0]])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->get(route('booking.public.screen', ['slug' => $slug]))->assertRedirect(route('booking.public.review', ['slug' => $slug]));
});

it('keeps the patient on a notice answered from a post when they switch language there', function (): void {
    [, , $slug] = publicFlowSetUp();
    polishToReview($slug);
    config()->set('booking.submit_attempts_per_ip_per_hour', 0);

    $notice = $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])
        ->assertStatus(429)->assertSee('Too many attempts')->getContent();

    expect($notice)->toContain('href="'.route('booking.public.screen', ['slug' => $slug]).'?lang=ar"');

    $this->get(route('booking.public.screen', ['slug' => $slug]).'?lang=ar')->assertStatus(429)
        ->assertSee(__('booking.notice.rate_limited_title', [], 'ar'))
        ->assertSee('dir="rtl"', false);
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

    $this->get("/book/{$slug}/details")
        ->assertSee("We couldn't find a file with these details.")
        ->assertSee('Please check both numbers and try again, or continue as a new patient.');
});

it('gives every public error a next step', function (string $key): void {
    $next = ['Please', 'try', 'call', 'contact', 'pick', 'check', 'continue', 'wait', 'enter', 'ask', 'use', 'refresh'];
    $text = strtolower((string) __("booking.{$key}"));

    expect(collect($next)->contains(fn (string $word): bool => str_contains($text, strtolower($word))))->toBeTrue($key);
})->with([
    'errors.pick_type', 'errors.location_unavailable', 'errors.slot_gone', 'errors.slot_gone_new', 'errors.turnstile',
    'errors.phone_invalid', 'errors.phone_country', 'errors.phone_not_mobile', 'errors.otp_rate_limited', 'errors.code_wrong',
    'errors.code_locked', 'errors.code_expired', 'errors.verify_again', 'errors.file_number', 'errors.name', 'errors.consent',
    'time.no_slots', 'time.no_slots_month', 'time.no_days_next', 'taken.none', 'details.locked', 'details.no_match_next',
    'notice.closed_lead', 'notice.blocked_lead', 'notice.pending_limit_lead', 'notice.upcoming_limit_lead', 'notice.link_paused_lead',
    'notice.rate_limited_lead', 'notice.rate_limited_slots_lead', 'inactive.lead', 'closed.lead', 'manage.gone_lead',
    'manage.notice_not_allowed', 'manage.inside_cutoff', 'landing.no_locations_next',
]);

it('offers the clinic phone when no other time is free after a taken one', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(['horizon_days' => 2]);
    foreach ([['08:00', '10:00'], ['11:00', '20:00']] as [$from, $until]) {
        App\Domains\Booking\Models\BookingBlock::query()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => null, 'start_date' => '2026-11-04', 'end_date' => '2026-11-04', 'start_time' => $from, 'end_time' => $until]);
    }
    polishToReview($slug);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])
        ->assertOk()->assertSee('Please pick another day or contact the clinic.')->assertSee('data-call-clinic', false);
});

it('gives every form a busy state and every link button a busy state that ignores a second press', function (): void {
    $js = (string) file_get_contents(resource_path('js/booking-public.js'));

    expect($js)->toContain("document.querySelectorAll('form[method=\"post\"]').forEach(initSubmitOnce);")
        ->toContain("const BUSY_LINK = 'a.tlb-btn[href]:not([target]):not([href^=\"tel:\"]):not([href^=\"#\"]):not([data-no-busy]):not([data-next-day])';")
        ->toContain('initBusyLinks();')
        // The old "press again" branch is gone: the bot check holds the press instead.
        ->not->toContain('data-turnstile-wait');

    // The calendar file opens in place: no spinner that would never stop.
    expect((string) file_get_contents(resource_path('views/booking/done.blade.php')))->toContain("\$calendarUrls['ics'] }}\" data-no-busy");
});

// ─── C9: accessibility that markup can show ────────────────────────────────

it('draws the header initials white on the darker brand blue', function (): void {
    [, , $slug] = publicFlowSetUp();

    $html = $this->get("/book/{$slug}")->getContent();

    expect($html)->toMatch('/class="[^"]*bg-tl-blue-dark text-base font-bold text-white" aria-hidden="true" data-therapist-initials/')
        ->and((string) file_get_contents(resource_path('js/booking-public.js')))->toContain("rounded-full bg-tl-blue-dark text-base font-bold text-white'");
});

it('makes the month one tab stop with arrow keys, a hint, and a live line for the times', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $html = $this->get("/book/{$slug}/time")->getContent();
    $js = (string) file_get_contents(resource_path('js/booking-public.js'));

    expect($html)->toContain('data-cal-grid data-keys-hint="cal-keys-hint"')
        ->toContain('<p id="cal-keys-hint" hidden>Use the arrow keys to move between the days with free times, then press Enter.</p>')
        ->toMatch('/<p class="sr-only" role="status" aria-live="polite" data-times-status data-loading-label="Loading times…"><\/p>/')
        ->and($js)->toContain("case 'ArrowRight':")->toContain("case 'ArrowDown':")->toContain("case 'Home':")
        ->toContain('day.tabIndex = day === target ? 0 : -1;');

    // Time chips are radios in one group: Tab enters once, the arrows move between times.
    preg_match_all('/<input type="radio" data-slot name="time"/', $html, $radios);
    expect(count($radios[0]))->toBeGreaterThan(1);
});

it('keeps every calendar day at least 44px wide on a 320px screen', function (): void {
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));

    // 320px less 16px gutters is 288px; reaching 12px into each gutter gives 312px, 44.5px a day.
    expect($css)->toMatch('/@media \(max-width: 359\.98px\) \{\s*\.tlb-cal-grid \{\s*width: calc\(100% \+ 1\.5rem\);\s*max-width: none;\s*margin-inline: -0\.75rem;/')
        ->and($css)->toMatch('/\.tlb-day \{[^}]*height: 2\.75rem;/');
});

it('shows a visible ring on the language switch and its options', function (): void {
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));

    expect($css)->toMatch('/\.tl-nav__locale-trigger:focus-visible \{[^}]*outline: 3px solid/')
        ->toMatch('/\.tl-nav__locale-option:focus-visible \{[^}]*outline: 2px solid/')
        ->toMatch('/\.tl-nav__logo:focus-visible \{[^}]*outline: 3px solid/');
});

it('labels every field on the details step and links each error to its field', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug, 'Rami Khoury', 'abc');

    $html = $this->get("/book/{$slug}/details")->getContent();

    expect($html)->toContain('<label class="tlb-label mt-0" for="full_name">')
        ->toMatch('/<label class="tlb-label\s*" for="phone">/')
        ->toContain('aria-label="Country code"')
        ->toMatch('/id="full_name"[^>]*aria-describedby="full_name-hint"/')
        ->toMatch('/id="phone"[^>]*aria-describedby="phone-error"[^>]*aria-invalid="true"/')
        ->toContain('id="phone-error"')
        // The summary at the top links to the field.
        ->toContain('href="#phone" data-error-link="phone"');
});

it('marks the Arabic half of the map and contact pages with lang and dir', function (): void {
    $html = $this->get('/map/'.str_repeat('a', 22))->assertNotFound()->getContent();

    expect($html)->toContain('<section class="tlb-card mb-4 p-5" lang="ar" dir="rtl" data-lang="ar">')
        ->toContain('lang="en" dir="ltr" data-lang="en"');
});
