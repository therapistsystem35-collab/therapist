<?php

declare(strict_types=1);

use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingSettings;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

/**
 * Mobile and tablet pass: what the response must carry for phones, in-app browsers and iPads. The markup
 * (sticky action bar, field keyboards, 640px column, 44px footer links, new-tab calendar link) is checked
 * on the React screens: resources/js/spa/lib/booking/mobile.test.ts.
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

it('links Add to Google Calendar from the manage page and has no .ics file', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    publicFlowPickSlot($slug, 'returning', '2026-11-04', '10:00');
    config()->set('booking.otp_enabled', true);
    publicFlowReturningVerified($slug, (string) bookingCodeFor($patient));
    mobileSubmit($slug);
    preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $this->get("/book/{$slug}/done")->getContent(), $m);

    $manage = $this->get("/booking/{$m[1]}")->assertOk();
    expect(bookingProps($manage)['calendarUrls']['google'])->toEndWith("/booking/{$m[1]}/calendar/google")
        ->and($manage->getContent())->not->toContain('/calendar/ics');

    $this->get("/booking/{$m[1]}/calendar/google")->assertRedirect();
    $this->get("/booking/{$m[1]}/calendar/ics")->assertNotFound();
});

it('gives the done and manage pages the link to copy and share', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug);
    mobileSubmit($slug);
    $done = $this->get("/book/{$slug}/done");
    preg_match('#/booking/([A-Za-z0-9_-]{20,128})#', $done->getContent(), $m);

    expect(bookingProps($done)['manageUrl'])->toEndWith("/booking/{$m[1]}")
        ->and(bookingProps($this->get("/booking/{$m[1]}"))['manageUrl'])->toEndWith("/booking/{$m[1]}");
});
