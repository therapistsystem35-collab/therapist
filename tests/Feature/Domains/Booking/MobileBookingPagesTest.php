<?php

declare(strict_types=1);

use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingSettings;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

/**
 * Mobile and tablet pass: what the markup and the response must carry for phones, in-app browsers and iPads.
 * Real layout (sizes, overflow, tap targets, sticky bar) is checked in a headless browser against the dumped
 * pages, see MobileScreensDumpTest.php.
 */
const MOBILE_VIEWPORT = '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">';

function mobileSubmit(string $slug): void
{
    test()->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect();
}

it('has the viewport meta tag on every booking page', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $pages = [];

    $pages['landing'] = $this->get("/book/{$slug}")->getContent();
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $pages['time'] = $this->get("/book/{$slug}/time")->getContent();
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    $pages['details'] = $this->get("/book/{$slug}/details")->getContent();
    publicFlowNewDetails($slug);
    $pages['review'] = $this->get("/book/{$slug}/review")->getContent();
    mobileSubmit($slug);
    $pages['done'] = $this->get("/book/{$slug}/done")->getContent();
    preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $pages['done'], $m);
    $pages['manage'] = $this->get("/booking/{$m[1]}")->getContent();
    $pages['manage-confirm'] = $this->get("/booking/{$m[1]}/cancel/request")->getContent();
    $pages['manage-gone'] = $this->get('/booking/'.str_repeat('z', 48))->getContent();
    $pages['inactive'] = $this->get('/book/no-such-link')->getContent();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);
    $pages['closed'] = $this->get("/book/{$slug}")->getContent();

    foreach ($pages as $name => $html) {
        expect([$name => str_contains($html, MOBILE_VIEWPORT)])->toBe([$name => true]);
    }
});

it('has the viewport meta tag on the location, code and returning details steps', function (): void {
    [, $locations, $slug] = publicFlowSetUp(capacities: [1, 1], otp: true);

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    expect($this->get("/book/{$slug}/location")->getContent())->toContain(MOBILE_VIEWPORT);

    $this->post("/book/{$slug}/location", ['location_id' => $locations[0]->id]);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowNewDetails($slug);
    expect($this->get("/book/{$slug}/code")->getContent())->toContain(MOBILE_VIEWPORT);
});

it('gives the details fields the right type, inputmode, autocomplete, autocapitalize and enter key', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    $new = $this->get("/book/{$slug}/details")->getContent();

    expect($new)->toContain('id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" enterkeyhint="done"')
        ->and($new)->toContain('id="full_name" name="full_name" type="text" autocomplete="name" autocapitalize="words" enterkeyhint="next"');

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'returning']);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    $returning = $this->get("/book/{$slug}/details")->getContent();

    expect($returning)->toContain('type="tel" inputmode="tel" autocomplete="tel-national" enterkeyhint="next"')
        ->and($returning)->toContain('id="file_number" name="file_number" type="text" inputmode="text" autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" enterkeyhint="done"');
});

it('puts the main action of every step page in the sticky action bar', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $time = $this->get("/book/{$slug}/time?date=2026-11-04")->getContent();
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    $details = $this->get("/book/{$slug}/details")->getContent();
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowNewDetails($slug);
    $code = $this->get("/book/{$slug}/code")->getContent();

    foreach (['time' => $time, 'details' => $details, 'code' => $code] as $name => $html) {
        expect([$name => str_contains($html, 'class="tlb-form"')])->toBe([$name => true]);
        expect([$name => preg_match('#class="tlb-actionbar[^"]*">\s*<button type="submit" class="tlb-btn tlb-btn--primary"#', $html)])->toBe([$name => 1]);
    }
});

it('puts the review and cancel confirmation actions in the sticky action bar', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug);
    $review = $this->get("/book/{$slug}/review")->getContent();
    mobileSubmit($slug);
    preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $this->get("/book/{$slug}/done")->getContent(), $m);
    $confirm = $this->get("/booking/{$m[1]}/cancel/request")->getContent();

    // The review button waits for the bot check (partials/turnstile-submit).
    expect($review)->toMatch('#class="tlb-actionbar">\s*<button type="submit" class="tlb-btn tlb-btn--primary"[^>]*data-turnstile-submit[^>]*>\s*<span data-label-ready>Send request#')
        ->and($review)->toContain('data-consent-row')
        ->and($confirm)->toMatch('#class="tlb-actionbar">\s*<button type="submit" class="tlb-btn tlb-btn--primary tlb-btn--danger">#');
});

it('styles the action bar sticky on phones with the safe area, and inline from tablet', function (): void {
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));

    expect($css)->toContain('.tlb-actionbar')->toContain('position: sticky')->toContain('.tlb-form')->toContain('display: contents')
        ->and($css)->toContain('env(safe-area-inset-bottom)')
        ->and($css)->toContain('position: static')
        ->and($css)->toContain('min-height: 100dvh')
        ->and($css)->toContain('overflow-x: clip')
        ->and($css)->toContain('prefers-reduced-motion: reduce')
        ->and($css)->toContain('@media (hover: hover)')
        ->and($css)->toContain('font-size: max(16px, 1rem)')
        ->and($css)->toContain('repeat(3, minmax(0, 1fr))');
});

it('keeps every :hover rule inside the hover media query', function (): void {
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));
    $outside = preg_replace('/@media \(hover: hover\) \{.*?\n    \}\n/s', '', $css);

    expect($outside)->not->toContain(':hover');
});

it('serves the .ics as a calendar with a filename so iOS and Android open or download it', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    publicFlowPickSlot($slug, 'returning', '2026-11-04', '10:00');
    publicFlowReturningDetails($slug, $patient->file_no);
    mobileSubmit($slug);
    preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $this->get("/book/{$slug}/done")->getContent(), $m);

    $manage = $this->get("/booking/{$m[1]}")->assertOk();
    $manage->assertSee("/booking/{$m[1]}/calendar/ics", false);
    $manage->assertSee('target="_blank" rel="noopener noreferrer"', false);

    $ics = $this->get("/booking/{$m[1]}/calendar/ics")->assertOk();
    expect($ics->headers->get('Content-Type'))->toBe('text/calendar; charset=utf-8')
        ->and($ics->headers->get('Content-Disposition'))->toBe('inline; filename="appointment.ics"')
        ->and($ics->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($ics->getContent())->toContain('BEGIN:VCALENDAR');

    $this->get("/booking/{$m[1]}/calendar/google")->assertRedirect();
});

it('offers copy, a selectable link field for browsers without the clipboard, and share on the done and manage pages', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug);
    mobileSubmit($slug);
    $done = $this->get("/book/{$slug}/done")->getContent();
    preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $done, $m);
    $manage = $this->get("/booking/{$m[1]}")->getContent();

    foreach ([$done, $manage] as $html) {
        expect($html)->toContain('data-copy="')->toContain('data-share="')
            ->toContain('data-copy-fallback')->toContain('readonly')->toContain('Press and hold to copy');
    }
});

it('renders the bot check compact below 360px and keeps it inside its column', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    $html = $this->get("/book/{$slug}/details")->getContent();
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));

    expect($html)->toContain('data-turnstile-box')->toContain('window.innerWidth < 360')->toContain("'data-size', 'compact'")
        ->and($css)->toContain('.tlb-turnstile')->toContain('max-width: 100%');
});

it('keeps what was typed when the language is switched, through the details form hook', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    $js = (string) file_get_contents(resource_path('js/booking-public.js'));

    expect($this->get("/book/{$slug}/details")->getContent())->toContain('data-persist-form')->toContain('?lang=ar')
        ->and($js)->toContain('initLanguagePersist')->toContain('data-locale-switcher');
});

it('has no fixed backgrounds, fixed positioning or backdrop effects that break iOS Safari and in-app browsers', function (): void {
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));

    expect($css)->not->toContain('background-attachment: fixed')
        ->and($css)->not->toContain('position: fixed')
        ->and($css)->not->toContain('backdrop-filter');
});

it('uses a 640px column and a stacked footer with 44px links', function (): void {
    [, , $slug] = publicFlowSetUp();
    $html = $this->get("/book/{$slug}")->getContent();

    expect($html)->toContain('max-w-[640px]')->toContain('tlb-gutter')->toContain('flex-col items-center')
        ->and(substr_count($html, 'tlb-tap'))->toBeGreaterThanOrEqual(2);
});
