<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/PublicFlowTestHelpers.php';
require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/AvailabilityTestHelpers.php';

/** Every public URL of the flow that a patient may have bookmarked or be in the middle of. */
const OFF_PAGE_STEP_URLS = ['', '/location', '/time', '/details', '/code', '/review', '/done'];

function offPageSwitch(User $therapist, bool $enabled): void
{
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => $enabled]);
}

it('shows the off page on the start URL and every step URL, in both languages, with no-store headers', function (string $lang): void {
    [$therapist, $locations, $slug] = publicFlowSetUp();
    $therapist->update(['phone' => '+96170123456']);
    $locations[0]->update(['phone' => null]);
    offPageSwitch($therapist, false);

    foreach (OFF_PAGE_STEP_URLS as $step) {
        $response = $this->get("/book/{$slug}{$step}?lang={$lang}")->assertOk();

        expect(bookingScreen($response)['screen'])->toBe('closed')
            ->and(bookingScreen($response)['locale'])->toBe($lang)
            ->and(bookingProps($response)['closedKind'])->toBe('off')
            ->and(bookingProps($response)['clinicPhone'])->toBe('+961 70 123 456');
        expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
        expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
    }

    foreach (['/type' => ['patient_type' => 'new'], '/location' => ['location_id' => $locations[0]->id], '/time' => ['date' => '2026-11-04', 'time' => '10:00'], '/details' => [], '/code' => [], '/review' => ['consent' => '1']] as $step => $body) {
        $response = $this->post("/book/{$slug}{$step}?lang={$lang}", $body)->assertOk();
        expect(bookingScreen($response)['screen'])->toBe('closed');
    }

    $this->getJson("/book/{$slug}/time?lang={$lang}")->assertOk()->assertJsonPath('screen', 'closed');
})->with(['en', 'ar']);

it('keeps the phone out of the page title and meta, and sends it only in the page payload', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $therapist->update(['phone' => '+96170123456']);
    offPageSwitch($therapist, false);

    $html = $this->get("/book/{$slug}")->getContent();
    preg_match('#<head>.*?</head>#s', $html, $head);

    expect($head[0] ?? '')->not->toContain('70 123 456')->not->toContain('70123456');
});

it('uses the phone of the one location when it has one', function (): void {
    [$therapist, $locations, $slug] = publicFlowSetUp();
    $therapist->update(['phone' => '+96171999888']);
    $locations[0]->update(['phone' => '+96170123456']);
    offPageSwitch($therapist, false);

    $props = bookingProps($this->get("/book/{$slug}")->assertOk());

    expect($props['clinicPhone'])->toBe('+961 70 123 456')
        ->and($props['clinicLinks']['call'])->toBe('tel:+96170123456')
        ->and($props['clinicLinks']['whatsApp'])->toBe('https://wa.me/96170123456')
        ->and($props)->not->toHaveKey('contacts');
});

it('falls back to the profile phone when no location has one', function (): void {
    [$therapist, $locations, $slug] = publicFlowSetUp();
    $therapist->update(['phone' => '+96171999888']);
    $locations[0]->update(['phone' => null]);
    offPageSwitch($therapist, false);

    expect(bookingProps($this->get("/book/{$slug}"))['clinicPhone'])->toBe('+961 71 999 888');
});

it('lists each location with its own buttons when the phones differ', function (): void {
    [$therapist, $locations, $slug] = publicFlowSetUp(capacities: [1, 1]);
    $locations[0]->update(['name' => 'Hamra Clinic', 'phone' => '+96170123456']);
    $locations[1]->update(['name' => 'Achrafieh Clinic', 'phone' => '+96103555777']);
    offPageSwitch($therapist, false);

    $props = bookingProps($this->get("/book/{$slug}")->assertOk());
    $contacts = collect($props['contacts'])->keyBy('name');

    expect($props['contacts'])->toHaveCount(2)
        ->and($contacts['Hamra Clinic']['phone'])->toBe('+961 70 123 456')
        ->and($contacts['Hamra Clinic']['call'])->toBe('tel:+96170123456')
        ->and($contacts['Achrafieh Clinic']['phone'])->toBe('+961 3 555 777')
        ->and($contacts['Achrafieh Clinic']['whatsApp'])->toBe('https://wa.me/9613555777')
        ->and($props['clinicPhone'])->toBe('')
        ->and($props)->not->toHaveKey('clinicLinks');
});

it('shows one number when several locations share it', function (): void {
    [$therapist, $locations, $slug] = publicFlowSetUp(capacities: [1, 1]);
    $therapist->update(['phone' => '+96171999888']);
    $locations[0]->update(['phone' => '+96170123456']);
    $locations[1]->update(['phone' => '+96170123456']);
    offPageSwitch($therapist, false);

    $props = bookingProps($this->get("/book/{$slug}"));

    expect($props['clinicPhone'])->toBe('+961 70 123 456')->and($props)->not->toHaveKey('contacts');
});

it('hides the buttons when there is no phone at all', function (): void {
    [$therapist, $locations, $slug] = publicFlowSetUp();
    $therapist->forceFill(['phone' => null])->save();
    $locations[0]->update(['phone' => null]);
    offPageSwitch($therapist, false);

    $props = bookingProps($this->get("/book/{$slug}")->assertOk());

    expect($props['clinicPhone'])->toBe('')->and($props)->not->toHaveKey('clinicLinks')->not->toHaveKey('contacts');
});

it('shows the same page as switched off when the subscription ended, without saying why', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();
    $therapist->therapistProfile->forceFill(['subscription_ends_at' => now()->subDays(10)])->save();

    $response = $this->get("/book/{$slug}")->assertOk();

    expect(bookingScreen($response)['screen'])->toBe('closed')->and(bookingProps($response)['closedKind'])->toBe('off');
    assertBookingScreenLacks($response, 'subscription');
    expect(strtolower($response->getContent()))->not->toContain('subscription_ends');
});

it('shows the "not available" title with no hours and with no location', function (string $reason): void {
    [$therapist, , $slug] = publicFlowSetUp();

    match ($reason) {
        'no hours' => BookingWorkingHours::query()->delete(),
        'no location' => TherapistLocation::query()->delete(),
    };

    foreach (OFF_PAGE_STEP_URLS as $step) {
        $response = $this->get("/book/{$slug}{$step}")->assertOk();

        expect(bookingScreen($response)['screen'])->toBe('closed')->and(bookingProps($response)['closedKind'])->toBe('unavailable');
    }
})->with(['no hours', 'no location']);

it('keeps the link open when only one of two locations has no hours', function (): void {
    [, $locations, $slug] = publicFlowSetUp(capacities: [1, 1]);
    BookingWorkingHours::query()->where('therapist_location_id', $locations[1]->id)->delete();

    expect(bookingScreen($this->get("/book/{$slug}")->assertOk())['screen'])->toBe('landing');
});

it('brings the booking flow back at once when booking is switched on again', function (): void {
    [$therapist, , $slug] = publicFlowSetUp();

    offPageSwitch($therapist, false);
    expect(bookingScreen($this->get("/book/{$slug}"))['screen'])->toBe('closed');

    offPageSwitch($therapist, true);
    $back = $this->get("/book/{$slug}")->assertOk();

    expect(bookingScreen($back)['screen'])->toBe('landing');
    expect($back->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('still answers an unknown link as inactive', function (): void {
    publicFlowSetUp();

    $this->get('/book/does-not-exist')->assertNotFound();
    expect(bookingScreen($this->get('/book/does-not-exist'))['screen'])->toBe('inactive');
});
