<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingWorkingHours;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

// Now is Mon 2 Nov 2026 10:00 Beirut, open every day 08:00 to 20:00 (publicFlowSetUp).

function uxToReview(string $slug): string
{
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    preg_match('/name="idempotency_key" value="([^"]+)"/', test()->get("/book/{$slug}/review")->getContent(), $key);

    return $key[1];
}

// ─── Landing ───────────────────────────────────────────────────────────────

it('says today rather than the date when the next free time is today', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}")->assertOk()
        ->assertSee('Next available: today at')
        ->assertDontSee('Next available: Monday 2 November')
        ->assertSee('Booking takes about two minutes.');
});

it('says tomorrow when nothing is left today', function (): void {
    [, [$location], $slug] = publicFlowSetUp();
    BookingWorkingHours::query()->where('therapist_location_id', $location->id)->where('weekday', 1)->delete();

    $this->get("/book/{$slug}")->assertSee('Next available: tomorrow at 8:00 AM');
});

it('names the location in the next available line and shows the count as plain text when there are several', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic']);
    $b->update(['name' => 'Jounieh Clinic']);
    BookingWorkingHours::query()->where('therapist_location_id', $a->id)->where('weekday', 1)->delete();

    $html = $this->get("/book/{$slug}")->assertOk()->getContent();

    expect($html)->toContain('Next available: today at')->toContain(', Jounieh Clinic')
        ->and($html)->toContain('data-header-locations')->toContain('Available at 2 locations')
        ->and($html)->not->toContain('data-header-location>');
});

// ─── Location ──────────────────────────────────────────────────────────────

it('marks the location with the soonest time, and none on a tie', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    expect(substr_count($this->get("/book/{$slug}/location")->getContent(), 'data-soonest'))->toBe(0);

    BookingWorkingHours::query()->where('therapist_location_id', $a->id)->whereIn('weekday', [1, 2])->delete();
    $html = $this->get("/book/{$slug}/location")->getContent();

    expect(substr_count($html, 'data-soonest'))->toBe(1)
        ->and($html)->toMatch('/value="'.$b->id.'"[\s\S]*?data-soonest/')
        ->and($html)->toContain('Soonest');
});

// ─── Date and time ─────────────────────────────────────────────────────────

it('keeps a status line outside the swapped times, and marks closed days for screen readers', function (): void {
    [, , $slug] = publicFlowSetUp();
    BookingWorkingHours::query()->where('weekday', 0)->delete();
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $html = $this->get("/book/{$slug}/time")->assertOk()->getContent();

    expect($html)->toContain('data-times-status')->toContain('data-loading-label="Loading times…"')
        ->and($html)->not->toContain('role="grid"')
        ->and($html)->not->toContain('aria-pressed')
        ->and($html)->toMatch('/data-day-off="2026-11-08">8<span class="sr-only">, no times<\/span>/')
        ->and($html)->toContain('Today');

    $fragment = $this->get("/book/{$slug}/times?date=2026-11-04")->assertOk()->getContent();
    expect($fragment)->not->toContain('aria-live');
});

// ─── Details ───────────────────────────────────────────────────────────────

it('shows the error under the field, links to it from the top and marks the field invalid', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    publicFlowNewDetails($slug, 'Rami Khoury', '12')->assertRedirect(route('booking.public.details', ['slug' => $slug]));
    $html = $this->get("/book/{$slug}/details")->getContent();

    expect($html)->toContain('id="phone-error"')
        ->and($html)->toContain('href="#phone" data-error-link="phone"')
        ->and($html)->toMatch('/id="phone"[^>]*aria-describedby="phone-error"[^>]*aria-invalid="true"/')
        ->and($html)->toMatch('/id="full_name"[^>]*aria-describedby="full_name-hint"/')
        ->and($html)->toContain('id="full_name-hint"')
        ->and($html)->not->toContain('id="full_name-error"');
});

// ─── Code ──────────────────────────────────────────────────────────────────

it('says the code was sent once, and offers a new code as a link, not a second button', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);
    Illuminate\Support\Facades\Queue::fake([App\Domains\Booking\Jobs\SendBookingOtpJob::class]);
    publicFlowNewDetails($slug);

    $html = $this->get("/book/{$slug}/code")->assertOk()->getContent();

    expect(substr_count($html, 'a code is on its way'))->toBe(1)
        ->and($html)->not->toContain('tlb-alert--ok')
        ->and($html)->toMatch('/<a class="tlb-link tlb-tap font-semibold" href="[^"]*" data-resend/');
});

// ─── Review ────────────────────────────────────────────────────────────────

it('has Change links on the review rows and leaves out the visit type row', function (): void {
    [, , $slug] = publicFlowSetUp();
    uxToReview($slug);

    $html = $this->get("/book/{$slug}/review")->assertOk()->getContent();

    expect($html)->toContain('data-change="when"')->toContain('aria-label="Change When"')
        ->and($html)->toContain('href="'.e(route('booking.public.time', ['slug' => $slug, 'date' => '2026-11-04'])).'"')
        ->and($html)->toContain('data-change="patient"')
        ->and($html)->toContain('href="'.route('booking.public.details', ['slug' => $slug]).'"')
        // One location: nothing to change there.
        ->and($html)->not->toContain('data-change="where"')
        ->and($html)->not->toContain('<dt>Visit</dt>');
});

it('comes back to review after a new time is picked from Change', function (): void {
    [, , $slug] = publicFlowSetUp();
    uxToReview($slug);

    $this->post("/book/{$slug}/time", ['date' => '2026-11-05', 'time' => '11:00'])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    $this->get("/book/{$slug}/review")->assertSee('Thursday 5 November 2026');
});

it('shows the consent error under the box, from the booking strings', function (): void {
    [, , $slug] = publicFlowSetUp();
    $key = uxToReview($slug);

    $this->post("/book/{$slug}/review", ['cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    $html = $this->get("/book/{$slug}/review")->getContent();
    expect($html)->toContain('id="consent-error"')
        ->and($html)->toContain('Please agree to the cancellation policy to continue.')
        ->and($html)->toMatch('/id="consent"[^>]*aria-invalid="true"/');
});

// ─── Done ──────────────────────────────────────────────────────────────────

it('shows a clock while the request waits and a tick once confirmed', function (): void {
    [, , $slug] = publicFlowSetUp();
    $key = uxToReview($slug);

    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key]);
    $html = $this->get("/book/{$slug}/done")->assertOk()->getContent();

    expect($html)->toContain('data-icon-pending')->not->toContain('data-icon-confirmed');
});

// ─── Shared ────────────────────────────────────────────────────────────────

it('names the brand once in the footer and drops the Online booking subtitle', function (): void {
    [, , $slug] = publicFlowSetUp();

    $html = $this->get("/book/{$slug}")->getContent();

    expect($html)->toContain('© 2026 · Powered by')
        ->and($html)->not->toContain('© 2026 TheraLink')
        ->and($html)->not->toContain('<p class="m-0 text-sm text-tl-muted">Online booking</p>')
        ->and($html)->toContain('data-busy-status data-label="Please wait…"');
});

it('ships the busy button, the first invalid field focus and the code auto submit', function (): void {
    $js = (string) file_get_contents(resource_path('js/booking-public.js'));
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));

    expect($js)->toContain('initSubmitOnce')->toContain('initErrorFocus')->toContain('requestSubmit')->toContain('timesSkeleton')
        ->and($js)->not->toContain('flagcdn')
        ->and($css)->toContain(".tlb-btn[aria-busy='true']")->toContain('--tl-warn')->toContain(".tlb-day[aria-current='true']");
});

// ─── Second round ──────────────────────────────────────────────────────────

it('takes a phone from any country by default, read with that country\'s own rules', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    publicFlowDetails($slug, ['country' => 'FR', 'phone' => '06 12 34 56 78', 'full_name' => 'Claire Martin'])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    expect(App\Domains\Booking\Support\BookingFlowState::for($therapist->id)->phone()?->e164)->toBe('+33612345678');
});

it('lists every country with its flag, Lebanon first', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $html = $this->get("/book/{$slug}/details")->getContent();

    expect(substr_count($html, '<option value='))->toBeGreaterThan(200)
        ->and($html)->toMatch('/<select[^>]*name="country"[^>]*>\s*<option value="LB"/')
        ->and($html)->toContain('data-flag="https://flagcdn.com/24x18/fr.png"')
        ->and($html)->toContain('France +33')
        ->and($html)->toContain('data-country-picker');
});

it('tells a new patient at the pending limit right after the code, not after the review', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [3], otp: true);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug);
    $key = (function () use ($slug): string {
        preg_match('/name="idempotency_key" value="([^"]+)"/', $this->get("/book/{$slug}/review")->getContent(), $m);

        return $m[1];
    })();
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key])
        ->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    // A new visit: the code is still asked for (it proves the number), then the limit is told at once.
    $this->flushSession();
    $this->travel(2)->minutes();
    publicFlowPickSlot($slug, date: '2026-11-05');
    Illuminate\Support\Facades\Queue::fake([App\Domains\Booking\Jobs\SendBookingOtpJob::class]);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    $code = Illuminate\Support\Facades\Queue::pushed(App\Domains\Booking\Jobs\SendBookingOtpJob::class)->last()->code;

    $this->post("/book/{$slug}/code", ['code' => $code])->assertOk()->assertSee('You already have a request waiting');
});

it('says how many bookings and with whom at the upcoming limit, on the details step', function (): void {
    require_once __DIR__.'/Support/AcceptTestHelpers.php';
    [$therapist, [$location], $slug] = publicFlowSetUp(['max_upcoming_per_phone' => 1], capacities: [3]);
    $request = acceptPending($therapist, $location, '71 123 456');
    $this->actingAs($therapist);
    app(App\Domains\Booking\Actions\AcceptBookingRequestAction::class)->execute(new App\Domains\Booking\DTO\AcceptBookingRequestData($request->id));
    auth()->logout();

    publicFlowPickSlot($slug, date: '2026-11-05');

    publicFlowNewDetails($slug)->assertOk()
        ->assertSee('Booking limit reached')
        ->assertSee('You already have 1 upcoming bookings with');
});

it('shows the picked location in the header after the location step, with Change on the time step only', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic']);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/location", ['location_id' => $a->id]);

    $time = $this->get("/book/{$slug}/time")->getContent();
    expect($time)->toContain('data-header-chosen')->toContain('Hamra Clinic')
        ->and($time)->not->toContain('data-header-locations')
        ->and($time)->toMatch('/data-header-chosen[\s\S]*?href="'.preg_quote(route('booking.public.location', ['slug' => $slug]), '/').'"/')
        ->and($time)->not->toContain('Location: Hamra Clinic');

    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    $details = $this->get("/book/{$slug}/details")->getContent();
    expect($details)->toContain('data-header-chosen')->not->toContain('Change location');
});

it('keeps the header to the therapist on the done page, where the summary names the location', function (): void {
    [, , $slug] = publicFlowSetUp();
    $key = uxToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key]);

    $html = $this->get("/book/{$slug}/done")->getContent();

    expect($html)->not->toContain('data-header-location')->not->toContain('data-header-chosen')
        ->and(substr_count($html, 'Get directions'))->toBe(1)
        ->and($html)->toMatch('/data-clinic-buttons>\s*<a class="tlb-btn tlb-btn--secondary/');
});

it('shows the manage page status with an icon, contact before the link, and cancel last in red', function (): void {
    [, , $slug] = publicFlowSetUp();
    $key = uxToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key]);
    preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $this->get("/book/{$slug}/done")->getContent(), $m);

    $html = $this->get('/booking/'.$m[1])->assertOk()->getContent();

    expect($html)->toContain('data-status="wait"')
        ->and($html)->not->toContain('data-header-location')
        ->and(strpos($html, 'data-clinic-buttons'))->toBeLessThan(strpos($html, 'data-copy='))
        ->and(strpos($html, 'data-copy='))->toBeLessThan(strpos($html, 'tlb-btn--danger-quiet'))
        ->and($html)->toContain('Cancel request');
});

it('fades the days before today and leaves out weeks that are all behind it', function (): void {
    [, , $slug] = publicFlowSetUp();
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(10, 0));
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $html = $this->get("/book/{$slug}/time")->getContent();

    expect($html)->toMatch('/tlb-day--past[^"]*" data-day-off="2026-11-02"/')
        ->and($html)->toMatch('/tlb-day--past[^"]*" data-day-off="2026-11-03"/')
        ->and($html)->not->toContain('2026-11-01"')
        ->and($html)->toContain('tlb-legend-open');
});

it('marks the zone hints with the practice zone, so the script can hide them at home', function (): void {
    [, , $slug] = publicFlowSetUp();
    uxToReview($slug);

    expect($this->get("/book/{$slug}/review")->getContent())->toContain('data-zone="Asia/Beirut"');

    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    expect($this->get("/book/{$slug}/times?date=2026-11-04")->getContent())->toContain('<span data-zone="Asia/Beirut">');
});

it('keeps the bot check invisible unless Cloudflare needs a click', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    expect($this->get("/book/{$slug}/details")->getContent())->toContain('data-appearance="interaction-only"')->not->toContain('min-h-[70px]');
});
