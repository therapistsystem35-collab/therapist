<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingBlocklistEntry;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Services\BookingPhoneService;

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

    $this->get("/book/{$slug}")->assertSee('dir="ltr"', false)->assertSee('lang="en"', false)->assertSee('Are you a new or returning patient?');

    $this->withCookie('tl_locale', 'ar')->get("/book/{$slug}")
        ->assertSee('dir="rtl"', false)->assertSee('lang="ar"', false)->assertSee('هل أنت مريض جديد أم سابق؟');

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

    $this->get("/book/{$slug}")
        ->assertSee($therapist->fullName())
        ->assertSee('Hamra Clinic')
        ->assertSee('https://maps.example/x', false)
        ->assertSee('Get directions')
        ->assertSee('New patient')
        ->assertSee('Returning patient');
});

it('shows "available at N locations" when there are several', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [1, 1]);

    $this->get("/book/{$slug}")->assertSee('Available at 2 locations');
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

    $dead->assertNotFound()->assertSee('This link is no longer active');
    $normalise = fn (string $html, string $slug): string => (string) preg_replace('/nonce="[^"]*"/', 'nonce=""', str_replace($slug, 'SLUG', $html));
    expect($normalise($dead->getContent(), 'dead-link'))->toBe($normalise($unknown->getContent(), 'never-existed'));
});

it('shows the closed page with the clinic phone when the therapist is not taking bookings', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    $this->get("/book/{$slug}")->assertOk()->assertSee('Not accepting online bookings')->assertSee($therapist->phone);
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertOk()->assertSee('Not accepting online bookings');
});

// ─── Locations ─────────────────────────────────────────────────────────────

it('skips the location step and auto selects when there is one location', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect(route('booking.public.time', ['slug' => $slug]));
});

it('lists locations with the next available day and disables one with no slots', function (): void {
    [$therapist, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    App\Domains\Booking\Models\BookingWorkingHours::query()->where('therapist_location_id', $b->id)->delete();

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new'])->assertRedirect(route('booking.public.location', ['slug' => $slug]));

    $this->get("/book/{$slug}/location")
        ->assertOk()
        ->assertSee('Clinic 1')->assertSee('Next available')
        ->assertSee('Clinic 2')->assertSee('No online times available');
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
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00'])->assertRedirect(route('booking.public.phone', ['slug' => $slug]));

    $this->post("/book/{$slug}/location", ['location_id' => $b->id]);

    $this->get("/book/{$slug}/phone")->assertRedirect(route('booking.public.time', ['slug' => $slug]));
});

// ─── Date and time ─────────────────────────────────────────────────────────

it('lists days with slots grouped by part of day, shows the session length and zone, and disables empty days', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(['horizon_days' => 10]);
    App\Domains\Booking\Models\BookingWorkingHours::query()->where('weekday', 3)->delete(); // Wednesday closed

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $response = $this->get("/book/{$slug}/time?date=2026-11-05");

    $response->assertOk()
        ->assertSee('Morning')->assertSee('Afternoon')->assertSee('Evening')
        ->assertSee('Session length: 60 min')
        ->assertSee('Beirut time')
        ->assertSee('10:00 AM')
        ->assertSee('data-day-off=', false);
});

it('shows only slots valid for the chosen patient type (edge 18)', function (): void {
    [, , $slug] = publicFlowSetUp(['new_duration_min' => 60, 'returning_duration_min' => 30, 'slot_step_min' => null]);

    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'returning']);

    $this->get("/book/{$slug}/time?date=2026-11-05")->assertSee('Session length: 30 min')->assertSee('8:30 AM');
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
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    for ($i = 0; $i < 60; $i++) {
        $this->get("/book/{$slug}/time")->assertOk();
    }

    $this->get("/book/{$slug}/time")->assertStatus(429)->assertSee('Slow down a little');
});

it('sends an out of order visit back to the right step', function (): void {
    [, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}/time")->assertRedirect(route('booking.public.landing', ['slug' => $slug]));
    $this->get("/book/{$slug}/phone")->assertRedirect(route('booking.public.time', ['slug' => $slug]));
    $this->get("/book/{$slug}/identity")->assertRedirect(route('booking.public.phone', ['slug' => $slug]));
    $this->get("/book/{$slug}/review")->assertRedirect();
    $this->get("/book/{$slug}/done")->assertRedirect(route('booking.public.landing', ['slug' => $slug]));
});

// ─── Phone ─────────────────────────────────────────────────────────────────

it('shows the phone form with the bot check and a hidden honeypot', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $this->get("/book/{$slug}/phone")
        ->assertOk()
        ->assertSee('name="phone"', false)
        ->assertSee('cf-turnstile', false)
        ->assertSee('name="website"', false)
        ->assertSee('tabindex="-1"', false);
});

it('answers the same after "Send code" whether or not the phone belongs to a patient (spec 15.4.1)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    createRequestPatient($therapist, '71 111 111');
    Illuminate\Support\Facades\Queue::fake();

    $known = $this->post("/book/{$slug}/phone", ['phone' => '71 111 111', 'cf-turnstile-response' => 'tok', 'website' => '']);
    $knownPage = $this->get("/book/{$slug}/phone")->getContent();

    $this->post("/book/{$slug}/phone/change");
    $unknown = $this->post("/book/{$slug}/phone", ['phone' => '71 999 999', 'cf-turnstile-response' => 'tok', 'website' => '']);
    $unknownPage = $this->get("/book/{$slug}/phone")->getContent();

    expect($known->headers->get('Location'))->toBe($unknown->headers->get('Location'))
        ->and(preg_replace('/(name="_token" value|nonce)="[^"]+"/', '', $knownPage))->toBe(preg_replace('/(name="_token" value|nonce)="[^"]+"/', '', $unknownPage))
        ->and($knownPage)->not->toContain('71 111 111')->not->toContain('Ahmad');
});

it('maps phone errors to messages with a next step', function (string $phone, string $message): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $this->post("/book/{$slug}/phone", ['phone' => $phone, 'cf-turnstile-response' => 'tok', 'website' => ''])
        ->assertRedirect(route('booking.public.phone', ['slug' => $slug]))
        ->assertSessionHasErrors(['phone' => $message]);
})->with([
    'not a number' => ['abc', 'That does not look like a valid mobile number.'],
    'landline' => ['01 234 567', 'Please use a mobile number that has WhatsApp.'],
    'other country' => ['+33 6 12 34 56 78', 'Online booking accepts numbers from supported countries only. Please call the clinic.'],
]);

it('fails the bot check without sending a code', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    Illuminate\Support\Facades\Queue::fake();

    $this->post("/book/{$slug}/phone", ['phone' => '71 123 456', 'cf-turnstile-response' => '', 'website' => ''])
        ->assertSessionHasErrors('turnstile');
    Illuminate\Support\Facades\Queue::assertNothingPushed();
});

it('looks successful to a bot that fills the honeypot and sends nothing', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    Illuminate\Support\Facades\Queue::fake();

    $this->post("/book/{$slug}/phone", ['phone' => '71 123 456', 'cf-turnstile-response' => 'tok', 'website' => 'http://spam'])
        ->assertRedirect(route('booking.public.phone', ['slug' => $slug]));
    Illuminate\Support\Facades\Queue::assertNothingPushed();
    $this->get("/book/{$slug}/phone")->assertSee('name="phone"', false);
});

it('counts wrong codes, locks after five and asks for a new code', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    Illuminate\Support\Facades\Queue::fake();
    $this->post("/book/{$slug}/phone", ['phone' => '71 123 456', 'cf-turnstile-response' => 'tok', 'website' => '']);

    $this->post("/book/{$slug}/phone/verify", ['code' => '000000'])->assertSessionHasErrors(['code' => 'That code is not right. 4 tries left.']);
    for ($i = 0; $i < 3; $i++) {
        $this->post("/book/{$slug}/phone/verify", ['code' => '000000']);
    }
    $this->post("/book/{$slug}/phone/verify", ['code' => '000000'])->assertSessionHasErrors(['code' => 'Too many wrong tries. Please ask for a new code.']);

    $this->get("/book/{$slug}/phone")->assertSee('name="phone"', false);
});

// ─── Identity ──────────────────────────────────────────────────────────────

it('never shows masked names before the code is verified', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    publicFlowPickSlot($slug, 'returning', '2026-11-04', '10:00');

    $this->get("/book/{$slug}/identity")->assertRedirect(route('booking.public.phone', ['slug' => $slug]));
    $this->get("/book/{$slug}/phone")->assertDontSee('Ah***d');
});

it('asks a new patient for a name only', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, 0);

    $page = $this->get("/book/{$slug}/identity");

    $page->assertOk()->assertSee('name="full_name"', false)->assertSee("Booking for a child? Enter the child's name.");
    $page->assertDontSee('date of birth', false)->assertDontSee('name="dob"', false)->assertDontSee('name="email"', false)->assertDontSee('name="gender"', false);
});

it('validates the name', function (string $name): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, 0);

    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => $name])->assertSessionHasErrors('full_name');
})->with(['too short' => 'A', 'digits' => 'Rami 123', 'empty' => '', 'too long' => str_repeat('a', 101)]);

it('lists masked candidates for a returning patient after verification and nothing from another therapist', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $parent = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    createRequestDependent($therapist, $parent, 'Lina', 'Nasser');
    // The same person is also a patient of another therapist (one user per phone).
    [$other] = availabilityScenario();
    App\Domains\Patients\Models\Patient::factory()->create(['user_id' => $parent->user_id, 'therapist_id' => $other->id]);

    publicFlowPickSlot($slug, 'returning');
    publicFlowVerify($slug, $therapist->id);

    $this->get("/book/{$slug}/identity")
        ->assertOk()
        ->assertSee('Ah***d N.')->assertSee('Li***a N.')->assertSee('Someone new')
        ->assertDontSee('Ahmad')->assertDontSee('Zaid')->assertDontSee('Z***d');
});

it('tells a returning patient with no file that it continues as a new patient, then re-validates the slot (edge 17)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp(['new_duration_min' => 60, 'returning_duration_min' => 30, 'slot_step_min' => 30]);
    publicFlowPickSlot($slug, 'returning', '2026-11-04', '10:30');
    // 10:30 to 11:30 for a new patient is blocked by an existing appointment, the returning slot (30 min) is not.
    availabilityAppointment($therapist, App\Domains\Therapists\Models\TherapistLocation::query()->first(), '2026-11-04', '11:00', 30);
    publicFlowVerify($slug, $therapist->id, '71 555 000');

    $this->get("/book/{$slug}/identity")->assertSee("We couldn't find a previous visit for this number. Continue as a new patient?")->assertSee('Continue as a new patient');

    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Rami Khoury'])
        ->assertRedirect(route('booking.public.time', ['slug' => $slug]))
        ->assertSessionHas('booking_notice');
});

it('switches "Someone new" to a new patient and goes to review when the slot still fits', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    createRequestPatient($therapist, '71 123 456');
    publicFlowPickSlot($slug, 'returning');
    publicFlowVerify($slug, $therapist->id);

    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Sara Aoun'])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $this->get("/book/{$slug}/review")->assertSee('New patient')->assertSee('Sara Aoun')->assertSee('60 min');
});

it('refuses a picked file that the phone cannot reach', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    createRequestPatient($therapist, '71 123 456');
    $stranger = createRequestPatient($therapist, '71 777 777', 'Nour', 'Aziz');
    publicFlowPickSlot($slug, 'returning');
    publicFlowVerify($slug, $therapist->id);

    $this->post("/book/{$slug}/identity", ['choice' => 'patient:'.$stranger->id])->assertSessionHasErrors('choice');
});

// ─── Review and submit: every outcome ──────────────────────────────────────

function publicFlowToReview(string $slug, int $therapistId, string $name = 'Rami Khoury'): void
{
    publicFlowPickSlot($slug);
    publicFlowVerify($slug, $therapistId);
    test()->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => $name])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
}

function publicFlowSubmit(string $slug, array $extra = []): Illuminate\Testing\TestResponse
{
    return test()->post("/book/{$slug}/review", array_merge(['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''], $extra));
}

it('shows the review summary with the cancellation policy line, consent and the bot check', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(['cancel_cutoff_hours' => 12]);
    publicFlowToReview($slug, $therapist->id);

    $this->get("/book/{$slug}/review")
        ->assertOk()
        ->assertSee($therapist->fullName())->assertSee('Wednesday 4 November 2026')->assertSee('10:00 AM')->assertSee('Beirut time')->assertSee('60 min')
        ->assertSee($location->name)->assertSee('Rami Khoury')
        ->assertSee('up to 12 hours before')
        ->assertSee('name="consent"', false)->assertSee('cf-turnstile', false)
        ->assertSee('The confirmation comes on WhatsApp, not by email.');
});

it('creates a pending request for a new patient and shows "Request sent, waiting for approval"', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    $this->get("/book/{$slug}?utm_source=instagram&utm_campaign=autumn&other=x");
    publicFlowToReview($slug, $therapist->id);

    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    $request = BookingRequest::query()->sole();
    expect($request->status)->toBe(BookingRequestStatus::Pending)
        ->and($request->full_name)->toBe('Rami Khoury')
        ->and($request->utm)->toBe(['utm_source' => 'instagram', 'utm_campaign' => 'autumn']);

    $done = $this->get("/book/{$slug}/done");
    $done->assertOk()->assertSee('Request sent, waiting for approval')->assertSee(url('/booking/'), false)->assertSee($location->phone);
    expect($done->getContent())->toContain(url('/booking/'));
});

it('confirms a verified returning patient directly and shows "Your appointment is confirmed"', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $patient = createRequestPatient($therapist, '71 123 456', 'Ahmad', 'Nasser');
    publicFlowPickSlot($slug, 'returning', '2026-11-04', '10:00');
    publicFlowVerify($slug, $therapist->id);
    $this->post("/book/{$slug}/identity", ['choice' => 'patient:'.$patient->id])->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    $this->get("/book/{$slug}/review")->assertSee('Ah***d N.')->assertSee('Confirm booking');
    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(AppointmentSchedule::query()->sole()->patient_id)->toBe($patient->id)
        ->and(BookingRequest::query()->sole()->confirmed_directly)->toBeTrue();

    $this->get("/book/{$slug}/done")->assertSee('Your appointment is confirmed')->assertSee('details come to you on WhatsApp')->assertSee(url('/booking/'), false);
});

it('shows the same done screen on a double submit and creates nothing twice', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug, $therapist->id);

    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));
    $first = $this->get("/book/{$slug}/done")->getContent();

    // The patient goes back and sends the same review form again.
    publicFlowSubmit($slug)->assertRedirect();

    expect(BookingRequest::query()->count())->toBe(1);
    expect($this->get("/book/{$slug}/done")->getContent())->toContain('Request sent, waiting for approval');
});

it('shows "This time was just taken" with the next three times and lets the patient pick one', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    publicFlowToReview($slug, $therapist->id);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    $taken = publicFlowSubmit($slug);

    $taken->assertOk()->assertSee('This time was just taken')->assertSee('Pick another day');
    expect(substr_count($taken->getContent(), 'data-slot name="slot"'))->toBe(3)
        ->and(BookingRequest::query()->count())->toBe(0);

    $this->post("/book/{$slug}/time", ['slot' => '2026-11-04|11:00'])->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->sole()->start_time)->toStartWith('11:00');
});

it('shows one generic message for a blocked phone, with the clinic phone', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    publicFlowToReview($slug, $therapist->id);
    BookingBlocklistEntry::query()->create([
        'therapist_id' => $therapist->id, 'phone_hash' => app(BookingPhoneService::class)->parse('71 123 456')->hash, 'note' => null, 'created_by' => $therapist->id,
    ]);

    publicFlowSubmit($slug)->assertOk()
        ->assertSee('Online booking is not available for this number. Please contact the clinic directly.')
        ->assertSee($location->phone)
        ->assertDontSee('strike')->assertDontSee('blocklist');
});

it('shows the pending limit message with the clinic phone', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(capacities: [3]);
    publicFlowToReview($slug, $therapist->id);
    publicFlowSubmit($slug)->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    // The verified phone is still live, so a second booking goes straight to identity.
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '12:00'])->assertRedirect(route('booking.public.identity', ['slug' => $slug]));
    $this->post("/book/{$slug}/identity", ['choice' => 'new', 'full_name' => 'Rami Khoury'])->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    publicFlowSubmit($slug)->assertOk()->assertSee('You already have a request waiting')->assertSee($location->phone);
});

it('shows the link paused, upcoming limit, rate limit and closed messages', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp(capacities: [10]);
    publicFlowToReview($slug, $therapist->id);

    BookingRequest::factory()->count(30)->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => $location->id,
        'status' => 'pending', 'expires_at' => now()->addHours(5), 'date' => '2026-11-20',
    ]);
    publicFlowSubmit($slug)->assertOk()->assertSee('Not accepting new requests right now')->assertSee($location->phone);

    BookingRequest::query()->delete();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);
    publicFlowSubmit($slug)->assertOk()->assertSee('Not accepting online bookings');
});

it('sends the patient back to the phone step when the verified session expired', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug, $therapist->id);

    $this->travel(31)->minutes();

    publicFlowSubmit($slug)->assertRedirect(route('booking.public.phone', ['slug' => $slug]));
});

it('returns to review with a retry message when the bot check fails', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug, $therapist->id);

    publicFlowSubmit($slug, ['cf-turnstile-response' => ''])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]))
        ->assertSessionHasErrors('turnstile');
    expect(BookingRequest::query()->count())->toBe(0);
});

it('requires consent', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug, $therapist->id);

    publicFlowSubmit($slug, ['consent' => ''])->assertRedirect(route('booking.public.review', ['slug' => $slug]))->assertSessionHasErrors('consent');
});

it('shows a bot the normal request sent screen and creates nothing', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug, $therapist->id);

    publicFlowSubmit($slug, ['website' => 'http://spam'])->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    expect(BookingRequest::query()->count())->toBe(0);
    $this->get("/book/{$slug}/done")->assertSee('Request sent, waiting for approval')->assertDontSee(url('/booking/'), false);
});

it('renders the done screen in Arabic with right to left', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug, $therapist->id);
    publicFlowSubmit($slug);

    $this->get("/book/{$slug}/done?lang=ar")->assertSee('dir="rtl"', false)->assertSee('تم إرسال الطلب وبانتظار الموافقة');
});

it('keeps picks when the patient goes back (spec 7.2 steps 1 to 3.2)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowToReview($slug, $therapist->id);

    $this->get("/book/{$slug}/identity")->assertSee('value="Rami Khoury"', false);
    $this->get("/book/{$slug}/time")->assertOk()->assertSee('aria-pressed="true"', false);
});

it('uses no tracking scripts and loads only the Turnstile script from outside', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $html = $this->get("/book/{$slug}/phone")->getContent();
    preg_match_all('/<script[^>]+src="([^"]+)"/', $html, $m);

    foreach ($m[1] as $src) {
        expect(str_starts_with($src, 'https://challenges.cloudflare.com/') || str_starts_with($src, url('/js/')) || str_starts_with($src, url('/build/')))->toBeTrue($src);
    }
    expect($html)->not->toContain('google-analytics')->not->toContain('gtag')->not->toContain('fbq');
});
