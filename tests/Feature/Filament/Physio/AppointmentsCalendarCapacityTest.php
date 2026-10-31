<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingSettings;
use App\Filament\Physio\Pages\Appointments;
use Livewire\Livewire;

require_once __DIR__.'/../../Domains/Booking/Support/AcceptTestHelpers.php';

/*
| A drag or resize on the calendar runs the same capacity probe as the booking modal before it saves
| (spec 10.13): a time online booking counts as full asks "Save anyway", never blocks, and stays silent
| when nothing online depends on it. Now is Monday 2 Nov 2026 10:00 Beirut, capacity 1 at the location.
*/

function calendarTime(AppointmentSchedule $appointment): string
{
    $fresh = $appointment->fresh();

    return $fresh->date->toDateString().' '.substr((string) $fresh->time, 0, 5).' '.$fresh->duration;
}

it('asks to confirm a drag into a full slot and saves nothing yet', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');
    $moving = availabilityAppointment($therapist, $location, '2026-11-04', '14:00');

    Livewire::test(Appointments::class)
        ->call('rescheduleFromCalendar', $moving->id, '2026-11-04', '10:00')
        ->assertReturned(Appointments::CALENDAR_MOVE_NEEDS_CONFIRM)
        ->assertDispatched('appointments-capacity-warning')
        ->assertSet('calendarCapacityWarning.capacity', 1)
        ->assertSet('calendarCapacityWarning.appointments', 1)
        ->assertSee('This time is already full for online booking.')
        ->assertSee('Save anyway');

    expect(calendarTime($moving))->toBe('2026-11-04 14:00 60');
});

it('saves the move when the therapist picks Save anyway', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');
    $moving = availabilityAppointment($therapist, $location, '2026-11-04', '14:00');

    Livewire::test(Appointments::class)
        ->call('rescheduleFromCalendar', $moving->id, '2026-11-04', '10:00')
        ->call('saveCalendarMoveAnyway')
        ->assertReturned(true)
        ->assertSet('calendarCapacityWarning', null)
        ->assertSet('calendarMove', null)
        ->assertDispatched('appointments-updated');

    expect(calendarTime($moving))->toBe('2026-11-04 10:00 60');
});

it('asks to confirm a resize that runs into a full time, and changes nothing on Change the time', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $resized = availabilityAppointment($therapist, $location, '2026-11-04', '10:00');
    availabilityAppointment($therapist, $location, '2026-11-04', '11:30');

    $page = Livewire::test(Appointments::class)
        ->call('resizeFromCalendar', $resized->id, '2026-11-04', '10:00', 120)
        ->assertReturned(Appointments::CALENDAR_MOVE_NEEDS_CONFIRM);

    $page->call('dismissCalendarCapacityWarning')
        ->assertSet('calendarCapacityWarning', null)
        ->assertDispatched('appointments-updated');

    expect(calendarTime($resized))->toBe('2026-11-04 10:00 60');

    // A later "Save anyway" has nothing left to save.
    $page->call('saveCalendarMoveAnyway')->assertReturned(false);
    expect(calendarTime($resized))->toBe('2026-11-04 10:00 60');
});

it('saves a resize after Save anyway with the new length', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $resized = availabilityAppointment($therapist, $location, '2026-11-04', '10:00');
    availabilityAppointment($therapist, $location, '2026-11-04', '11:30');

    Livewire::test(Appointments::class)
        ->call('resizeFromCalendar', $resized->id, '2026-11-04', '10:00', 120)
        ->call('saveCalendarMoveAnyway')
        ->assertReturned(true);

    expect(calendarTime($resized))->toBe('2026-11-04 10:00 120');
});

it('saves straight away when the slot has room', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');
    $moving = availabilityAppointment($therapist, $location, '2026-11-04', '14:00');

    Livewire::test(Appointments::class)
        ->call('rescheduleFromCalendar', $moving->id, '2026-11-04', '12:00')
        ->assertReturned(true)
        ->assertNotDispatched('appointments-capacity-warning')
        ->assertSet('calendarCapacityWarning', null);

    expect(calendarTime($moving))->toBe('2026-11-04 12:00 60');
});

it('stays silent as before when booking is off and no request is waiting', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');
    $moving = availabilityAppointment($therapist, $location, '2026-11-04', '14:00');

    Livewire::test(Appointments::class)
        ->call('rescheduleFromCalendar', $moving->id, '2026-11-04', '10:00')
        ->assertReturned(true)
        ->assertNotDispatched('appointments-capacity-warning');

    expect(calendarTime($moving))->toBe('2026-11-04 10:00 60');
});

it('stays silent when the feature flag is off', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    config()->set('booking.enabled', false);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');
    $moving = availabilityAppointment($therapist, $location, '2026-11-04', '14:00');

    Livewire::test(Appointments::class)
        ->call('rescheduleFromCalendar', $moving->id, '2026-11-04', '10:00')
        ->assertReturned(true);

    expect(calendarTime($moving))->toBe('2026-11-04 10:00 60');
});
