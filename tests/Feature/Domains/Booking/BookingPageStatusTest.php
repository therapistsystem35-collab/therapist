<?php

declare(strict_types=1);

require_once __DIR__.'/Support/BookingScreenTestHelpers.php';

use App\Domains\Booking\Enums\BookingOpenStatus;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

/** The saved state the status line reads: settings row, offered location, weekly hours. */
function bookingPageSaved(User $user, TherapistLocation $location, bool $enabled, bool $offered, bool $hours): void
{
    $settings = app(BookingSetupService::class)->bootstrap($user);
    $settings->forceFill(['enabled' => $enabled])->save();
    BookingLocationSettings::query()->where('therapist_location_id', $location->id)->update(['offered' => $offered]);

    if ($hours) {
        BookingWorkingHours::query()->create(['therapist_id' => $user->id, 'therapist_location_id' => $location->id, 'weekday' => 1, 'start_time' => '09:00', 'end_time' => '17:00']);
    }
}

// ─── Part 1: the booking page opens when it is set up and saved ────────────

// ─── Part 1: the status line, therapist only ───────────────────────────────

it('shows the status service result for each saved state', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    $service = app(BookingOpenState::class);

    bookingPageSaved($user, $locations[0], true, true, true);
    expect($service->status($user))->toBe(BookingOpenStatus::Live);

    config()->set('booking.enabled', false);
    expect($service->status($user))->toBe(BookingOpenStatus::FlagOff);
});

it('never tells a patient the reason the page is closed', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    bookingPageSaved($user, $locations[0], true, true, true);
    $user->therapistProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();
    $slug = BookingSettings::query()->where('therapist_id', $user->id)->value('slug');

    auth()->logout();

    $page = $this->get("/book/{$slug}")->assertOk();
    expect(bookingScreen($page)['screen'])->toBe('closed');
    assertBookingScreenLacks($page, 'subscription', 'Off, turn on', 'No hours set', 'Changes not saved');
});
