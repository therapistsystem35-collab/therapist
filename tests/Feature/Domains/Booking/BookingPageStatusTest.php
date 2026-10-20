<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingPageStatusService;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use Livewire\Livewire;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

/** The saved state the status line reads: settings row, offered location, weekly hours. */
function bookingPageSaved(App\Domains\Users\Models\User $user, App\Domains\Therapists\Models\TherapistLocation $location, bool $enabled, bool $offered, bool $hours): void
{
    $settings = app(App\Domains\Booking\Services\BookingSetupService::class)->bootstrap($user);
    $settings->forceFill(['enabled' => $enabled])->save();
    BookingLocationSettings::query()->where('therapist_location_id', $location->id)->update(['offered' => $offered]);

    if ($hours) {
        BookingWorkingHours::query()->create(['therapist_id' => $user->id, 'therapist_location_id' => $location->id, 'weekday' => 1, 'start_time' => '09:00', 'end_time' => '17:00']);
    }
}

// ─── Part 1: the booking page opens when it is set up and saved ────────────

it('opens the public booking flow, not the closed page, once one offered location has saved hours and booking is saved on', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('locationRows.0.offered', true)
        ->call('applyWeekdayPreset', $locations[0]->id)
        ->set('form.enabled', true)
        ->call('saveChanges')
        ->assertHasNoErrors()
        ->assertSet('failedParts', []);

    $slug = BookingSettings::query()->where('therapist_id', $user->id)->value('slug');

    $this->get("/book/{$slug}")
        ->assertOk()
        ->assertSee('Are you a new or returning patient?')
        ->assertDontSee('Not accepting online bookings');
});

it('keeps the public page closed while the switch is only turned on in the form and not saved', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    bookingPageSaved($user, $locations[0], enabled: false, offered: true, hours: true);
    $slug = BookingSettings::query()->where('therapist_id', $user->id)->value('slug');

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.enabled', true)
        ->assertSee('Changes not saved yet')
        ->assertSeeHtml('data-page-status="unsaved"');

    $this->get("/book/{$slug}")->assertOk()->assertSee('Not accepting online bookings');
});

// ─── Part 1: the status line, therapist only ───────────────────────────────

it('says the real reason in the Your booking page line', function (string $expected, string $state, Closure $arrange): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    $arrange($user, $locations[0]);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Your booking page')
        ->assertSee($expected)
        ->assertSeeHtml('data-page-status="'.$state.'"');
})->with([
    'live' => ['Live, patients can book.', 'live', fn ($u, $l) => bookingPageSaved($u, $l, true, true, true)],
    'switched off' => ['Off, turn on Accept online bookings.', 'switched_off', fn ($u, $l) => bookingPageSaved($u, $l, false, true, true)],
    'no hours' => ['No hours set for any offered location.', 'no_hours', fn ($u, $l) => bookingPageSaved($u, $l, true, true, false)],
    'no location' => ['No location is offered online.', 'no_location', fn ($u, $l) => bookingPageSaved($u, $l, true, false, false)],
    'subscription ended' => ['Your subscription has ended.', 'subscription_ended', function ($u, $l): void {
        bookingPageSaved($u, $l, true, true, true);
        $u->therapistProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
    }],
]);

it('links each reason to where it is fixed', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    bookingPageSaved($user, $locations[0], false, true, true);

    Livewire::test(PhysioSettingsBookingTab::class)->assertSeeHtml('href="#bkset-enabled"')->assertSee('Go to the switch');

    bookingPageSaved($user, $locations[0], true, true, true);
    $slug = BookingSettings::query()->where('therapist_id', $user->id)->value('slug');

    Livewire::test(PhysioSettingsBookingTab::class)->assertSee('Open your page')->assertSeeHtml('/book/'.$slug);
});

it('shows the status service result for each saved state', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    $service = app(BookingPageStatusService::class);

    bookingPageSaved($user, $locations[0], true, true, true);
    expect($service->statusFor($user))->toBe(BookingPageStatusService::LIVE);

    config()->set('booking.enabled', false);
    expect($service->statusFor($user))->toBe(BookingPageStatusService::FLAG_OFF);
});

it('never tells a patient the reason the page is closed', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    bookingPageSaved($user, $locations[0], true, true, true);
    $user->therapistProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
    $slug = BookingSettings::query()->where('therapist_id', $user->id)->value('slug');

    auth()->logout();

    $this->get("/book/{$slug}")
        ->assertOk()
        ->assertSee('Not accepting online bookings')
        ->assertDontSee('subscription')->assertDontSee('Off, turn on')->assertDontSee('No hours set')->assertDontSee('Changes not saved');
});

// ─── Part 3: descriptions live in (i) icons ────────────────────────────────

it('moves every helper line into an (i) button with an aria label and a described tooltip', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    bookingPageSaved($user, $locations[0], false, true, true);

    $html = Livewire::test(PhysioSettingsBookingTab::class)->html();

    foreach ([
        'Accept online bookings', 'Where and when', 'Time off',
        'Email me about online bookings', 'Break between sessions',
    ] as $label) {
        expect($html)->toContain('aria-label="More info about '.$label.'"');
    }

    // Each button points at a tooltip that exists and holds the text.
    preg_match_all('/<button[^>]*aria-label="More info about ([^"]+)"[^>]*aria-describedby="([^"]+)"/', $html, $buttons, PREG_SET_ORDER);
    expect(count($buttons))->toBeGreaterThan(10);

    foreach ($buttons as [, $label, $target]) {
        expect($html)->toMatch('/<span id="'.preg_quote($target, '/').'" class="bkset__info-tip" role="tooltip">[^<]{10,}<\/span>/');
    }

    // The old inline helper lines are gone.
    foreach (['Time kept free after each session.', 'How many patients you see in the same time slot.'] as $helper) {
        expect($html)->not->toContain('class="bkset__hint">'.$helper);
        expect($html)->toContain($helper);
    }
});

it('keeps validation errors, the reset warning and section titles inline', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    bookingPageSaved($user, $locations[0], false, true, true);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.new_duration_min', 7)
        ->call('saveChanges')
        ->assertHasErrors()
        ->assertSeeHtml('class="bkset__error"')
        ->assertSee('Where and when')->assertSee('Time off')->assertSee('More options')
        ->assertSee('Your old link will stop working. Anyone with it will see that the link is no longer active.');
});

it('has no Change link, only Reset link', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)->assertSee('Reset link')->assertDontSee('Change link')->assertDontSee('New link ending');
});

it('puts Copy to all days and Weekdays 9 to 5 in one Quick fill menu per location', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist(2);
    foreach ($locations as $location) {
        BookingLocationSettings::query()->where('therapist_location_id', $location->id)->update(['offered' => true]);
    }
    app(App\Domains\Booking\Services\BookingSetupService::class)->bootstrap($user);

    $html = Livewire::test(PhysioSettingsBookingTab::class)->html();

    expect(substr_count($html, 'Quick fill'))->toBe(2)
        ->and(substr_count($html, 'aria-labelledby="bkset-quickfill-'))->toBe(2)
        ->and(preg_match_all('/role="menuitem"[^>]*wire:click="(copyToAllDays|applyWeekdayPreset)\(/', $html))->toBe(4)
        ->and($html)->not->toMatch('/<button[^>]*class="tm-btn[^"]*"[^>]*>\s*Copy to all days/');
});

it('applies the quick fill menu items', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    BookingLocationSettings::query()->where('therapist_location_id', $locations[0]->id)->update(['offered' => true]);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->call('applyWeekdayPreset', $locations[0]->id)
        ->assertSee('Open')
        ->call('copyToAllDays', $locations[0]->id)
        ->assertHasNoErrors();
});

it('declares the (i) styles and the quick fill menu in the page stylesheet with logical properties', function (): void {
    $css = (string) file_get_contents(public_path('css/filament/Physio/Pages/booking-settings.css'));

    foreach (['.bkset__info-btn', '.bkset__info-tip', '.bkset__info.is-open', '.bkset__menu-list', '.bkset__pagestatus'] as $selector) {
        expect($css)->toContain($selector);
    }

    expect($css)
        ->toContain('@media (hover: hover)')
        ->toContain('.bkset__loc-toggle > .bkset__info .bkset__info-tip')
        ->toContain('.bkset__more-head > .bkset__info .bkset__info-tip')
        ->toMatch('/\.bkset__more-head[^}]+inset-inline-start:\s*auto;[^}]+inset-inline-end:\s*0;/s')
        ->not->toContain('margin-left')
        ->not->toContain('<style');
});
