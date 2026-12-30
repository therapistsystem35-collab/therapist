<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingOpenStatus;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Users\Models\User;

require_once __DIR__.'/../Domains/Booking/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/../Domains/Booking/Support/AcceptTestHelpers.php';
require_once __DIR__.'/../Domains/Booking/Support/BookingScreenTestHelpers.php';

/*
 * Online booking is a plan lever (online_booking_enabled), off unless the plan grants it. This file
 * does not call allowOnlineBookingOnEveryPlan(), so the real plan check runs.
 */

beforeEach(fn () => $this->withoutVite());

function grantOnlineBooking(User $therapist): void
{
    assignTherapistPlanFeatures($therapist, ['online_booking_enabled' => true] + SubscriptionPlanFeatureCatalog::basicFeatures());
}

it('closes the public booking link when the plan has no online booking', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    $response = $this->get("/book/{$slug}")->assertOk();
    expect(bookingScreen($response)['screen'])->toBe('closed')
        ->and(bookingProps($response)['closedKind'])->toBe('off')
        ->and(app(BookingOpenState::class)->status($therapist))->toBe(BookingOpenStatus::NotOnPlan)
        ->and(app(BookingOpenState::class)->openSettings((int) $therapist->id))->toBeNull();
});

it('opens the public booking link when the plan includes online booking', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    grantOnlineBooking($therapist);

    expect(bookingScreen($this->get("/book/{$slug}"))['screen'])->toBe('landing')
        ->and(app(BookingOpenState::class)->openSettings((int) $therapist->id))->not->toBeNull();
});

it('drops the Booking settings tab and refuses its API when the plan has no online booking', function (): void {
    acceptSetUp();

    $settings = $this->getJson('/api/physio/settings')->assertOk();
    expect($settings->json('data.booking_enabled'))->toBeFalse()
        ->and(array_column($settings->json('data.tabs'), 'key'))->not->toContain('booking');
    $this->getJson('/api/physio/settings/booking')->assertForbidden();
    $this->putJson('/api/physio/settings/booking', ['locations' => [], 'hours' => []])->assertForbidden();
});

it('shows the Booking settings tab and its API when the plan includes online booking', function (): void {
    [$therapist] = acceptSetUp();
    grantOnlineBooking($therapist);

    $settings = $this->getJson('/api/physio/settings')->assertOk();
    expect($settings->json('data.booking_enabled'))->toBeTrue()
        ->and(array_column($settings->json('data.tabs'), 'key'))->toContain('booking');
    $this->getJson('/api/physio/settings/booking')->assertOk();
});

it('keeps online booking off on every seeded plan for now', function (): void {
    foreach (SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName() as $features) {
        expect($features['online_booking_enabled'])->toBeFalse();
    }

    expect(SubscriptionPlanFeatureCatalog::normalizeForForm(['automation_enabled' => true])['online_booking_enabled'])->toBeFalse();
});
