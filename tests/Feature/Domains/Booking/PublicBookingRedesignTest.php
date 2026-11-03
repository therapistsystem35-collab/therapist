<?php

declare(strict_types=1);

use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingSettings;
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
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    $this->get("/book/{$slug}")
        ->assertOk()
        ->assertBookingSee('Not accepting online bookings', '+961 71 123 456', 'tel:+96171123456', 'Online booking', 'Powered by');
});

// ─── Header, body, footer ──────────────────────────────────────────────────

it('has a white header with the therapist, the location and the language switch, and no navy bar', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $location->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5', 'maps_url' => null]);

    // The colours and the width of the shell: resources/js/spa/shells/BookingLayout.tsx.
    $landing = $this->get("/book/{$slug}")->assertOk()->assertBookingSee(
        $therapist->fullName(), 'Online booking', 'Hamra Clinic', 'Hamra Street 5',
        'https://www.google.com/maps/search/?api=1&query=Hamra%20Street%205', 'Get directions', 'English', 'Arabic',
    );

    expect(bookingProps($landing)['therapist']['initials'])->toBe($therapist->initials());
});

it('says Available at N locations in the header when several are offered', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);

    $this->get("/book/{$slug}")->assertBookingSee('Available at 2 locations');
});

it('has a footer with Powered by TheraLink and links to the existing Terms and Privacy pages', function (): void {
    [, , $slug] = publicFlowSetUp();

    // The footer links (/en/policies and #security-and-privacy): resources/js/spa/lib/booking/foundation.test.ts.
    $this->get("/book/{$slug}")->assertBookingSee('Powered by', 'TheraLink', 'Terms', 'Privacy');

    $this->get(url('/en/policies'))->assertOk();
});

it('uses the same header and footer on the inactive page and the manage page', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestPhone($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);

    foreach (['/book/ZZZZ-9999', '/booking/'.$created->plainToken, '/booking/'.str_repeat('z', 48)] as $path) {
        $this->get($path)->assertBookingSee('Online booking', 'Powered by');
    }

    $this->get('/booking/'.$created->plainToken)->assertBookingSee($therapist->fullName())->assertManageSee('Wednesday 4 November 2026');
});

// ─── Step 1 ────────────────────────────────────────────────────────────────

it('opens with two equal whole-card choices for a new or returning patient', function (): void {
    [, , $slug] = publicFlowSetUp();

    // Two whole-card choices side by side: resources/js/spa/lib/booking/landing.test.ts.
    $this->get("/book/{$slug}")->assertOk()
        ->assertBookingSee('Are you a new or returning patient?', 'First time visiting', "I've been here before")
        ->assertBookingDontSee('Step 1 of');
});

// ─── Later steps: progress, back, one primary button ───────────────────────

it('shows Step N of M, a thin progress bar, a Back link and one primary button on every later step', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $details = $this->get("/book/{$slug}/details")->assertOk()->assertBookingSee('Step 2 of 3', 'Back');
    expect(bookingProps($details)['progress'])->toMatchArray(['step' => 2, 'total' => 3]);

    publicFlowNewDetails($slug);
    $this->get("/book/{$slug}/review")->assertBookingSee('Step 3 of 3', 'Send request');
});

it('counts the location step only with several locations, and the code step only with codes on for a new patient', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->get("/book/{$slug}/location")->assertBookingSee('Step 1 of 4');

    [, , $otpSlug] = publicFlowSetUp(otp: true);
    $this->get("/book/{$otpSlug}");
    $this->post("/book/{$otpSlug}/type", ['patient_type' => 'new']);
    $this->get("/book/{$otpSlug}/time")->assertBookingSee('Step 1 of 4');

    $this->post("/book/{$otpSlug}/type", ['patient_type' => 'returning']);
    $this->get("/book/{$otpSlug}/time")->assertBookingSee('Step 1 of 3');
});

// ─── Location step ─────────────────────────────────────────────────────────

it('lists locations as cards with address, next available day and directions', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5']);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    // A card is the choice itself, with no Continue: resources/js/spa/lib/booking/location.test.ts.
    $location = $this->get("/book/{$slug}/location")->assertOk()
        ->assertBookingSee('Hamra Clinic', 'Hamra Street 5', 'Next available: Today, ', 'Get directions')
        ->assertBookingDontSee('Continue');

    expect(array_column(array_column(bookingProps($location)['rows'], 'location'), 'id'))->toContain($a->id);
});

// ─── Date and time ─────────────────────────────────────────────────────────

it('shows a day strip with today marked, times as chips by part of day, and the zone and length once', function (): void {
    [, , $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $time = $this->get("/book/{$slug}/time?date=2026-11-04")->assertOk()
        ->assertBookingSee('Available times, Wednesday 4 November', 'Morning', 'Afternoon', 'Evening');
    $text = bookingPageText($time);

    expect(bookingProps($time)['date'])->toBe('2026-11-04')
        ->and(collect(bookingProps($time)['calendar']['weeks'])->flatten(1)->firstWhere('today', true)['date'])->toBe('2026-11-02')
        ->and(substr_count($text, 'Times are in Beirut time.'))->toBe(1)
        ->and(substr_count($text, 'Session length: 60 min'))->toBe(1);
});

it('greys out days with no times', function (): void {
    [, , $slug] = publicFlowSetUp();
    // Nothing on Sundays.
    App\Domains\Booking\Models\BookingWorkingHours::query()->where('weekday', 0)->delete();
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

    $time = $this->get("/book/{$slug}/time?date=2026-11-03")
        ->assertOk()
        ->assertBookingSee('No times left this day. Try another day.', 'Next available day: Thursday 5 November');

    expect(bookingProps($time)['nextDate']['date'])->toBe('2026-11-05');
});

// ─── Details and code ──────────────────────────────────────────────────────

it('has a +961 country code select with a flag and the number field, and no code line with codes off', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $details = $this->get("/book/{$slug}/details")->assertOk()->assertBookingDontSee("We'll send a code on WhatsApp.");

    expect(bookingProps($details)['countries'][0])->toBe(['code' => 'LB', 'dial' => '961', 'name' => 'Lebanon', 'example' => '71 123 456', 'flag' => 'https://flagcdn.com/24x18/lb.png'])
        ->and(bookingScreen($details)['turnstile_enabled'])->toBeTrue();
});

it('stores the number typed with the selected country code', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    publicFlowDetails($slug, ['country' => 'LB', 'phone' => '03 123 456', 'full_name' => 'Rami Khoury'])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    expect(App\Domains\Booking\Support\BookingFlowState::for($therapist->id)->phone()?->e164)->toBe('+9613123456');
});

it('with codes on, sends the code and shows six code boxes, a plain fallback, the resend countdown and the clinic phone', function (): void {
    [, [$location], $slug] = publicFlowSetUp(otp: true);
    $location->update(['phone' => '71123456']);
    publicFlowPickSlot($slug);
    Queue::fake([SendBookingOtpJob::class]);

    $this->get("/book/{$slug}/details")->assertBookingSee("We'll send a code on WhatsApp.", 'Send code');
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    Queue::assertPushed(SendBookingOtpJob::class);

    // One one-time-code field stands in for the six boxes: resources/js/spa/lib/booking/code.test.ts.
    $code = $this->get("/book/{$slug}/code")->assertOk()->assertBookingSee('Enter the code', 'New code in 1:00', '+961 71 123 456', 'tel:+96171123456');

    expect(bookingProps($code)['cooldown'])->toBe(60);
});

it('with codes on, puts the number back in the field for Send a new code', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));

    $details = bookingProps($this->get("/book/{$slug}/details"));

    expect($details['phoneNational'])->toBe('71 123 456')->and($details['fullName'])->toBe('Rami Khoury');
});

it('ships the progressive enhancement script for the code boxes, the countdown, the flag and the copy button', function (): void {
    $js = (string) file_get_contents(resource_path('js/booking-public.js'));

    expect($js)->toContain('data-otp')->toContain('paste')->toContain('Backspace')->toContain('data-resend')->toContain('data-country')->toContain('data-copy');
});

// ─── Details, review, done ─────────────────────────────────────────────────

it('shows one name field with the child hint for a new patient', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $this->get("/book/{$slug}/details")->assertBookingSee('Full name', "Booking for a child? Enter the child's name.");
});

it('shows the review summary card with date, time, length, therapist, location and patient', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    redesignToReview($slug);

    $this->get("/book/{$slug}/review")
        ->assertBookingSee('Wednesday 4 November 2026', '10:00 AM', '60 min', $therapist->fullName(), $location->name, 'Rami Khoury')
        ->assertBookingSee('Get directions', 'I agree to the cancellation policy', 'Send request');
});

it('ends with a large check, the summary card, the manage link to save, a copy button and Call and WhatsApp the clinic', function (): void {
    [, , $slug] = publicFlowSetUp();
    redesignToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect();

    $done = $this->get("/book/{$slug}/done")
        ->assertOk()
        ->assertBookingSee('The clinic will contact you to confirm the time.', 'Wednesday 4 November 2026', 'Manage your booking')
        ->assertBookingSee('Save this link to check or cancel your booking.', 'WhatsApp the clinic', 'https://wa.me/')
        ->assertBookingDontSee('Details come on WhatsApp.');

    expect(bookingProps($done)['manageUrl'])->toStartWith(url('/booking/'));
});

// ─── Arabic ────────────────────────────────────────────────────────────────

it('renders the redesigned pages right to left in Arabic with short Arabic copy and logical layout classes', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}?lang=ar")->assertOk()->assertSee('dir="rtl"', false)->assertSee('lang="ar"', false)
        ->assertBookingSee('الحجز عبر الإنترنت', 'هل أنت مريض جديد أم سابق؟', 'مدعوم من');

    publicFlowPickSlot($slug);
    $this->get("/book/{$slug}/time?lang=ar")->assertBookingSee('الخطوة 1 من 3', 'رجوع');
});

it('uses logical utilities only in the booking views', function (): void {
    foreach (glob(resource_path('views/booking/{,partials/}*.blade.php'), GLOB_BRACE) as $file) {
        $source = (string) file_get_contents($file);

        expect([basename($file) => preg_match('/class="[^"]*(?<![-:\w])(ml|mr|pl|pr|text-left|text-right|left|right)-[\w\[]/', $source) === 1])->toBe([basename($file) => false]);
    }
});
