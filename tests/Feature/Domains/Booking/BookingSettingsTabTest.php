<?php

declare(strict_types=1);

use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use App\Filament\Physio\Pages\Settings;
use Livewire\Livewire;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

it('hides the Booking tab when the flag is off', function (): void {
    config()->set('booking.enabled', false);
    bookingSetupTherapist();

    Livewire::test(Settings::class)->assertDontSeeLivewire(PhysioSettingsBookingTab::class);
    Livewire::withQueryParams(['section' => 'booking'])->test(Settings::class)->assertSet('activeTab', 'profile');
});

it('shows the Booking tab when the flag is on, mapped from ?section=booking', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(Settings::class)->assertSeeLivewire(PhysioSettingsBookingTab::class);
    Livewire::withQueryParams(['section' => 'booking'])->test(Settings::class)->assertSet('activeTab', 'booking');
});

it('does not mount the Booking component when the flag is off or for a non physio user', function (): void {
    config()->set('booking.enabled', false);
    bookingSetupTherapist();
    Livewire::test(PhysioSettingsBookingTab::class)->assertNotFound();

    config()->set('booking.enabled', true);
    test()->actingAs(User::factory()->patient()->create());
    Livewire::test(PhysioSettingsBookingTab::class)->assertForbidden();
});

it('forbids the Settings page and its Booking tab for a patient', function (): void {
    config()->set('booking.enabled', true);
    test()->actingAs(User::factory()->patient()->create());

    Livewire::test(Settings::class)->assertForbidden();
});

it('creates default settings when the tab first opens and shows every section', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist(2);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('General')
        ->assertSee('Locations')
        ->assertSee('Weekly hours')
        ->assertSee('Time off')
        ->assertSee('Your booking link')
        ->assertSee('Clinic 1')
        ->assertSee('Clinic 2')
        ->assertSee('Offered online')
        ->assertSee('Patients at the same time')
        ->assertSee('Copy link')
        ->assertSee('Share on WhatsApp')
        ->assertSee('Change link')
        ->assertSee('Reset link')
        ->assertSee('/book/rana-haddad');

    expect(BookingSettings::query()->where('therapist_id', $user->id)->count())->toBe(1);
});

it('does not list soft deleted locations and keeps their stored settings', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist(2);
    Livewire::test(PhysioSettingsBookingTab::class);
    $locations[1]->delete();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Clinic 1')
        ->assertDontSee('Clinic 2');

    expect(BookingLocationSettings::query()->where('therapist_location_id', $locations[1]->id)->exists())->toBeTrue();
});

it('shows the WhatsApp warning only when the therapist phone is blank', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertDontSee('Add your WhatsApp number in Profile');

    $user->forceFill(['phone' => null])->save();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Add your WhatsApp number in Profile to get new request alerts on WhatsApp.');
});

it('saves general settings from the tab and reports a blocked enable as an error', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.buffer_min', 15)
        ->call('saveGeneral')
        ->assertHasNoErrors();

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('buffer_min'))->toBe(15);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.enabled', true)
        ->call('saveGeneral')
        ->assertHasErrors(['enabled'])
        ->assertSet('form.enabled', false);

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('enabled'))->toBeFalse();
});

it('shows a field error with a next step for an out of range value', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.horizon_days', 500)
        ->call('saveGeneral')
        ->assertHasErrors(['horizon_days']);
});

it('saves locations from the tab and rejects a tampered location id without a server error', function (): void {
    config()->set('booking.enabled', true);
    [, , $theirs] = bookingSetupTherapist();
    [$user, , $mine] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('locationRows.0.capacity', 4)
        ->call('saveLocations')
        ->assertHasNoErrors();

    expect(BookingLocationSettings::query()->where('therapist_location_id', $mine[0]->id)->value('capacity'))->toBe(4);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('locationRows.0.location_id', $theirs[0]->id)
        ->call('saveLocations')
        ->assertHasErrors(['locations']);

    expect(BookingLocationSettings::query()->where('therapist_location_id', $theirs[0]->id)->exists())->toBeFalse();
});

it('changes and resets the link from the tab', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    $component = Livewire::test(PhysioSettingsBookingTab::class)
        ->call('startSlugEdit')
        ->set('slugInput', 'admin')
        ->call('changeSlug')
        ->assertHasErrors(['slug'])
        ->set('slugInput', 'rana-physio')
        ->call('changeSlug')
        ->assertHasNoErrors()
        ->assertSet('currentSlug', 'rana-physio')
        ->assertSet('slugEditing', false);

    expect(BookingSlugHistory::query()->where('slug', 'rana-haddad')->value('mode'))->toBe('redirect');

    $component->call('resetLink')->assertHasNoErrors();

    expect(BookingSlugHistory::query()->where('therapist_id', $user->id)->pluck('mode')->unique()->all())->toBe(['dead'])
        ->and(BookingSettings::query()->where('therapist_id', $user->id)->value('slug'))->toMatch('/^therapist-[a-z0-9]{6}$/');
});

it('deletes a block from the tab and cannot delete another therapist\'s block', function (): void {
    config()->set('booking.enabled', true);
    $foreign = BookingBlock::factory()->create();
    [$user] = bookingSetupTherapist();
    $mine = BookingBlock::factory()->create([
        'therapist_id' => $user->id, 'therapist_location_id' => null, 'start_time' => null, 'end_time' => null,
        'start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(3)->toDateString(),
    ]);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->call('deleteBlock', $foreign->id)
        ->assertHasErrors(['block'])
        ->call('deleteBlock', $mine->id)
        ->assertHasNoErrors();

    expect(BookingBlock::query()->whereKey($foreign->id)->exists())->toBeTrue()
        ->and(BookingBlock::query()->whereKey($mine->id)->exists())->toBeFalse();
});

it('saves only the booking email toggle from the Notifications card', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Notifications')
        ->assertSee('Email me about online bookings')
        ->assertSet('form.notify_email', true)
        // An unsaved edit in the General card must not be saved by the toggle.
        ->set('form.buffer_min', 25)
        ->set('form.notify_email', false)
        ->call('saveNotifications')
        ->assertHasNoErrors();

    $settings = BookingSettings::query()->where('therapist_id', $user->id)->firstOrFail();
    expect($settings->notify_email)->toBeFalse()
        ->and($settings->buffer_min)->toBe(0);
});

it('no longer offers an approval mode choice', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertDontSee('When a request comes in');
});
