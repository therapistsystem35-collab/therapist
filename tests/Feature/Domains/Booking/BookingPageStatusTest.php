<?php

declare(strict_types=1);

require_once __DIR__.'/Support/BookingScreenTestHelpers.php';

use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;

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

// ─── Part 1: the status line, therapist only ───────────────────────────────

it('never tells a patient the reason the page is closed', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    bookingPageSaved($user, $locations[0], true, true, true);
    $user->therapistProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
    $slug = BookingSettings::query()->where('therapist_id', $user->id)->value('slug');

    auth()->logout();

    $this->get("/book/{$slug}")
        ->assertOk()
        ->assertBookingSee('Not accepting online bookings')
        ->assertBookingDontSee('subscription')->assertBookingDontSee('Off, turn on')->assertBookingDontSee('No hours set')->assertBookingDontSee('Changes not saved');
});

// ─── Part 3: descriptions live in (i) icons ────────────────────────────────

it('serves booking settings from the kit SPA without the deleted page stylesheet', function (): void {
    expect(file_exists(public_path('css/filament/Physio/Pages/booking-settings.css')))->toBeFalse();

    $page = (string) file_get_contents(base_path('resources/js/spa/pages/physio/settings/BookingTab.tsx'));

    expect($page)
        ->toContain('BookingPanel')
        ->not->toContain('bkset__')
        ->not->toContain('margin-left');
});
