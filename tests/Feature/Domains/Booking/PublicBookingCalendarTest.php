<?php

declare(strict_types=1);

use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Therapists\Support\TherapistTitledName;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';

/** Landing and patient type, so the date and time step can open. Now is Mon 2 Nov 2026 10:00 Beirut. */
function calendarToTime(string $slug, string $type = 'new'): void
{
    test()->get("/book/{$slug}");
    test()->post("/book/{$slug}/type", ['patient_type' => $type]);
}

// ─── Calendar ──────────────────────────────────────────────────────────────

it('shows a Monday first month calendar with the first day with times picked and no day strip', function (): void {
    [, , $slug] = publicFlowSetUp();
    calendarToTime($slug);

    $time = $this->get("/book/{$slug}/time")->assertOk();
    $calendar = bookingProps($time)['calendar'];
    expect($calendar['label'])->toBe('November 2026')
        ->and(bookingProps($time)['dateCarbon']['day'])->toBe('Monday 2 November');
    $days = collect($calendar['weeks'])->flatten(1)->keyBy('date');

    expect($calendar['month'])->toBe('2026-11')
        ->and(array_slice($calendar['weekdays'], 0, 2))->toBe(['Mo', 'Tu'])
        ->and(bookingProps($time)['date'])->toBe('2026-11-02')
        ->and($days['2026-11-02']['today'])->toBeTrue();
});

it('greys out days with no times and never makes them a link', function (): void {
    [, , $slug] = publicFlowSetUp();
    BookingWorkingHours::query()->where('weekday', 0)->delete();
    calendarToTime($slug);

    $days = collect(bookingProps($this->get("/book/{$slug}/time"))['calendar']['weeks'])->flatten(1)->keyBy('date');

    expect($days['2026-11-08']['open'])->toBeFalse()
        // The week of 26 Oct to 1 Nov is all behind today (Mon 2 Nov): it is not shown at all.
        ->and($days->has('2026-11-01'))->toBeFalse();
});

it('disables the previous arrow on the current month and the next arrow past the booking horizon', function (): void {
    [, , $slug] = publicFlowSetUp(['horizon_days' => 30]);
    calendarToTime($slug);

    $november = bookingProps($this->get("/book/{$slug}/time"))['calendar'];
    expect($november['prev'])->toBeNull()->and($november['next'])->toBe('2026-12');

    // The horizon ends on 2 December: December is the last month, January is never offered.
    $december = bookingProps($this->get("/book/{$slug}/time?month=2026-12"))['calendar'];
    $days = collect($december['weeks'])->flatten(1)->keyBy('date');
    expect($december['label'])->toBe('December 2026')
        ->and($december['next'])->toBeNull()
        ->and($days['2026-12-02']['open'])->toBeTrue()
        ->and($days['2026-12-03']['open'])->toBeFalse();

    expect(bookingProps($this->get("/book/{$slug}/time?month=2027-05"))['calendar']['month'])->toBe('2026-12')
        ->and(bookingProps($this->get("/book/{$slug}/time?month=2020-01"))['calendar']['month'])->toBe('2026-11');
});

it('keeps the next arrow off when the horizon ends inside the current month', function (): void {
    [, , $slug] = publicFlowSetUp(['horizon_days' => 7]);
    calendarToTime($slug);

    expect(bookingProps($this->get("/book/{$slug}/time"))['calendar']['next'])->toBeNull();
});

it('picks the first day with times when another month is opened', function (): void {
    [, , $slug] = publicFlowSetUp(['horizon_days' => 60]);
    calendarToTime($slug);

    expect(bookingProps($this->get("/book/{$slug}/time?month=2026-12"))['dateCarbon']['day'])->toBe('Tuesday 1 December');
});

// ─── Times without a reload ────────────────────────────────────────────────

it('returns the times of the picked day as a fragment for the calendar', function (): void {
    [, , $slug] = publicFlowSetUp();
    calendarToTime($slug);

    $today = $this->getJson("/book/{$slug}/times?date=2026-11-02")->assertOk();
    $later = assertBookingScreen($this->getJson("/book/{$slug}/times?date=2026-11-04")->assertOk(), 'times');
    expect(bookingProps($later)['dateCarbon']['day'])->toBe('Wednesday 4 November')
        ->and(bookingProps($later)['grouped']['morning'])->not->toBeEmpty();
    $starts = static fn ($response) => collect(bookingProps($response)['grouped'])->flatten(1)->pluck('start_time')->all();

    expect(bookingProps($later)['date'])->toBe('2026-11-04')
        ->and($starts($later))->toContain('08:00')
        // Today has the 3 hour minimum notice: nothing before 13:00.
        ->and($starts($today))->not->toContain('08:00')->not->toContain('12:45')
        ->and($starts($today))->toContain('13:00');
});

it('refuses times for a day without times, a past day or a day past the horizon', function (string $date): void {
    [, , $slug] = publicFlowSetUp(['horizon_days' => 30]);
    BookingWorkingHours::query()->where('weekday', 0)->delete();
    calendarToTime($slug);

    $this->get("/book/{$slug}/times?date={$date}")->assertStatus(422);
})->with(['sunday off' => '2026-11-08', 'yesterday' => '2026-11-01', 'past horizon' => '2026-12-20', 'garbage' => 'nope']);

it('does not accept a disabled day when the time is posted', function (): void {
    [, , $slug] = publicFlowSetUp();
    BookingWorkingHours::query()->where('weekday', 0)->delete();
    calendarToTime($slug);

    $this->post("/book/{$slug}/time", ['date' => '2026-11-08', 'time' => '10:00'])
        ->assertRedirect(route('booking.public.time', ['slug' => $slug, 'date' => '2026-11-08']));
    $time = assertBookingScreen($this->get("/book/{$slug}/time?date=2026-11-08"), 'time', 'That time is no longer available. Please pick another.');
    expect(bookingProps($time)['dateCarbon']['date'] ?? null)->not->toBe('2026-11-08');
});

// ─── Start times every 30 minutes ──────────────────────────────────────────

it('offers start times every 30 minutes by default, and every 15 for sessions under 30', function (): void {
    [$therapist, [$location]] = publicFlowSetUp(['slot_step_min' => null, 'returning_duration_min' => 45, 'new_duration_min' => 25]);
    $availability = app(IAvailabilityService::class);

    $returning = array_map(fn ($s) => $s->startTime, $availability->slotsForDate(new SlotQueryData($therapist->id, $location->id, '2026-11-04', BookingPatientType::Returning)));
    $new = array_map(fn ($s) => $s->startTime, $availability->slotsForDate(new SlotQueryData($therapist->id, $location->id, '2026-11-04', BookingPatientType::New)));

    expect(array_slice($returning, 0, 4))->toBe(['08:00', '08:30', '09:00', '09:30'])
        ->and($returning)->not->toContain('08:45')
        ->and(array_slice($new, 0, 4))->toBe(['08:00', '08:15', '08:30', '08:45']);
});

// ─── Header, footer and language ───────────────────────────────────────────

it('puts the same footer with the year, Terms, Privacy and the logo on every booking page', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    createRequestPhone($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);
    $paths = ["/book/{$slug}", "/book/{$slug}/time", "/book/{$slug}/details", '/book/ZZZZ-9999', '/booking/'.$created->plainToken, '/booking/'.str_repeat('z', 48)];

    // Every booking page is one screen in the booking shell, which draws the header and the footer
    // (resources/js/spa/lib/booking/foundation.test.ts, copy.test.ts).
    foreach ($paths as $path) {
        $page = $this->get($path);

        expect($page->getContent())->toContain('data-portal="booking"')
            ->and(bookingScreen($page)['screen'])->toBeString();
    }

    BookingSettings::query()->update(['enabled' => false]);
    $closed = $this->get("/book/{$slug}");
    expect($closed->getContent())->toContain('data-portal="booking"')
        ->and(bookingScreen($closed)['screen'])->toBe('closed');
});

it('switches language and keeps the patient on the same step and day', function (): void {
    [, , $slug] = publicFlowSetUp();
    calendarToTime($slug);

    // The language links are the same URL with ?lang= (the booking shell builds them from the address).
    $arabic = $this->get("/book/{$slug}/time?date=2026-11-04&lang=ar")
        ->assertOk()
        ->assertCookie('tl_locale', 'ar')
        ->assertSee('dir="rtl"', false);
    expect(bookingScreen($arabic)['locale'])->toBe('ar')
        ->and(bookingProps($arabic)['date'])->toBe('2026-11-04')
        ->and(bookingProps($arabic)['dateCarbon']['day'])->toBe('الأربعاء 4 تشرين الثاني');

    $english = $this->withCookie('tl_locale', 'ar')->get("/book/{$slug}/time?date=2026-11-04&lang=en")->assertOk()->assertSee('dir="ltr"', false);
    expect(bookingScreen($english)['locale'])->toBe('en');
});

it('flips the calendar arrows in Arabic', function (): void {
    [, , $slug] = publicFlowSetUp();
    calendarToTime($slug);

    // The arrows turn with the page direction in the React calendar (shells/booking/BookingCalendar.tsx).
    $time = $this->get("/book/{$slug}/time?lang=ar");
    expect(bookingScreen($time))->toMatchArray(['screen' => 'time', 'locale' => 'ar', 'dir' => 'rtl']);
});

// ─── Location cards go straight on ─────────────────────────────────────────

it('goes straight on from a location card', function (): void {
    [, [$a], $slug] = publicFlowSetUp(capacities: [1, 1]);
    calendarToTime($slug);

    $this->post("/book/{$slug}/location", ['location_id' => $a->id])->assertRedirect(route('booking.public.time', ['slug' => $slug]));
});

it('counts the steps for new and returning patients and for one or many locations', function (): void {
    [, , $slug] = publicFlowSetUp();
    calendarToTime($slug, 'returning');
    expect(bookingStep($this->get("/book/{$slug}/time")))->toBe(['step' => 1, 'total' => 3]);

    [, , $many] = publicFlowSetUp(capacities: [1, 1]);
    calendarToTime($many, 'new');
    expect(bookingStep($this->get("/book/{$many}/location")))->toBe(['step' => 1, 'total' => 4]);
});

// ─── Title ─────────────────────────────────────────────────────────────────

it('always shows Dr. before the therapist name on the English booking pages, the same way as in reminders', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    expect(bookingProps($this->withCookie('tl_locale', 'en')->get("/book/{$slug}")->assertOk())['therapistName'])->toBe('Dr. '.$therapist->fullName());

    expect(BookingTherapistName::for($therapist->fresh()))
        ->toBe(TherapistProfilePresenter::reminderDisplayName($therapist->fresh()->therapistProfile, $therapist->fresh()));
});

it('shows "د." and never the Latin "Dr." on the Arabic booking pages, landing to done and the manage page (HUS-173)', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $this->withCookie('tl_locale', 'ar');
    $arabic = 'د. '.$therapist->fullName();

    $landing = $this->get("/book/{$slug}")->assertOk();
    expect(bookingProps($landing)['therapistName'])->toBe($arabic);

    publicFlowPickSlot($slug);
    publicFlowNewDetails($slug)->assertRedirect(route('booking.public.review', ['slug' => $slug]));
    $review = $this->get("/book/{$slug}/review")->assertOk();
    expect(bookingProps($review)['summary']['therapist'])->toBe($arabic);

    $this->post("/book/{$slug}/review", ['consent' => '1', 'cf-turnstile-response' => 'tok', 'website' => ''])
        ->assertRedirect(route('booking.public.done', ['slug' => $slug]));
    $done = $this->get("/book/{$slug}/done")->assertOk();
    expect(bookingProps($done)['summary']['therapist'])->toBe($arabic);

    $manage = $this->get((string) bookingProps($done)['manageUrl'])->assertOk();

    foreach ([$landing, $review, $done, $manage] as $page) {
        expect(bookingScreenText($page))->toContain('د. ')->not->toContain('Dr.')
            ->and((string) $page->getContent())->not->toContain('Dr.');
    }
});

it('never doubles the title when the name already starts with Dr', function (): void {
    expect(TherapistTitledName::for('Rana Haddad'))->toBe('Dr. Rana Haddad')
        ->and(TherapistTitledName::for('Dr. Rana Haddad'))->toBe('Dr. Rana Haddad')
        ->and(TherapistTitledName::for('dr Rana'))->toBe('dr Rana')
        ->and(TherapistTitledName::for('Drew Smith'))->toBe('Dr. Drew Smith')
        ->and(TherapistTitledName::for(''))->toBe('');
});

it('adds and drops the title column with the migration', function (): void {
    $migration = require database_path('migrations/2026_10_04_000004_add_title_to_therapist_profiles_table.php');

    expect(Schema::hasColumn('therapist_profiles', 'title'))->toBeTrue();
    $migration->down();
    expect(Schema::hasColumn('therapist_profiles', 'title'))->toBeFalse();
    $migration->up();
    expect(Schema::hasColumn('therapist_profiles', 'title'))->toBeTrue();
});
