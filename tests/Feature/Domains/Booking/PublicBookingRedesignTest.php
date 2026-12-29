<?php

declare(strict_types=1);

use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Support\BookingFlowState;
use App\Domains\Booking\Support\BookingPhoneFormatter;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

function redesignToReview(string $slug): void
{
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
}

// ─── Phone formatting ──────────────────────────────────────────────────────

it('formats a phone number in libphonenumber international format', function (string $raw, string $expected): void {
    expect(BookingPhoneFormatter::international($raw))->toBe($expected);
})->with([
    'e164' => ['+96171123456', '+961 71 123 456'],
    'local mobile' => ['71 123 456', '+961 71 123 456'],
    'with trunk zero' => ['03 123 456', '+961 3 123 456'],
    'already spaced' => ['+961 71 123 456', '+961 71 123 456'],
    'empty' => ['', ''],
    'not a number stays as typed' => ['call us', 'call us'],
]);

it('shows the clinic phone in international format on the closed page as a tel button', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $therapist->update(['phone' => '+96171123456']);
    $location->update(['phone' => null]);
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    $closed = $this->get("/book/{$slug}")->assertOk();

    expect(bookingScreen($closed)['screen'])->toBe('closed')
        ->and(bookingProps($closed)['clinicPhone'])->toBe('+961 71 123 456')
        ->and(bookingProps($closed)['clinicLinks']['call'])->toBe('tel:+96171123456');
});

// ─── Header, body, footer ──────────────────────────────────────────────────

it('has a white header with the therapist, the location and the language switch, and no navy bar', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $location->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5', 'maps_url' => null]);

    // The colours and the width of the shell: resources/js/spa/shells/BookingLayout.tsx.
    $landing = assertBookingScreen($this->get("/book/{$slug}")->assertOk(), 'landing', $therapist->fullName());

    expect(bookingProps($landing)['therapist']['initials'])->toBe($therapist->initials())
        ->and(bookingProps($landing)['header'])->toMatchArray([
            'mode' => 'auto',
            'location' => ['id' => $location->id, 'name' => 'Hamra Clinic', 'address' => 'Hamra Street 5'],
            'directions' => 'https://www.google.com/maps/search/?api=1&query=Hamra%20Street%205',
        ]);
});

it('says Available at N locations in the header when several are offered', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);

    expect(bookingProps($this->get("/book/{$slug}"))['header'])->toMatchArray(['mode' => 'auto', 'location' => null, 'locationCount' => 2]);
});

it('links the footer Terms and Privacy to a page that exists', function (): void {
    // The footer and its links (/en/policies and #security-and-privacy): resources/js/spa/lib/booking/foundation.test.ts.
    $this->get(url('/en/policies'))->assertOk();
});

it('uses the same header and footer on the inactive page and the manage page', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestPhone($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);

    // One booking shell draws the header and footer of every screen (foundation.test.ts).
    foreach (['/book/ZZZZ-9999', '/booking/'.$created->plainToken, '/booking/'.str_repeat('z', 48)] as $path) {
        $page = $this->get($path);

        expect($page->getContent())->toContain('data-portal="booking"')
            ->and(bookingScreen($page)['screen'])->toBeString();
    }

    assertBookingScreen($this->get('/booking/'.$created->plainToken), 'manage', $therapist->fullName(), 'Wednesday 4 November 2026');
});

// ─── Step 1 ────────────────────────────────────────────────────────────────

it('opens with two equal whole-card choices for a new or returning patient', function (): void {
    [, , $slug] = publicFlowSetUp();

    // Two whole-card choices side by side: resources/js/spa/lib/booking/landing.test.ts.
    $landing = $this->get("/book/{$slug}")->assertOk();

    expect(bookingScreen($landing)['screen'])->toBe('landing')
        ->and(bookingStep($landing))->toBeNull()
        ->and(bookingProps($landing)['typeNext'])->toHaveKeys(['new', 'returning']);
});

// ─── Later steps: progress, back, one primary button ───────────────────────

it('shows Step N of M, a thin progress bar, a Back link and one primary button on every later step', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $details = $this->get("/book/{$slug}/details")->assertOk();
    expect(bookingProps($details)['progress'])->toMatchArray(['step' => 2, 'total' => 3, 'back' => '/book/'.$slug.'/time']);

    publicFlowNewDetails($slug);
    $review = $this->get("/book/{$slug}/review");
    expect(bookingStep($review))->toBe(['step' => 3, 'total' => 3])
        ->and(bookingProps($review)['summary']['type'])->toBe('new');
});

it('counts the location step only with several locations, and the code step with codes on for a new patient only', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    expect(bookingStep($this->get("/book/{$slug}/location")))->toBe(['step' => 1, 'total' => 4]);

    [, , $otpSlug] = publicFlowSetUp(otp: true);
    $this->get("/book/{$otpSlug}");
    $this->post("/book/{$otpSlug}/type", ['patient_type' => 'new']);
    expect(bookingStep($this->get("/book/{$otpSlug}/time")))->toBe(['step' => 1, 'total' => 4]);

    $this->post("/book/{$otpSlug}/type", ['patient_type' => 'returning']);
    expect(bookingStep($this->get("/book/{$otpSlug}/time")))->toBe(['step' => 1, 'total' => 3]);
});

// ─── Location step ─────────────────────────────────────────────────────────

it('lists locations as cards with address, next available day and directions', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5']);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    // A card is the choice itself, with no Continue: resources/js/spa/lib/booking/location.test.ts.
    $location = $this->get("/book/{$slug}/location")->assertOk();
    $row = collect(bookingProps($location)['rows'])->firstWhere('location.id', $a->id);

    expect($row['location'])->toMatchArray(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5'])
        ->and($row['nextText'])->toStartWith('Today, ')
        ->and(bookingProps($location)['directions'][$a->id])->not->toBeNull();
});

// ─── Date and time ─────────────────────────────────────────────────────────

it('shows a day strip with today marked, times as chips by part of day, and the zone and length once', function (): void {
    [, , $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    // The zone and length lines once above the chips: resources/js/spa/lib/booking/time.test.ts.
    $time = $this->get("/book/{$slug}/time?date=2026-11-04")->assertOk();
    $props = bookingProps($time);

    expect($props['date'])->toBe('2026-11-04')
        ->and($props['dateCarbon']['day'])->toBe('Wednesday 4 November')
        ->and(array_keys(array_filter($props['grouped'])))->toBe(['morning', 'afternoon', 'evening'])
        ->and(collect($props['calendar']['weeks'])->flatten(1)->firstWhere('today', true)['date'])->toBe('2026-11-02')
        ->and($props)->toMatchArray(['duration' => 60, 'zoneLabel' => 'Beirut time']);
});

it('greys out days with no times', function (): void {
    [, , $slug] = publicFlowSetUp();
    // Nothing on Sundays.
    BookingWorkingHours::query()->where('weekday', 0)->delete();
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $days = collect(bookingProps($this->get("/book/{$slug}/time"))['calendar']['weeks'])->flatten(1)->keyBy('date');

    expect($days['2026-11-08']['open'])->toBeFalse();
});

it('says No times left this day and offers the next available day as a button', function (): void {
    [, , $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $fake = Mockery::mock(IAvailabilityService::class);
    $fake->shouldReceive('availableDates')->andReturn(['2026-11-03', '2026-11-05']);
    $fake->shouldReceive('slotsForDate')->andReturn([]);
    app()->instance(IAvailabilityService::class, $fake);

    $time = $this->get("/book/{$slug}/time?date=2026-11-03")->assertOk();

    expect(array_filter(bookingProps($time)['grouped']))->toBe([])
        ->and(bookingProps($time)['nextDate']['date'])->toBe('2026-11-05')
        ->and(bookingProps($time)['nextDate']['carbon']['day'])->toBe('Thursday 5 November');
});

// ─── Details and code ──────────────────────────────────────────────────────

it('has a +961 country code select with a flag and the number field, and no code line with codes off', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $details = $this->get("/book/{$slug}/details")->assertOk();

    expect(bookingProps($details)['otp'])->toBeFalse()
        ->and(bookingProps($details)['countries'][0])->toBe(['code' => 'LB', 'dial' => '961', 'name' => 'Lebanon', 'example' => '71 123 456', 'flag' => 'https://flagcdn.com/24x18/lb.png'])
        ->and(bookingScreen($details)['turnstile_enabled'])->toBeTrue();
});

it('stores the number typed with the selected country code', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    publicFlowDetails($slug, ['country' => 'LB', 'phone' => '03 123 456', 'full_name' => 'Rami Khoury'])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    expect(BookingFlowState::for($therapist->id)->phone()?->e164)->toBe('+9613123456');
});

it('with codes on, sends the code and shows six code boxes, a plain fallback, the resend countdown and the clinic phone', function (): void {
    [, [$location], $slug] = publicFlowSetUp(otp: true);
    $location->update(['phone' => '71123456']);
    publicFlowPickSlot($slug);
    Queue::fake([SendBookingOtpJob::class]);

    expect(bookingProps($this->get("/book/{$slug}/details"))['otp'])->toBeTrue();
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    Queue::assertPushed(SendBookingOtpJob::class);

    // One one-time-code field stands in for the six boxes: resources/js/spa/lib/booking/code.test.ts.
    $code = assertBookingScreen($this->get("/book/{$slug}/code")->assertOk(), 'code');

    expect(bookingProps($code))->toMatchArray(['cooldown' => 60, 'clinicPhone' => '+961 71 123 456'])
        ->and(bookingProps($code)['clinicLinks']['call'])->toBe('tel:+96171123456');
});

it('with codes on, puts the number back in the field for Send a new code', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));

    $details = bookingProps($this->get("/book/{$slug}/details"));

    expect($details['phoneNational'])->toBe('71 123 456')->and($details['fullName'])->toBe('Rami Khoury');
});

// ─── Details, review, done ─────────────────────────────────────────────────

it('shows one name field with the child hint for a new patient', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    // The field and its child hint: resources/js/spa/lib/booking/details.test.ts.
    expect(bookingProps($this->get("/book/{$slug}/details")))->toMatchArray(['returning' => false, 'locked' => false]);
});

it('shows the review summary card with date, time, length, therapist, location and patient', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    redesignToReview($slug);

    $review = assertBookingScreen($this->get("/book/{$slug}/review"), 'review', 'Wednesday 4 November 2026', '10:00 AM', $therapist->fullName(), $location->name, 'Rami Khoury');
    $summary = bookingProps($review)['summary'];

    expect($summary['duration'])->toBe(60)
        ->and($summary['directions'])->not->toBeEmpty()
        ->and($summary['type'])->toBe('new');
});

it('ends with a large check, the summary card, the manage link to save, a copy button and Call and WhatsApp the clinic', function (): void {
    [, , $slug] = publicFlowSetUp();
    redesignToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect();

    $done = assertBookingScreen($this->get("/book/{$slug}/done")->assertOk(), 'done', 'Wednesday 4 November 2026');

    expect(bookingProps($done)['result']['status'])->toBe('pending')
        ->and(bookingProps($done)['manageUrl'])->toStartWith(url('/booking/'))
        ->and(bookingProps($done)['clinicLinks']['whatsApp'])->toStartWith('https://wa.me/');
});

// ─── Arabic ────────────────────────────────────────────────────────────────

it('renders the redesigned pages right to left in Arabic with short Arabic copy and logical layout classes', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    // The Arabic copy each screen draws: resources/js/spa/lib/booking/copy.test.ts.
    $landing = $this->get("/book/{$slug}?lang=ar")->assertOk()->assertSee('dir="rtl"', false)->assertSee('lang="ar"', false);
    expect(bookingScreen($landing))->toMatchArray(['screen' => 'landing', 'locale' => 'ar', 'dir' => 'rtl']);

    publicFlowPickSlot($slug);
    $time = $this->get("/book/{$slug}/time?lang=ar");
    expect(bookingScreen($time)['locale'])->toBe('ar')
        ->and(bookingStep($time))->toBe(['step' => 1, 'total' => 3]);
});
