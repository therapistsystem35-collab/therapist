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
        ->assertSee('Not accepting online bookings')
        ->assertSee('+961 71 123 456')
        ->assertSee('href="tel:+96171123456"', false)
        ->assertSee('Online booking')
        ->assertSee('Powered by');
});

// ─── Header, body, footer ──────────────────────────────────────────────────

it('has a white header with the therapist, the location and the language switch, and no navy bar', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $location->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5', 'maps_url' => null]);

    $html = $this->get("/book/{$slug}")->assertOk()->getContent();

    expect($html)->toContain($therapist->initials())
        ->and($html)->toContain($therapist->fullName())
        ->and($html)->toContain('Online booking')
        ->and($html)->toContain('Hamra Clinic')->toContain('Hamra Street 5')
        ->and($html)->toContain('https://www.google.com/maps/search/?api=1&amp;query=Hamra%20Street%205')
        ->and($html)->toContain('Get directions')
        ->and($html)->toContain('?lang=ar')
        ->and($html)->not->toContain('bg-tl-navy')
        ->and($html)->toContain('bg-white')
        ->and($html)->toContain('max-w-[640px]');
});

it('says Available at N locations in the header when several are offered', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);

    $this->get("/book/{$slug}")->assertSee('Available at 2 locations');
});

it('has a footer with Powered by TheraLink and links to the existing Terms and Privacy pages', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}")
        ->assertSee('Powered by')->assertSee('TheraLink')
        ->assertSee('href="'.url('/en/policies').'"', false)
        ->assertSee('href="'.url('/en/policies').'#security-and-privacy"', false);

    $this->get(url('/en/policies'))->assertOk();
});

it('uses the same header and footer on the inactive page and the manage page', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    createRequestPhone($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);

    foreach (['/book/ZZZZ-9999', '/booking/'.$created->plainToken, '/booking/'.str_repeat('z', 48)] as $path) {
        $this->get($path)->assertSee('Online booking')->assertSee('Powered by')->assertSee('max-w-[640px]', false)->assertDontSee('bg-tl-navy', false);
    }

    $this->get('/booking/'.$created->plainToken)->assertSee($therapist->fullName())->assertSee('When');
});

// ─── Step 1 ────────────────────────────────────────────────────────────────

it('opens with two equal whole-card choices for a new or returning patient', function (): void {
    [, , $slug] = publicFlowSetUp();

    $html = $this->get("/book/{$slug}")->assertOk()->getContent();

    expect($html)->toContain('Are you a new or returning patient?')
        ->and($html)->toContain('First time visiting')->toContain('I&#039;ve been here before')
        ->and(substr_count($html, 'class="tlb-choice'))->toBe(2)
        ->and($html)->toContain('min-[600px]:grid-cols-2')
        ->and($html)->not->toContain('Step 1 of');
});

// ─── Later steps: progress, back, one primary button ───────────────────────

it('shows Step N of M, a thin progress bar, a Back link and one primary button on every later step', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $details = $this->get("/book/{$slug}/details")->assertOk();
    $details->assertSee('Step 2 of 3')->assertSee('class="tlb-progress"', false)->assertSee('Back')->assertSee('max="3" value="2"', false);
    expect(substr_count($details->getContent(), 'tlb-btn--primary'))->toBe(1);

    publicFlowNewDetails($slug);
    $review = $this->get("/book/{$slug}/review")->assertSee('Step 3 of 3')->assertSee('Send request');
    expect(substr_count($review->getContent(), 'tlb-btn--primary'))->toBe(1);
});

it('counts the location step only with several locations, and the code step only with codes on for a new patient', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->get("/book/{$slug}/location")->assertSee('Step 1 of 4');

    [, , $otpSlug] = publicFlowSetUp(otp: true);
    $this->get("/book/{$otpSlug}");
    $this->post("/book/{$otpSlug}/type", ['patient_type' => 'new']);
    $this->get("/book/{$otpSlug}/time")->assertSee('Step 1 of 4');

    $this->post("/book/{$otpSlug}/type", ['patient_type' => 'returning']);
    $this->get("/book/{$otpSlug}/time")->assertSee('Step 1 of 3');
});

// ─── Location step ─────────────────────────────────────────────────────────

it('lists locations as cards with address, next available day and directions', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5']);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $this->get("/book/{$slug}/location")
        ->assertOk()
        ->assertSee('Hamra Clinic')->assertSee('Hamra Street 5')
        ->assertSee('Next available: Monday 2 November')
        ->assertSee('Get directions')
        ->assertSee('name="location_id" value="'.$a->id.'"', false)
        ->assertSee('data-location-choice', false)
        ->assertDontSee('>Continue<', false);
});

// ─── Date and time ─────────────────────────────────────────────────────────

it('shows a day strip with today marked, times as chips by part of day, and the zone and length once', function (): void {
    [, , $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $html = $this->get("/book/{$slug}/time?date=2026-11-04")->assertOk()->getContent();

    expect($html)->toContain('aria-current="true"')
        ->and($html)->toContain('tlb-day--today')
        ->and($html)->toContain('Available times, Wednesday 4 November')
        ->and($html)->not->toContain('data-day="')
        ->and($html)->toContain('Morning')->toContain('Afternoon')->toContain('Evening')
        ->and($html)->toContain('class="tlb-chip"')
        ->and($html)->toContain('type="radio" data-slot name="time"')
        ->and(substr_count($html, 'Times are in Beirut time.'))->toBe(1)
        ->and(substr_count($html, 'Session length: 60 min'))->toBe(1);
});

it('greys out days with no times', function (): void {
    [, , $slug] = publicFlowSetUp();
    // Nothing on Sundays.
    App\Domains\Booking\Models\BookingWorkingHours::query()->where('weekday', 0)->delete();
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $this->get("/book/{$slug}/time")->assertSee('data-day-off="2026-11-08"', false)->assertDontSee('data-cal-day="2026-11-08"', false);
});

it('says No times left this day and offers the next available day as a button', function (): void {
    [, , $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $fake = Mockery::mock(IAvailabilityService::class);
    $fake->shouldReceive('availableDates')->andReturn(['2026-11-03', '2026-11-05']);
    $fake->shouldReceive('slotsForDate')->andReturn([]);
    $fake->shouldReceive('nextAvailableDate')->andReturn('2026-11-03');
    app()->instance(IAvailabilityService::class, $fake);

    $this->get("/book/{$slug}/time?date=2026-11-03")
        ->assertOk()
        ->assertSee('No times left this day. Try another day.')
        ->assertSee('Next available day: Thursday 5 November')
        ->assertSee('date=2026-11-05', false);
});

// ─── Details and code ──────────────────────────────────────────────────────

it('has a +961 country code select with a flag and the number field, and no code line with codes off', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $html = $this->get("/book/{$slug}/details")->assertOk()->getContent();

    expect($html)->toContain('name="country"')
        ->and($html)->toMatch('/<option value="LB" data-flag="https:\/\/flagcdn\.com\/24x18\/lb\.png" data-dial="961" data-example="71 123 456" selected>Lebanon \+961<\/option>/')
        ->and($html)->toContain('data-country-dial>+961</span>')
        ->and($html)->toContain('placeholder="71 123 456"')
        ->and($html)->toContain('name="phone"')
        ->and($html)->not->toContain('We&#039;ll send a code on WhatsApp.')
        ->and($html)->toContain('cf-turnstile');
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

    $this->get("/book/{$slug}/details")->assertSee('We&#039;ll send a code on WhatsApp.', false)->assertSee('Send code');
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    Queue::assertPushed(SendBookingOtpJob::class);

    $html = $this->get("/book/{$slug}/code")->assertOk()->getContent();

    expect(preg_match_all('/data-otp-box(?!es)/', $html))->toBe(6)
        ->and($html)->toContain('Enter the code')
        ->and($html)->toContain('data-otp-fallback')
        ->and($html)->toContain('autocomplete="one-time-code"')
        ->and($html)->toContain('data-resend')->toContain('data-seconds="60"')->toContain('New code in :time')
        ->and($html)->toContain('+961 71 123 456')->toContain('href="tel:+96171123456"');
});

it('with codes on, puts the number back in the field for Send a new code', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));

    $this->get("/book/{$slug}/details")->assertSee('value="71 123 456"', false)->assertSee('value="Rami Khoury"', false);
});

it('ships the progressive enhancement script for the code boxes, the countdown, the flag and the copy button', function (): void {
    $js = (string) file_get_contents(resource_path('js/booking-public.js'));

    expect($js)->toContain('data-otp')->toContain('paste')->toContain('Backspace')->toContain('data-resend')->toContain('data-country')->toContain('data-copy');
});

// ─── Details, review, done ─────────────────────────────────────────────────

it('shows one name field with the child hint for a new patient', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $this->get("/book/{$slug}/details")->assertSee('Full name')->assertSee('Booking for a child? Enter the child&#039;s name.', false);
});

it('shows the review summary card with date, time, length, therapist, location and patient', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    redesignToReview($slug);

    $this->get("/book/{$slug}/review")
        ->assertSee('When')->assertSee('Wednesday 4 November 2026')->assertSee('10:00 AM')
        ->assertSee('Length')->assertSee('60 min')
        ->assertSee($therapist->fullName())->assertSee($location->name)->assertSee('Rami Khoury')
        ->assertSee('Get directions')
        ->assertSee('name="consent"', false)->assertSee('Send request');
});

it('ends with a large check, the summary card, the manage link to save, a copy button and Call and WhatsApp the clinic', function (): void {
    [, , $slug] = publicFlowSetUp();
    redesignToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])->assertRedirect();

    $this->get("/book/{$slug}/done")
        ->assertOk()
        ->assertSee('The clinic will contact you to confirm the time.')
        ->assertSee('size-12', false)
        ->assertSee('Wednesday 4 November 2026')
        ->assertSee('Manage your booking')
        ->assertSee('Save this link to check or cancel your booking.')
        ->assertSee('data-copy="'.url('/booking/'), false)
        ->assertSee('WhatsApp the clinic')
        ->assertSee('https://wa.me/', false)
        ->assertDontSee('Details come on WhatsApp.');
});

// ─── Arabic ────────────────────────────────────────────────────────────────

it('renders the redesigned pages right to left in Arabic with short Arabic copy and logical layout classes', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $html = $this->get("/book/{$slug}?lang=ar")->assertOk()->getContent();

    expect($html)->toContain('dir="rtl"')->toContain('lang="ar"')
        ->and($html)->toContain('الحجز عبر الإنترنت')->toContain('هل أنت مريض جديد أم سابق؟')->toContain('مدعوم من')
        ->and($html)->not->toMatch('/\b(ml|mr|pl|pr|left|right)-\d/');

    publicFlowPickSlot($slug);
    $this->get("/book/{$slug}/time?lang=ar")->assertSee('الخطوة 1 من 3')->assertSee('رجوع');
});

it('uses logical utilities only in the booking views', function (): void {
    foreach (glob(resource_path('views/booking/{,partials/}*.blade.php'), GLOB_BRACE) as $file) {
        $source = (string) file_get_contents($file);

        expect([basename($file) => preg_match('/class="[^"]*(?<![-:\w])(ml|mr|pl|pr|text-left|text-right|left|right)-[\w\[]/', $source) === 1])->toBe([basename($file) => false]);
    }
});
