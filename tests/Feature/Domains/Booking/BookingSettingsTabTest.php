<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingSlugHistory;
use App\Domains\Booking\Models\BookingWorkingHours;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use App\Filament\Physio\Pages\Settings;
use Livewire\Livewire;

require_once __DIR__.'/Support/BookingSetupTestHelpers.php';

/** True when the rendered HTML holds this option, selected or not. */
function bookingTabHasOption(string $html, string $value, string $label, bool $selected): bool
{
    return preg_match('/<option value="'.preg_quote($value, '/').'"\s*'.($selected ? 'selected' : '').'\s*>'.preg_quote($label, '/').'<\/option>/', $html) === 1;
}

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

it('creates default settings when the tab first opens and shows every section in the new order', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist(2);

    $html = Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Accept online bookings')
        ->assertSee('Where and when')
        ->assertSee('Session length')
        ->assertSee('Time off')
        ->assertSee('More options')
        ->assertSee('Clinic 1')
        ->assertSee('Clinic 2')
        ->assertSee('Offered online')
        ->assertSee('Copy link')
        ->assertSee('Share on WhatsApp')
        ->assertSee('Reset link')
        ->assertSee('/book/'.BookingSettings::query()->where('therapist_id', $user->id)->value('slug'))
        // The old cards and their own save buttons are gone.
        ->assertDontSee('Weekly hours')
        ->assertDontSee('Save general settings')
        ->assertDontSee('Save locations')
        ->assertDontSee('Save notification setting')
        ->assertDontSee('Save hours for')
        ->html();

    // Status first, then locations, session length, time off, more options.
    $positions = array_map(fn (string $needle): int => (int) strpos($html, $needle), [
        'Accept online bookings', 'Where and when', 'Session length', 'Time off', 'More options',
    ]);
    $sorted = $positions;
    sort($sorted);
    expect($positions)->toBe($sorted);

    expect(BookingSettings::query()->where('therapist_id', $user->id)->count())->toBe(1);
});

it('shows the v1.6 header copy and not the old approval sentence', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Returning patients confirm with their phone and file number and are booked right away. New patients send a request, and you contact them to confirm.')
        ->assertDontSee('You approve each request from your Appointments page');
});

it('keeps More options closed on load', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSeeHtml('more: false')
        ->assertSeeHtml('aria-controls="bkset-more-panel"')
        ->assertSeeHtml('id="bkset-more-panel" class="bkset__more-panel" x-show="more"');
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

it('no longer asks for a WhatsApp number for request alerts, since therapists get email and in-app only', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    $user->forceFill(['phone' => null])->save();

    Livewire::test(PhysioSettingsBookingTab::class)->assertDontSee('Add your WhatsApp number in Profile');
});

it('no longer shows removed booking controls', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertDontSee('Most online bookings per day')
        ->assertDontSee('Block a number after')
        ->assertDontSee('One number can have up to')
        ->assertDontSee('New patient requests expire after')
        ->assertDontSee('Offer a new start time every')
        ->assertDontSee('Ask patients for medical details')
        ->assertDontSee('Blocked numbers')
        ->assertDontSee('Block a number')
        ->assertSee('Email me about online bookings');
});

it('saves every setting from one Save changes click and audits it like the Action does', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.new_duration_min', 45)
        ->set('form.returning_duration_min', 30)
        ->set('form.buffer_min', 10)
        ->set('form.min_notice_hours', 24)
        ->set('form.horizon_days', 60)
        ->set('form.cancel_cutoff_hours', 6)
        ->set('form.notify_email', false)
        ->call('saveChanges')
        ->assertHasNoErrors()
        ->assertSet('failedParts', []);

    $settings = BookingSettings::query()->where('therapist_id', $user->id)->firstOrFail();
    expect($settings->new_duration_min)->toBe(45)
        ->and($settings->returning_duration_min)->toBe(30)
        ->and($settings->buffer_min)->toBe(10)
        ->and($settings->min_notice_hours)->toBe(24)
        ->and($settings->horizon_days)->toBe(60)
        ->and($settings->cancel_cutoff_hours)->toBe(6)
        ->and($settings->notify_email)->toBeFalse()
        // Untouched on the tab, so unchanged.
        ->and($settings->max_upcoming_per_phone)->toBe(2)
        // The settings the tab no longer shows keep their defaults.
        ->and($settings->slot_step_min)->toBeNull()
        ->and($settings->daily_cap)->toBeNull()
        ->and($settings->response_window_hours)->toBe(24)
        ->and($settings->strike_limit)->toBe(2);

    $log = AuditLog::query()->where('action', 'booking_settings.updated')->latest('id')->firstOrFail();
    expect($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->old_values)->toMatchArray(['new_duration_min' => 60, 'buffer_min' => 0, 'notify_email' => true])
        ->and($log->new_values)->toMatchArray(['new_duration_min' => 45, 'buffer_min' => 10, 'notify_email' => false]);
});

it('shows Upcoming bookings per patient with the default 2 for a therapist who never set it', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    BookingSettings::query()->where('therapist_id', $user->id)->delete();
    app(BookingSetupService::class)->bootstrap($user);

    $component = Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Upcoming bookings per patient')
        ->assertSet('form.max_upcoming_per_phone', 2);

    expect($component->html())->toContain('id="bkset-max_upcoming_per_phone"')->toContain('type="number"')->toContain('min="1"')->toContain('max="10"');
    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('max_upcoming_per_phone'))->toBe(2);
});

it('saves Upcoming bookings per patient and audits the change', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.max_upcoming_per_phone', 4)
        ->call('saveChanges')
        ->assertHasNoErrors()
        ->assertSet('failedParts', []);

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('max_upcoming_per_phone'))->toBe(4);

    $log = AuditLog::query()->where('action', 'booking_settings.updated')->latest('id')->firstOrFail();
    expect($log->old_values)->toMatchArray(['max_upcoming_per_phone' => 2])
        ->and($log->new_values)->toMatchArray(['max_upcoming_per_phone' => 4]);
});

it('refuses Upcoming bookings per patient of 0 or 11 and keeps the saved value', function (int $value): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.max_upcoming_per_phone', $value)
        ->call('saveChanges')
        ->assertHasErrors(['max_upcoming_per_phone'])
        ->assertSet('failedParts', ['Settings']);

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('max_upcoming_per_phone'))->toBe(2);
})->with([0, 11]);

it('keeps a saved value that is not on a dropdown list and does not change it on save', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    app(BookingSetupService::class)->bootstrap($user);
    BookingSettings::query()->where('therapist_id', $user->id)->update([
        'new_duration_min' => 50,
        'returning_duration_min' => 35,
        'buffer_min' => 20,
        'min_notice_hours' => 5,
        'horizon_days' => 45,
        'response_window_hours' => 10,
        'cancel_cutoff_hours' => 4,
        'daily_cap' => 7,
    ]);

    $component = Livewire::test(PhysioSettingsBookingTab::class);
    $html = $component->html();

    // Custom session lengths use the manual inputs; other odd stored values remain selected choices.
    expect($html)->toContain('id="bkset-new_duration_min-manual"')
        ->toContain('id="bkset-returning_duration_min-manual"')
        ->toContain('value="50"')
        ->toContain('value="35"');

    foreach ([['20', '20 minutes'], ['5', '5 hours'], ['45', '45 days'], ['4', '4 hours']] as [$value, $label]) {
        expect(bookingTabHasOption($html, $value, $label, true))->toBeTrue("{$label} should be offered and selected");
    }

    // Opening the tab is not a change.
    $component->assertDontSee('Save changes');

    // Change something else; the odd values must come through untouched.
    $component->set('form.notify_email', false)->assertSee('Save changes')->call('saveChanges')->assertHasNoErrors();

    $settings = BookingSettings::query()->where('therapist_id', $user->id)->firstOrFail();
    expect($settings->new_duration_min)->toBe(50)
        ->and($settings->returning_duration_min)->toBe(35)
        ->and($settings->buffer_min)->toBe(20)
        ->and($settings->min_notice_hours)->toBe(5)
        ->and($settings->horizon_days)->toBe(45)
        ->and($settings->response_window_hours)->toBe(10)
        ->and($settings->cancel_cutoff_hours)->toBe(4)
        ->and($settings->daily_cap)->toBe(7)
        ->and($settings->notify_email)->toBeFalse();

    $log = AuditLog::query()->where('action', 'booking_settings.updated')->latest('id')->firstOrFail();
    expect(array_keys($log->new_values))->toBe(['notify_email']);
});

it('keeps the listed dropdown choices and still offers the stored odd value after another pick', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();
    app(BookingSetupService::class)->bootstrap($user);
    BookingSettings::query()->where('therapist_id', $user->id)->update(['buffer_min' => 20]);

    $html = Livewire::test(PhysioSettingsBookingTab::class)->set('form.buffer_min', 15)->html();

    expect(bookingTabHasOption($html, '20', '20 minutes', false))->toBeTrue()
        ->and(bookingTabHasOption($html, '15', '15 minutes', true))->toBeTrue()
        ->and(bookingTabHasOption($html, '0', 'None', false))->toBeTrue();
});

it('shows the Save bar only when the form is dirty and Discard puts everything back', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertDontSee('Save changes')
        // The save bar is not rendered on a clean form. Match the button, not the word: the Alpine leave
        // dialog's comment in x-data also says "Discard".
        ->assertDontSeeHtml('wire:click="discardChanges"')
        ->set('form.buffer_min', 15)
        ->assertSee('Save changes')
        ->assertSeeHtml('wire:click="discardChanges"')
        ->set('form.buffer_min', 0)
        ->assertDontSee('Save changes')
        // A new therapist starts with every location offered.
        ->set('locationRows.0.offered', false)
        ->assertSee('Save changes')
        ->call('applyWeekdayPreset', $locations[0]->id)
        ->call('discardChanges')
        ->assertDontSee('Save changes')
        ->assertSet('locationRows.0.offered', true)
        ->assertSet("hours.{$locations[0]->id}", []);

    expect(BookingLocationSettings::query()->where('therapist_id', $user->id)->where('offered', true)->exists())->toBeTrue()
        ->and(BookingWorkingHours::query()->count())->toBe(0);
});

it('saves settings, the offered location and its hours together and turns booking on', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    $locationId = $locations[0]->id;

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('locationRows.0.offered', true)
        ->set('locationRows.0.capacity', 3)
        ->call('applyWeekdayPreset', $locationId)
        ->set('form.buffer_min', 15)
        ->set('form.enabled', true)
        ->call('saveChanges')
        ->assertHasNoErrors()
        ->assertSet('failedParts', [])
        ->assertSet('persistedEnabled', true)
        ->assertDontSee('Save changes');

    $location = BookingLocationSettings::query()->where('therapist_location_id', $locationId)->firstOrFail();
    expect($location->offered)->toBeTrue()
        ->and($location->capacity)->toBe(3)
        ->and(BookingWorkingHours::query()->where('therapist_location_id', $locationId)->count())->toBe(5);

    $settings = BookingSettings::query()->where('therapist_id', $user->id)->firstOrFail();
    expect($settings->enabled)->toBeTrue()->and($settings->buffer_min)->toBe(15);

    $sections = AuditLog::query()->where('action', 'booking_settings.updated')->get()
        ->map(fn (AuditLog $log): string => (string) ($log->new_values['section'] ?? 'settings'))->sort()->values()->all();
    expect($sections)->toBe(['locations', 'settings', 'working_hours']);
});

it('names the part that failed, keeps its values, and still saves the other parts', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    $locationId = $locations[0]->id;

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('locationRows.0.offered', true)
        ->set("hours.{$locationId}.1", [['start' => '13:00', 'end' => '13:00']])
        ->set('form.buffer_min', 15)
        ->call('saveChanges')
        ->assertSet('failedParts', ['Weekly hours for Clinic 1'])
        ->assertHasErrors(["hours.{$locationId}"])
        ->assertSet("hours.{$locationId}.1", [['start' => '13:00', 'end' => '13:00']])
        ->assertSee('Not saved: Weekly hours for Clinic 1')
        ->assertSee('Save changes');

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('buffer_min'))->toBe(15)
        ->and(BookingLocationSettings::query()->where('therapist_location_id', $locationId)->value('offered'))->toBeTrue()
        ->and(BookingWorkingHours::query()->count())->toBe(0);
});

it('shows an inline error for a range that ends before it starts and never saves it', function (): void {
    config()->set('booking.enabled', true);
    [, , $locations] = bookingSetupTherapist();
    $locationId = $locations[0]->id;

    foreach ([['09:00', '09:00'], ['14:00', '10:00']] as [$start, $end]) {
        Livewire::test(PhysioSettingsBookingTab::class)
            ->set('locationRows.0.offered', true)
            ->set("hours.{$locationId}.2", [['start' => $start, 'end' => $end]])
            ->assertSee('The end time must be after the start time. Change the end time, or remove this range.')
            ->call('saveChanges')
            ->assertHasErrors(["hours.{$locationId}"]);

        expect(BookingWorkingHours::query()->count())->toBe(0);
    }
});

it('adds the next free range and never a zero length one', function (): void {
    config()->set('booking.enabled', true);
    [, , $locations] = bookingSetupTherapist();
    $locationId = $locations[0]->id;

    $component = Livewire::test(PhysioSettingsBookingTab::class)
        ->set('locationRows.0.offered', true)
        ->call('toggleDay', $locationId, 1)
        ->assertSet("hours.{$locationId}.1", [['start' => '09:00', 'end' => '17:00']])
        ->call('addRange', $locationId, 1)
        ->call('addRange', $locationId, 1);

    $day = $component->get("hours.{$locationId}.1");
    expect($day)->toBe([
        ['start' => '09:00', 'end' => '17:00'],
        ['start' => '18:00', 'end' => '20:00'],
        ['start' => '21:00', 'end' => '23:00'],
    ]);

    foreach ($day as $range) {
        expect($range['start'] < $range['end'])->toBeTrue();
    }

    // Nothing is left after 23:45, so the button says so instead of adding a range.
    $component
        ->set("hours.{$locationId}.2", [['start' => '20:00', 'end' => '23:45']])
        ->call('addRange', $locationId, 2)
        ->assertHasErrors(["hours.{$locationId}.2"])
        ->assertSet("hours.{$locationId}.2", [['start' => '20:00', 'end' => '23:45']]);

    // Closing a day removes its ranges.
    $component->call('toggleDay', $locationId, 1)->assertSet("hours.{$locationId}.1", []);
});

it('disables the Accept online bookings switch with a reason until the offered locations have hours', function (): void {
    config()->set('booking.enabled', true);
    [, , $locations] = bookingSetupTherapist();
    $locationId = $locations[0]->id;
    $switchTag = fn (string $html): string => preg_match('/<input[^>]*id="bkset-enabled"[^>]*>/s', $html, $m) === 1 ? $m[0] : '';

    // A new therapist starts with every location offered, but with no hours yet.
    $component = Livewire::test(PhysioSettingsBookingTab::class);
    expect($switchTag($component->html()))->toContain('disabled');
    $component->assertSee('Set hours for Clinic 1 below first.');
    expect($component->viewData('status')['canEnable'])->toBeFalse();

    $component->set('locationRows.0.offered', false);
    expect($switchTag($component->html()))->toContain('disabled');
    $component->assertSee('Turn on "Offered online" for a location below first.');

    $component->set('locationRows.0.offered', true)->call('toggleDay', $locationId, 1);
    expect($switchTag($component->html()))->not->toContain('disabled');
    $component->assertDontSee('Set hours for Clinic 1 below first.');
    expect($component->viewData('status')['canEnable'])->toBeTrue();

    // A range that is broken does not count as hours.
    $component->set("hours.{$locationId}.1", [['start' => '10:00', 'end' => '10:00']]);
    expect($switchTag($component->html()))->toContain('disabled');

    // Once booking is on, the switch can always be turned off.
    $component->call('applyWeekdayPreset', $locationId)->set('form.enabled', true)->call('saveChanges')->assertHasNoErrors();
    foreach ([1, 2, 3, 4, 5] as $weekday) {
        $component->call('toggleDay', $locationId, $weekday);
    }
    expect($component->viewData('status')['canEnable'])->toBeFalse()
        ->and($switchTag($component->html()))->not->toContain('disabled');
});

it('still refuses to turn booking on from the server without hours', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.enabled', true)
        ->call('saveChanges')
        ->assertHasErrors(['enabled'])
        ->assertSet('form.enabled', false);

    expect(BookingSettings::query()->where('therapist_id', $user->id)->value('enabled'))->toBeFalse();
});

it('shows the three step checklist with done states while booking is off and hides it once on', function (): void {
    config()->set('booking.enabled', true);
    [$user, , $locations] = bookingSetupTherapist();
    $done = fn ($component): array => array_column($component->viewData('status')['steps'], 'done');

    $component = Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Choose where you see patients')
        ->assertSee('Set your hours')
        ->assertSee('Turn on online booking');
    expect($done($component))->toBe([true, false, false]);

    $component->set('locationRows.0.offered', false);
    expect($done($component))->toBe([false, false, false]);

    $component->set('locationRows.0.offered', true);
    expect($done($component))->toBe([true, false, false]);

    $component->call('applyWeekdayPreset', $locations[0]->id);
    expect($done($component))->toBe([true, true, false]);

    $component->set('form.enabled', true)->call('saveChanges')->assertHasNoErrors()
        ->assertDontSee('Choose where you see patients');
});

it('shows an error with a next step for an out of range value', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('form.horizon_days', 500)
        ->call('saveChanges')
        ->assertHasErrors(['horizon_days'])
        ->assertSet('failedParts', ['Settings'])
        ->assertSee('Booking horizon must be 1 to 90 days.');
});

it('saves the location capacity from More options and rejects a tampered location id without a server error', function (): void {
    config()->set('booking.enabled', true);
    [, , $theirs] = bookingSetupTherapist();
    [$user, , $mine] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('locationRows.0.offered', true)
        ->set('locationRows.0.capacity', 4)
        ->call('saveChanges')
        ->assertHasNoErrors();

    expect(BookingLocationSettings::query()->where('therapist_location_id', $mine[0]->id)->value('capacity'))->toBe(4);

    Livewire::test(PhysioSettingsBookingTab::class)
        ->set('locationRows.0.location_id', $theirs[0]->id)
        ->call('saveChanges')
        ->assertHasErrors(['locations'])
        ->assertSet('failedParts', ['Locations']);

    expect(BookingLocationSettings::query()->where('therapist_location_id', $theirs[0]->id)->exists())->toBeFalse();
});

it('resets the link from the tab and the old link stops working', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    $component = Livewire::test(PhysioSettingsBookingTab::class);
    $component->call('resetLink')->assertHasNoErrors();

    expect(BookingSlugHistory::query()->where('therapist_id', $user->id)->pluck('mode')->unique()->all())->toBe(['dead'])
        ->and(BookingSettings::query()->where('therapist_id', $user->id)->value('slug'))->not->toBe('rana-haddad')
        ->and($component->get('currentSlug'))->toBe(BookingSettings::query()->where('therapist_id', $user->id)->value('slug'));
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

it('saves the booking email switch with the rest and audits it', function (): void {
    config()->set('booking.enabled', true);
    [$user] = bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Email me about online bookings')
        ->assertSet('form.notify_email', true)
        ->set('form.notify_email', false)
        ->call('saveChanges')
        ->assertHasNoErrors();

    $settings = BookingSettings::query()->where('therapist_id', $user->id)->firstOrFail();
    expect($settings->notify_email)->toBeFalse()
        ->and($settings->buffer_min)->toBe(0);

    $log = AuditLog::query()->where('action', 'booking_settings.updated')->latest('id')->firstOrFail();
    expect($log->old_values)->toBe(['notify_email' => true])->and($log->new_values)->toBe(['notify_email' => false]);
});

it('opens Add time off in a window and tells the page to close it after the block is saved', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertSee('Add time off')
        ->assertSeeHtml('x-on:bkset-block-saved.window="blockOpen = false"')
        ->set('blockForm.start_date', now()->addDays(9)->toDateString())
        ->call('submitBlock')
        ->assertHasNoErrors()
        ->assertDispatched('bkset-block-saved');

    expect(BookingBlock::query()->count())->toBe(1);
});

it('no longer offers an approval mode choice', function (): void {
    config()->set('booking.enabled', true);
    bookingSetupTherapist();

    Livewire::test(PhysioSettingsBookingTab::class)
        ->assertDontSee('When a request comes in');
});
