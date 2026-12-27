<?php

declare(strict_types=1);

use App\Domains\Booking\Actions\AcceptBookingRequestAction;
use App\Domains\Booking\DTO\AcceptBookingRequestData;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Support\BookingFlowState;
use App\Domains\Booking\Support\BookingNextAvailable;
use App\Domains\Booking\Support\BookingZoneLabel;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';

// Now is Mon 2 Nov 2026 10:00 Beirut, open every day 08:00 to 20:00 (publicFlowSetUp).

function uxToReview(string $slug): string
{
    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    return (string) bookingProps(test()->get("/book/{$slug}/review"))['idempotencyKey'];
}

// ─── Landing ───────────────────────────────────────────────────────────────

it('says today rather than the date when the next free time is today', function (): void {
    [, , $slug] = publicFlowSetUp();

    $landing = $this->get("/book/{$slug}")->assertOk();

    expect(bookingScreen($landing)['screen'])->toBe('landing')
        ->and(bookingProps($landing)['nextAvailable'])->toStartWith('Next available: Today, ');
});

it('says tomorrow when nothing is left today', function (): void {
    [, [$location], $slug] = publicFlowSetUp();
    BookingWorkingHours::query()->where('therapist_location_id', $location->id)->where('weekday', 1)->delete();

    expect(bookingProps($this->get("/book/{$slug}"))['nextAvailable'])->toStartWith('Next available: Tomorrow, 8:00 AM');
});

it('names the location in the next available line and shows the count as plain text when there are several', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic']);
    $b->update(['name' => 'Jounieh Clinic']);
    BookingWorkingHours::query()->where('therapist_location_id', $a->id)->where('weekday', 1)->delete();

    $landing = $this->get("/book/{$slug}")->assertOk();

    expect(bookingProps($landing)['nextAvailable'])->toStartWith('Next available: Today, ')->toEndWith(', Jounieh Clinic')
        ->and(bookingProps($landing)['header'])->toMatchArray(['mode' => 'auto', 'location' => null, 'locationCount' => 2]);
});

// ─── Location ──────────────────────────────────────────────────────────────

it('marks the location with the soonest time, and none on a tie', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    expect(bookingProps($this->get("/book/{$slug}/location"))['soonestId'])->toBeNull();

    BookingWorkingHours::query()->where('therapist_location_id', $a->id)->whereIn('weekday', [1, 2])->delete();
    expect(bookingProps($this->get("/book/{$slug}/location"))['soonestId'])->toBe($b->id);
});

// ─── Date and time ─────────────────────────────────────────────────────────

it('keeps a status line outside the swapped times, and marks closed days for screen readers', function (): void {
    [, , $slug] = publicFlowSetUp();
    BookingWorkingHours::query()->where('weekday', 0)->delete();
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    // The status line, the swapped times and the screen reader words: resources/js/spa/lib/booking/time.test.ts.
    $days = collect(bookingProps($this->get("/book/{$slug}/time")->assertOk())['calendar']['weeks'])->flatten(1)->keyBy('date');

    expect($days['2026-11-08']['open'])->toBeFalse()->and($days['2026-11-08']['inMonth'])->toBeTrue()
        ->and($days['2026-11-02']['today'])->toBeTrue();

    assertBookingScreen($this->getJson("/book/{$slug}/times?date=2026-11-04")->assertOk(), 'times');
});

// ─── Details ───────────────────────────────────────────────────────────────

it('shows the error under the field, links to it from the top and marks the field invalid', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    publicFlowNewDetails($slug, 'Rami Khoury', '12')->assertRedirect(route('booking.public.details', ['slug' => $slug]));

    // Under the field, linked from the top, the field marked invalid: resources/js/spa/lib/booking/details.test.ts.
    $errors = bookingProps($this->get("/book/{$slug}/details"))['errors'];

    expect($errors)->toHaveKey('phone')->not->toHaveKey('full_name');
});

// ─── Code ──────────────────────────────────────────────────────────────────

it('says the code was sent once, and offers a new code as a link, not a second button', function (): void {
    [, , $slug] = publicFlowSetUp(otp: true);
    publicFlowPickSlot($slug);
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowNewDetails($slug);

    // The new code as a link (with its countdown): resources/js/spa/lib/booking/code.test.ts.
    $code = assertBookingScreen($this->get("/book/{$slug}/code")->assertOk(), 'code');

    expect(bookingProps($code)['cooldown'])->toBeGreaterThan(0);
});

// ─── Review ────────────────────────────────────────────────────────────────

it('has Change links on the review rows and leaves out the visit type row', function (): void {
    [, , $slug] = publicFlowSetUp();
    uxToReview($slug);

    $review = $this->get("/book/{$slug}/review")->assertOk();

    expect(bookingProps($review)['changeLinks'])->toBe([
        'when' => '/book/'.$slug.'/time?date=2026-11-04',
        // One location: nothing to change there.
        'where' => null,
        'patient' => '/book/'.$slug.'/details',
    ]);
});

it('comes back to review after a new time is picked from Change', function (): void {
    [, , $slug] = publicFlowSetUp();
    uxToReview($slug);

    $this->post("/book/{$slug}/time", ['date' => '2026-11-05', 'time' => '11:00'])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    expect(bookingProps($this->get("/book/{$slug}/review"))['summary']['date']['day_with_year'])->toBe('Thursday 5 November 2026');
});

it('shows the consent error under the box, from the booking strings', function (): void {
    [, , $slug] = publicFlowSetUp();
    $key = uxToReview($slug);

    $this->post("/book/{$slug}/review", ['cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    expect(bookingProps($this->get("/book/{$slug}/review"))['errors'])->toBe(['consent' => ['Please agree to the cancellation policy to continue.']]);
});

// ─── Done ──────────────────────────────────────────────────────────────────

it('shows a clock while the request waits and a tick once confirmed', function (): void {
    [, , $slug] = publicFlowSetUp();
    $key = uxToReview($slug);

    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key]);

    // The clock or the tick for each: resources/js/spa/lib/booking/done.test.ts.
    expect(bookingProps($this->get("/book/{$slug}/done")->assertOk())['result']['status'])->toBe('pending');
});

// ─── Shared ────────────────────────────────────────────────────────────────

// ─── Second round ──────────────────────────────────────────────────────────

it('takes a phone from any country by default, read with that country\'s own rules', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    publicFlowDetails($slug, ['country' => 'FR', 'phone' => '06 12 34 56 78', 'full_name' => 'Claire Martin'])
        ->assertRedirect(route('booking.public.review', ['slug' => $slug]));

    expect(BookingFlowState::for($therapist->id)->phone()?->e164)->toBe('+33612345678');
});

it('lists every country with its flag, Lebanon first', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    $countries = collect(bookingProps($this->get("/book/{$slug}/details"))['countries']);

    expect($countries->count())->toBeGreaterThan(200)
        ->and($countries->first()['code'])->toBe('LB')
        ->and($countries->firstWhere('code', 'FR'))->toMatchArray(['name' => 'France', 'dial' => '33', 'flag' => 'https://flagcdn.com/24x18/fr.png']);
});

it('tells a new patient at the pending limit right after the code, not after the review', function (): void {
    [, , $slug] = publicFlowSetUp(capacities: [3], otp: true);
    publicFlowPickSlot($slug);
    publicFlowVerify($slug);
    $key = (string) bookingProps($this->get("/book/{$slug}/review"))['idempotencyKey'];
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key])
        ->assertRedirect(route('booking.public.done', ['slug' => $slug]));

    // A new visit: the code is still asked for (it proves the number), then the limit is told at once.
    $this->flushSession();
    $this->travel(2)->minutes();
    publicFlowPickSlot($slug, date: '2026-11-05');
    Queue::fake([SendBookingOtpJob::class]);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.code', ['slug' => $slug]));
    $code = Queue::pushed(SendBookingOtpJob::class)->last()->code;

    assertBookingNotice($this->post("/book/{$slug}/code", ['code' => $code])->assertOk(), 'pending_limit');
});

it('says nothing about the upcoming limit on the details step, and gives the blocked number answer at submit', function (): void {
    require_once __DIR__.'/Support/AcceptTestHelpers.php';
    [$therapist, [$location], $slug] = publicFlowSetUp(['max_upcoming_per_phone' => 1], capacities: [3]);
    $request = acceptPending($therapist, $location, '71 123 456');
    $this->actingAs($therapist);
    app(AcceptBookingRequestAction::class)->execute(new AcceptBookingRequestData($request->id));
    auth()->logout();

    publicFlowPickSlot($slug, date: '2026-11-05');

    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $key = (string) bookingProps($this->get("/book/{$slug}/review"))['idempotencyKey'];

    // The neutral blocked answer, never the upcoming limit one.
    assertBookingNotice($this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key])
        ->assertOk(), 'blocked');
});

it('shows the picked location in the header after the location step, with Change on the time step only', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic']);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    $this->post("/book/{$slug}/location", ['location_id' => $a->id]);

    $time = bookingProps($this->get("/book/{$slug}/time"))['header'];
    expect($time['mode'])->toBe('chosen')
        ->and($time['location']['name'])->toBe('Hamra Clinic')
        ->and($time['changeUrl'])->toBe('/book/'.$slug.'/location');

    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    $details = bookingProps($this->get("/book/{$slug}/details"))['header'];
    expect($details['mode'])->toBe('chosen')->and($details['changeUrl'])->toBeNull();
});

it('keeps the header to the therapist on the done page, where the summary names the location', function (): void {
    [, , $slug] = publicFlowSetUp();
    $key = uxToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key]);

    $done = $this->get("/book/{$slug}/done");

    expect(bookingProps($done)['header']['mode'])->toBe('none')
        ->and(bookingProps($done)['summary']['directions'])->not->toBeEmpty()
        ->and(bookingProps($done)['clinicLinks']['call'])->toStartWith('tel:+');
});

it('shows the manage page status with an icon, contact before the link, and cancel last in red', function (): void {
    [, , $slug] = publicFlowSetUp();
    $key = uxToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key]);

    // The icon, the order and the red cancel: resources/js/spa/lib/booking/manage.test.ts.
    $manage = $this->get((string) bookingProps($this->get("/book/{$slug}/done"))['manageUrl'])->assertOk()->assertManageSee('Cancel request');

    expect(bookingProps($manage)['screen']['tone'])->toBe('wait')
        ->and(bookingProps($manage)['header']['mode'])->not->toBe('auto')
        ->and(bookingManageActions($manage))->toBe(['cancel-request', 'contact', 'keep-link']);
});

it('fades the days before today and leaves out weeks that are all behind it', function (): void {
    [, , $slug] = publicFlowSetUp();
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(10, 0));
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    $days = collect(bookingProps($this->get("/book/{$slug}/time"))['calendar']['weeks'])->flatten(1)->keyBy('date');

    expect($days['2026-11-02']['past'])->toBeTrue()->and($days['2026-11-02']['open'])->toBeFalse()
        ->and($days['2026-11-03']['past'])->toBeTrue()
        ->and($days->has('2026-11-01'))->toBeFalse();
});

it('always shows the zone label, with no hook for a script to hide it (spec 6.3 item 2)', function (): void {
    [, , $slug] = publicFlowSetUp();
    uxToReview($slug);

    expect(bookingProps($this->get("/book/{$slug}/review"))['summary']['zone'])->toBe('Beirut time');

    $this->post("/book/{$slug}/time", ['date' => '2026-11-04', 'time' => '10:00']);
    expect(bookingProps($this->getJson("/book/{$slug}/times?date=2026-11-04"))['zoneLabel'])->toBe('Beirut time');
});

it('names the zone in Arabic on the Arabic page, and falls back to the ICU name for a zone with no line', function (): void {
    [, , $slug] = publicFlowSetUp();
    uxToReview($slug);

    $arabic = $this->withCookie('tl_locale', 'ar')->get("/book/{$slug}/time?date=2026-11-04");
    assertBookingScreenLacks($arabic, 'Beirut time');

    expect(bookingProps($arabic)['zoneLabel'])->toBe('توقيت بيروت')
        ->and(BookingZoneLabel::for('Asia/Beirut', 'ar'))->toBe('توقيت بيروت')
        ->and(BookingZoneLabel::for('Europe/Paris', 'en'))->toBe('France Time')
        ->and(BookingZoneLabel::for('Europe/Paris', 'ar'))->toBe('توقيت فرنسا');
});

it('keeps the bot check invisible unless Cloudflare needs a click', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    // Both booking forms render it interaction-only (compact under 360px): resources/js/spa/lib/booking/turnstile.test.ts.
    expect(bookingScreen($this->get("/book/{$slug}/details"))['turnstile_enabled'])->toBeTrue();
});

it('shows the picked time as checked when the patient comes Back from details, on that day only (spec 7.2)', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug, date: '2026-11-04', time: '10:00');

    expect(bookingProps($this->get("/book/{$slug}/time?date=2026-11-04"))['selectedTime'])->toBe('10:00')
        ->and(bookingProps($this->getJson("/book/{$slug}/times?date=2026-11-04"))['selectedTime'])->toBe('10:00')
        ->and(bookingProps($this->getJson("/book/{$slug}/times?date=2026-11-05"))['selectedTime'])->toBeNull();
});

it('marks the days past the horizon as not open yet, apart from closed days, with their own legend entry', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);

    // Today is 2 Nov and the horizon is 30 days, so 2 Dec is the last open day (today is day 0).
    $december = bookingProps($this->get("/book/{$slug}/time?month=2026-12"))['calendar'];
    $november = bookingProps($this->get("/book/{$slug}/time?month=2026-11"))['calendar'];
    $decemberDays = collect($december['weeks'])->flatten(1)->keyBy('date');

    expect($decemberDays['2026-12-03']['beyond'])->toBeTrue()
        ->and($decemberDays['2026-12-02']['beyond'])->toBeFalse()
        ->and($december['hasBeyond'])->toBeTrue()
        ->and($november['hasBeyond'])->toBeFalse()
        ->and(collect($november['weeks'])->flatten(1)->where('inMonth', true)->where('beyond', true))->toBeEmpty();
});

it('uses one next available format on the landing page and the cards, with the time for the chosen type', function (): void {
    // New 120 min, returning 30 min. Open 08:00 to 20:00, now Mon 2 Nov 10:00 with no notice: a block
    // from 10:00 to 18:30 leaves 18:30 for a returning patient only, so a new patient's first time is tomorrow.
    [$therapist, , $slug] = publicFlowSetUp(['new_duration_min' => 120, 'returning_duration_min' => 30, 'min_notice_hours' => 0], capacities: [1, 1]);
    BookingBlock::query()->create([
        'therapist_id' => $therapist->id, 'therapist_location_id' => null,
        'start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'start_time' => '00:00', 'end_time' => '18:30',
    ]);

    // Landing: the type is not known, so the line above the choices shows the earliest of the two, and
    // each choice its own (BookingTakenAndNextAvailableTest).
    expect(bookingProps($this->get("/book/{$slug}"))['nextAvailable'])->toStartWith('Next available: Today, 6:30 PM');

    $nextTexts = fn (): array => collect(bookingProps($this->get("/book/{$slug}/location"))['rows'])->pluck('nextText')->all();
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);
    expect($nextTexts())->toContain('Tomorrow, 8:00 AM')->not->toContain('Today, 6:30 PM');

    $this->post("/book/{$slug}/type", ['patient_type' => 'returning']);
    expect($nextTexts())->toContain('Today, 6:30 PM');

    expect(BookingNextAvailable::when('2026-11-04', '10:30', '2026-11-02'))->toBe('Wed 4 Nov, 10:30 AM');
});

it('describes each location button with its address and next time, and names each directions link', function (): void {
    [, [$a, $b], $slug] = publicFlowSetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5']);
    $b->update(['name' => 'Jounieh Clinic', 'address' => '']);
    $this->get("/book/{$slug}");
    $this->post("/book/{$slug}/type", ['patient_type' => 'new']);

    // How each button names its address and next time: resources/js/spa/lib/booking/location.test.ts.
    $location = $this->get("/book/{$slug}/location");
    $rows = collect(bookingProps($location)['rows'])->keyBy('location.id');

    expect(bookingProps($location)['directions'][$a->id])->not->toBeNull()
        ->and($rows[$a->id]['location']['address'])->toBe('Hamra Street 5')->and($rows[$a->id]['nextText'])->not->toBeNull()
        ->and($rows[$b->id]['location']['address'])->toBe('');
});

it('offers Try again next to Continue as a new patient after a miss', function (): void {
    [, , $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug, 'returning');
    publicFlowReturningDetails($slug, 'P-0001', '71 555 000');

    // The miss with Try again and Continue as a new patient: resources/js/spa/lib/booking/details.test.ts.
    expect(bookingProps($this->get("/book/{$slug}/details")))->toMatchArray(['returning' => true, 'noMatch' => true, 'locked' => false]);
});

it('holds a too early submit on the booking pages instead of disabling the button', function (): void {
    [, , $slug] = publicFlowSetUp();
    uxToReview($slug);

    // Checking… until the token, and the unticked consent box held: resources/js/spa/lib/booking/review.test.ts.
    expect(bookingScreen($this->get("/book/{$slug}/review"))['turnstile_enabled'])->toBeTrue();

    // The sign in page is the React auth host (Turnstile gate lives in the SPA).
    expect($this->get('/login')->getContent())->toContain('data-portal="auth"');
});

it('names the zone on the done page in the language the page is shown in, not the one used to submit', function (): void {
    [, , $slug] = publicFlowSetUp();
    $key = uxToReview($slug);
    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => '', 'idempotency_key' => $key]);

    $done = $this->withCookie('tl_locale', 'ar')->get("/book/{$slug}/done");
    assertBookingScreenLacks($done, 'Beirut time');
    expect(bookingProps($done)['summary']['zone'])->toBe('توقيت بيروت');
});
