<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingOpenStatus;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

/**
 * One therapist per row, in the state the row names. Every status must give the same answer through
 * status(), openSettings() and closedKind(): those are what the settings page, the booking steps and the
 * patient's closed page read.
 */
function openStateTherapist(string $case): User
{
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist(2);
    $settings = app(BookingSetupService::class)->bootstrap($user);
    $settings->forceFill(['enabled' => $case !== 'switched off'])->save();

    // Both locations offered; hours at the first, and at the second unless a row wants it missing.
    BookingLocationSettings::query()->whereIn('therapist_location_id', [$locations[0]->id, $locations[1]->id])
        ->update(['offered' => $case !== 'no location']);
    $withHours = match ($case) {
        'no hours' => [],
        'hours at one location' => [$locations[0]],
        default => $locations,
    };
    foreach ($withHours as $location) {
        BookingWorkingHours::query()->create(['therapist_id' => $user->id, 'therapist_location_id' => $location->id, 'weekday' => 1, 'start_time' => '09:00', 'end_time' => '17:00']);
    }

    match ($case) {
        'flag off' => config()->set('booking.enabled', false),
        'platform paused' => app(AdminSettingService::class)->getOrCreate()->update(['online_booking_enabled' => false]),
        'inactive' => $user->forceFill(['is_active' => false])->save(),
        'subscription ended' => $user->therapistProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save(),
        default => null,
    };

    return $user->fresh();
}

it('answers the same through status, openSettings and closedKind', function (string $case, BookingOpenStatus $status, bool $open, ?string $closedKind): void {
    $user = openStateTherapist($case);
    $state = app(BookingOpenState::class);

    expect($state->status($user))->toBe($status)
        ->and($state->openSettings((int) $user->id) !== null)->toBe($open)
        ->and($state->closedKind($user))->toBe($closedKind);
})->with([
    'live' => ['live', BookingOpenStatus::Live, true, null],
    'feature flag off' => ['flag off', BookingOpenStatus::FlagOff, false, 'unavailable'],
    'platform paused' => ['platform paused', BookingOpenStatus::PlatformPaused, false, 'paused'],
    'therapist deactivated' => ['inactive', BookingOpenStatus::Inactive, false, 'off'],
    'switched off' => ['switched off', BookingOpenStatus::SwitchedOff, false, 'off'],
    'subscription ended' => ['subscription ended', BookingOpenStatus::SubscriptionEnded, false, 'off'],
    // Switched on with nothing to offer: the link resolves, and the closed page says unavailable.
    'no location offered' => ['no location', BookingOpenStatus::NoLocation, true, 'unavailable'],
    'no hours anywhere' => ['no hours', BookingOpenStatus::NoHours, true, 'unavailable'],
    // Hours at one of two offered locations: the settings page warns, the link stays open.
    'hours at one location' => ['hours at one location', BookingOpenStatus::NoHours, true, null],
]);

it('reads the platform pause and the new patient pause', function (): void {
    $user = openStateTherapist('live');
    $state = app(BookingOpenState::class);
    config()->set('booking.link_pause_at', 1);

    expect($state->platformPaused())->toBeFalse()
        ->and($state->newPatientsPaused((int) $user->id))->toBeFalse()
        ->and(BookingOpenState::newPatientPauseAt())->toBe(1);
});
