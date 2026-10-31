<?php

declare(strict_types=1);

use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Models\BookingRequest;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use App\Filament\Physio\Pages\Appointments;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

/*
| Part C, P-T2: online bookings on the Physio calendar. Online booked appointments carry the flag, the
| teal edge class and the globe class; pending requests are placeholders on their slot in every view;
| the "Online booked" source filter; and the 18 November case: a request sent while the calendar is open.
*/

/** The ranges FullCalendar asks for (timeZone UTC, so the strings end in Z). */
function onlineCalendarRanges(): array
{
    return [
        'month' => ['2026-11-01T00:00:00Z', '2026-12-13T00:00:00Z'],
        'week' => ['2026-11-15T00:00:00Z', '2026-11-22T00:00:00Z'],
        'day' => ['2026-11-18T00:00:00Z', '2026-11-19T00:00:00Z'],
    ];
}

/** A returning patient's direct confirm on Wed 4 Nov 10:00: an online booked appointment. */
function onlineDirectConfirm($therapist, $location): void
{
    $patient = createRequestPatient($therapist, '71 222 333');
    createRequestPhone($therapist, '71 222 333');
    createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null]);
}

it('marks an online booked appointment with the flag, the teal edge class and the globe icon class, and a manual one with neither', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    onlineDirectConfirm($therapist, $location);
    availabilityAppointment($therapist, $location, '2026-11-05', '14:00');

    $events = collect(Livewire::test(Appointments::class)->instance()->getCalendarEvents('2026-11-01T00:00:00Z', '2026-11-08T00:00:00Z'))->keyBy('start');
    $online = $events['2026-11-04T10:00:00'];
    $manual = $events['2026-11-05T14:00:00'];

    expect($online['extendedProps']['online_booked'])->toBeTrue()
        ->and($online['classNames'])->toContain('appt-fc-event--online')
        ->and($online['classNames'])->toContain('appt-fc-icon--globe')
        ->and($manual['extendedProps']['online_booked'])->toBeFalse()
        ->and($manual['classNames'])->not->toContain('appt-fc-event--online')
        ->and($manual['classNames'])->not->toContain('appt-fc-icon--globe');
});

it('shows a pending request as a placeholder on its slot in the month, week and day ranges', function (string $view): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    acceptPending($therapist, $location, '71 100 001', 'Rana Test', ['date' => '2026-11-18', 'startTime' => '12:30']);
    [$from, $to] = onlineCalendarRanges()[$view];

    $events = Livewire::test(Appointments::class)->instance()->getCalendarEvents($from, $to);

    expect($events)->toHaveCount(1)
        ->and($events[0]['title'])->toBe('Rana Test (request)')
        ->and($events[0]['start'])->toBe('2026-11-18T12:30:00')
        ->and($events[0]['end'])->toBe('2026-11-18T13:30:00')
        ->and($events[0]['classNames'])->toContain('appt-fc-event--pending')
        ->and($events[0]['editable'])->toBeFalse()
        ->and($events[0]['startEditable'])->toBeFalse()
        ->and($events[0]['durationEditable'])->toBeFalse()
        ->and($events[0]['extendedProps']['pending_request'])->toBeTrue();
})->with(['month', 'week', 'day']);

/*
| 18 November (dev request 9): a new patient asked for Wed 18 Nov 12:30, 45 minutes, at 19:54:21 on 31 Oct,
| and the therapist accepted it 38 seconds later. The feed always had the placeholder; the open calendar never
| asked for it again, because it only refetched when the sheet's 60 second poll saw the waiting COUNT change.
| Now the poll compares the ids (and runs every booking.sheet_poll_seconds), and a tab shown again checks at once.
*/
it('reproduces 18 November: a request sent while the calendar is open is fetched again and drawn on its slot', function (): void {
    [$therapist, [$location]] = acceptSetUp(['new_duration_min' => 45], capacities: [3]);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 10, 31)->setTime(19, 54, 0));

    // The therapist has the Appointments page open: the sheet has drawn once, nothing waits yet.
    $sheet = Livewire::test(BookingRequestsSheet::class);
    $sheet->call('$refresh')->assertNotDispatched('appointments-updated');

    $this->travelTo(now()->setTimezone('Asia/Beirut')->setTime(19, 54, 21));
    $request = acceptPending($therapist, $location, '71 100 009', 'Owner Test', ['date' => '2026-11-18', 'startTime' => '12:30']);

    expect($request->duration_min)->toBe(45)
        ->and($request->expires_at->toDateTimeString())->toBe('2026-11-01 19:54:21');

    // The next check (poll or the tab shown again) tells the calendar to fetch again...
    $sheet->call('$refresh')->assertDispatched('appointments-updated');

    // ...and the feed has the placeholder in each view the therapist may be on.
    foreach (onlineCalendarRanges() as $view => [$from, $to]) {
        $events = Livewire::test(Appointments::class)->instance()->getCalendarEvents($from, $to);

        expect($events)->toHaveCount(1, "no placeholder in the {$view} view")
            ->and($events[0]['start'])->toBe('2026-11-18T12:30:00')
            ->and($events[0]['end'])->toBe('2026-11-18T13:15:00')
            ->and($events[0]['extendedProps']['request_id'])->toBe($request->id);
    }
});

it('fetches the calendar again when one request arrives as another runs out, though the count stays the same', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $old = acceptPending($therapist, $location, '71 100 001', 'First Person');

    $sheet = Livewire::test(BookingRequestsSheet::class);
    $sheet->call('$refresh')->assertNotDispatched('appointments-updated');

    $old->update(['expires_at' => now()->subMinute()]);
    acceptPending($therapist, $location, '71 100 002', 'Second Person', ['date' => '2026-11-18', 'startTime' => '12:30']);

    $sheet->call('$refresh')->assertDispatched('appointments-updated');
});

it('polls on the configured interval and checks again when the tab is shown', function (): void {
    acceptSetUp();
    config()->set('booking.sheet_poll_seconds', 25);

    Livewire::test(BookingRequestsSheet::class)
        ->assertSeeHtml('wire:poll.25s')
        ->assertSeeHtml('x-on:visibilitychange.document="document.hidden || $wire.$refresh()"');

    // Never faster than every 10 seconds, whatever the config says.
    config()->set('booking.sheet_poll_seconds', 1);
    Livewire::test(BookingRequestsSheet::class)->assertSeeHtml('wire:poll.10s');
});

it('shows only online booked appointments and the waiting requests under the Online booked filter', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    onlineDirectConfirm($therapist, $location);
    availabilityAppointment($therapist, $location, '2026-11-05', '14:00');
    acceptPending($therapist, $location, '71 100 001', 'Rana Test', ['date' => '2026-11-06', 'startTime' => '11:00']);

    $page = Livewire::test(Appointments::class)->set('sourceFilter', 'online');
    $events = $page->instance()->getCalendarEvents('2026-11-01T00:00:00Z', '2026-11-08T00:00:00Z');

    $appointments = array_values(array_filter($events, fn (array $e): bool => ! ($e['extendedProps']['pending_request'] ?? false)));
    $placeholders = array_values(array_filter($events, fn (array $e): bool => $e['extendedProps']['pending_request'] ?? false));

    expect($appointments)->toHaveCount(1)
        ->and($appointments[0]['extendedProps']['online_booked'])->toBeTrue()
        ->and($appointments[0]['start'])->toBe('2026-11-04T10:00:00')
        // Every request came through the booking link, so the filter keeps the waiting ones.
        ->and($placeholders)->toHaveCount(1);

    // A status filter on top hides the placeholders again: a request has no status of that kind.
    $both = $page->set('statusFilter', 'scheduled')->instance()->getCalendarEvents('2026-11-01T00:00:00Z', '2026-11-08T00:00:00Z');
    expect(collect($both)->filter(fn (array $e): bool => $e['extendedProps']['pending_request'] ?? false))->toBeEmpty()
        ->and(collect($both)->pluck('extendedProps.online_booked')->all())->toBe([true]);

    // Anything but "online" is "all".
    expect(Livewire::test(Appointments::class)->set('sourceFilter', 'nonsense')->get('sourceFilter'))->toBe('all');
});

it('offers the Online booked filter, the legend entry and the calendar labels', function (): void {
    acceptSetUp();

    Livewire::test(Appointments::class)
        ->assertSeeHtml('id="appt-source-filter"')
        ->assertSeeHtml('<option value="online">Online booked</option>')
        ->assertSee('The globe and the teal edge mark it in every view.')
        ->assertSee('Booking request waiting (faded, not an appointment)')
        ->assertSeeHtml('"onlineBooked":"Online booked"');
});

it('keeps another therapist\'s request off the calendar under the Online booked filter', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    [$other] = availabilityScenario();
    BookingRequest::factory()->create(['therapist_id' => $other->id, 'status' => 'pending', 'expires_at' => now()->addHours(5), 'date' => '2026-11-04']);

    expect(Livewire::test(Appointments::class)->set('sourceFilter', 'online')->instance()->getCalendarEvents('2026-11-01T00:00:00Z', '2026-11-08T00:00:00Z'))->toBe([]);
});
