<?php

declare(strict_types=1);

use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Therapists\Enums\TherapistTitle;
use App\Filament\Physio\Livewire\PhysioSettingsProfileTab;
use Livewire\Livewire;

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

    $html = $this->get("/book/{$slug}/time")->assertOk()->getContent();

    expect($html)->toContain('Choose a date')
        ->and($html)->toContain('data-cal-month="2026-11"')->toContain('November 2026')
        ->and($html)->toMatch('/<th scope="col"[^>]*>Mo<\/th>\s*<th scope="col"[^>]*>Tu<\/th>/')
        ->and($html)->toMatch('/aria-pressed="true"[^>]*data-cal-day="2026-11-02"/')
        ->and($html)->toContain('tlb-day--today')
        ->and($html)->toContain('Available times, Monday 2 November')
        ->and($html)->not->toContain('snap-x')
        ->and($html)->toContain('data-times-url="'.route('booking.public.times', ['slug' => $slug]).'"');
});

it('greys out days with no times and never makes them a link', function (): void {
    [, , $slug] = publicFlowSetUp();
    BookingWorkingHours::query()->where('weekday', 0)->delete();
    calendarToTime($slug);

    $html = $this->get("/book/{$slug}/time")->getContent();

    expect($html)->toContain('data-day-off="2026-11-08"')
        ->and($html)->not->toContain('data-cal-day="2026-11-08"')
        // Days before today are not open either.
        ->and($html)->toContain('data-day-off="2026-11-01"');
});

it('disables the previous arrow on the current month and the next arrow past the booking horizon', function (): void {
    [, , $slug] = publicFlowSetUp(['horizon_days' => 30]);
    calendarToTime($slug);

    $this->get("/book/{$slug}/time")
        ->assertSee('<span class="tlb-cal__nav" aria-disabled="true" aria-label="Previous month" role="link" data-cal-prev>', false)
        ->assertSee('month=2026-12', false);

    // The horizon ends on 2 December: December is the last month, January is never offered.
    $this->get("/book/{$slug}/time?month=2026-12")
        ->assertSee('December 2026')
        ->assertSee('<span class="tlb-cal__nav" aria-disabled="true" aria-label="Next month" role="link" data-cal-next>', false)
        ->assertSee('data-cal-day="2026-12-02"', false)
        ->assertDontSee('data-cal-day="2026-12-03"', false);

    $this->get("/book/{$slug}/time?month=2027-05")->assertSee('data-cal-month="2026-12"', false);
    $this->get("/book/{$slug}/time?month=2020-01")->assertSee('data-cal-month="2026-11"', false);
});

it('keeps the next arrow off when the horizon ends inside the current month', function (): void {
    [, , $slug] = publicFlowSetUp(['horizon_days' => 7]);
    calendarToTime($slug);

    $this->get("/book/{$slug}/time")->assertSee('aria-label="Next month" role="link" data-cal-next', false)->assertDontSee('month=2026-12', false);
});

it('picks the first day with times when another month is opened', function (): void {
    [, , $slug] = publicFlowSetUp(['horizon_days' => 60]);
    calendarToTime($slug);

    $this->get("/book/{$slug}/time?month=2026-12")->assertSee('Available times, Tuesday 1 December');
});

// ─── Times without a reload ────────────────────────────────────────────────

it('returns the times of the picked day as a fragment for the calendar', function (): void {
    [, , $slug] = publicFlowSetUp();
    calendarToTime($slug);

    $today = $this->get("/book/{$slug}/times?date=2026-11-02")->assertOk();
    $later = $this->get("/book/{$slug}/times?date=2026-11-04")->assertOk();

    expect($later->getContent())->not->toContain('<html')
        ->and($later->getContent())->toContain('Available times, Wednesday 4 November')
        ->and($later->getContent())->toContain('value="08:00"')->toContain('Morning')
        ->and($later->getContent())->toContain('name="date" value="2026-11-04"')
        // Today has the 3 hour minimum notice: nothing before 13:00.
        ->and($today->getContent())->not->toContain('value="08:00"')->not->toContain('value="12:45"')
        ->and($today->getContent())->toContain('value="13:00"');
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
    $this->get("/book/{$slug}/time?date=2026-11-08")->assertSee('That time is no longer available. Please pick another.')
        ->assertDontSee('Available times, Sunday 8 November');
});

it('shows Continue only after a time is picked, in space kept for it', function (): void {
    [, , $slug] = publicFlowSetUp();
    calendarToTime($slug);

    $html = $this->get("/book/{$slug}/time?date=2026-11-04")->getContent();
    $css = (string) file_get_contents(resource_path('css/booking-public.css'));

    expect($html)->toContain('class="tlb-actionbar tlb-continue')
        ->and($css)->toContain(".tlb-times:has(input[name='time']:checked) .tlb-continue")
        ->and($css)->toContain('visibility: hidden');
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

it('has the logo to the public home page and the public site language switcher in the top bar', function (): void {
    [, , $slug] = publicFlowSetUp();

    $html = $this->get("/book/{$slug}")->assertOk()->getContent();

    expect($html)->toContain('data-public-nav')
        ->and($html)->toContain('src="'.asset('Images/Logo-dashboards.webp').'"')
        ->and($html)->toMatch('#<a class="tl-nav__logo" href="'.preg_quote(url('/en/home'), '#').'">#')
        ->and($html)->toContain('data-locale-switcher')->toContain('data-locale-trigger')->toContain('aria-label="Select language"')
        ->and($html)->toContain('js/filament/public/public-nav.js')
        ->and($html)->toContain('tlb-brand-rule')
        ->and($html)->not->toMatch('/<a class="[^"]*"[^>]*lang="ar"[^>]*>العربية<\/a>/');
});

it('puts the same footer with the year, Terms, Privacy and the logo on every booking page', function (): void {
    [$therapist, [$location], $slug] = publicFlowSetUp();
    publicFlowPickSlot($slug);
    createRequestPhone($therapist, '71 123 456');
    $created = createRequestSubmit($therapist, $location);
    $paths = ["/book/{$slug}", "/book/{$slug}/time", "/book/{$slug}/details", '/book/ZZZZ-9999', '/booking/'.$created->plainToken, '/booking/'.str_repeat('z', 48)];

    foreach ($paths as $path) {
        $html = $this->get($path)->getContent();

        expect([$path => str_contains($html, 'data-booking-footer') && str_contains($html, '© 2026 TheraLink')])->toBe([$path => true])
            ->and($html)->toContain('href="'.url('/en/policies').'"')->toContain('#security-and-privacy')
            ->and($html)->toContain('tlb-tap')
            ->and($html)->toContain('data-booking-header');
    }

    BookingSettings::query()->update(['enabled' => false]);
    $this->get("/book/{$slug}")->assertSee('Not accepting online bookings')->assertSee('data-booking-footer', false);
});

it('switches language and keeps the patient on the same step and day', function (): void {
    [, , $slug] = publicFlowSetUp();
    calendarToTime($slug);

    $html = $this->get("/book/{$slug}/time?date=2026-11-04")->getContent();
    expect($html)->toContain(e(url("/book/{$slug}/time?date=2026-11-04&lang=ar")));

    $this->get("/book/{$slug}/time?date=2026-11-04&lang=ar")
        ->assertOk()
        ->assertCookie('tl_locale', 'ar')
        ->assertSee('dir="rtl"', false)
        ->assertSee('اختر التاريخ')
        ->assertSee('aria-label="الأربعاء 4 نوفمبر"', false);

    $this->withCookie('tl_locale', 'ar')->get("/book/{$slug}/time?date=2026-11-04&lang=en")->assertOk()->assertSee('dir="ltr"', false)->assertSee('Choose a date');
});

it('flips the calendar arrows in Arabic', function (): void {
    [, , $slug] = publicFlowSetUp();
    calendarToTime($slug);

    $this->get("/book/{$slug}/time?lang=ar")->assertSee('rtl:rotate-180', false)->assertSee('الشهر التالي');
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
    $this->get("/book/{$slug}/time")->assertSee('Step 1 of 3');

    [, , $many] = publicFlowSetUp(capacities: [1, 1]);
    calendarToTime($many, 'new');
    $this->get("/book/{$many}/location")->assertSee('Step 1 of 4');
});

// ─── Title ─────────────────────────────────────────────────────────────────

it('shows the therapist title on the booking pages the same way as in reminders', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $therapist->therapistProfile->forceFill(['title' => TherapistTitle::Dr->value])->save();

    $html = $this->get("/book/{$slug}")->assertOk()->getContent();

    expect($html)->toContain('Dr. '.e($therapist->fullName()))
        ->and(App\Domains\Booking\Support\BookingTherapistName::for($therapist->fresh()))
        ->toBe(App\Domains\Therapists\Presenters\TherapistProfilePresenter::reminderDisplayName($therapist->fresh()->therapistProfile, $therapist->fresh()));
});

it('shows the plain name when there is no title', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $this->get("/book/{$slug}")->assertSee('data-therapist-name>'.$therapist->fullName().'<', false);
});

it('saves the title from Profile settings and offers None, Dr., Mr., Ms. and Mrs.', function (): void {
    [$therapist] = publicFlowSetUp();
    $this->actingAs($therapist);

    $component = Livewire::test(PhysioSettingsProfileTab::class)->assertSet('formProfile.title', '');
    $component->set('formProfile.title', 'dr')->call('saveProfile')->assertHasNoErrors();

    expect($therapist->therapistProfile->fresh()->title)->toBe('dr');

    $component->set('formProfile.title', 'king')->call('saveProfile')->assertHasErrors(['formProfile.title']);
    $component->set('formProfile.title', '')->call('saveProfile')->assertHasNoErrors();
    expect($therapist->therapistProfile->fresh()->title)->toBeNull();

    $this->get(App\Filament\Physio\Pages\Settings::getUrl(panel: 'physio'))->assertOk()
        ->assertSee('<option value="">None</option>', false)->assertSee('>Dr.</option>', false)->assertSee('>Mrs.</option>', false);
});

it('adds and drops the title column with the migration', function (): void {
    $migration = require database_path('migrations/2026_10_04_000004_add_title_to_therapist_profiles_table.php');

    expect(Illuminate\Support\Facades\Schema::hasColumn('therapist_profiles', 'title'))->toBeTrue();
    $migration->down();
    expect(Illuminate\Support\Facades\Schema::hasColumn('therapist_profiles', 'title'))->toBeFalse();
    $migration->up();
    expect(Illuminate\Support\Facades\Schema::hasColumn('therapist_profiles', 'title'))->toBeTrue();
});
