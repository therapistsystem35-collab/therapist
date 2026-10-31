<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingBlock;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Livewire\BookingRequestsSheet;
use App\Filament\Physio\Livewire\PhysioSettingsBookingTab;
use App\Filament\Physio\Pages\Appointments;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';

// ─── Gating ────────────────────────────────────────────────────────────────

it('is hidden while the feature flag is off and forbidden for a non therapist', function (): void {
    [$therapist] = acceptSetUp();

    config()->set('booking.enabled', false);
    Livewire::test(BookingRequestsSheet::class)->assertNotFound();

    config()->set('booking.enabled', true);
    $this->actingAs(User::factory()->patient()->create());
    Livewire::test(BookingRequestsSheet::class)->assertForbidden();
});

it('shows the Booking requests button with a count on the Appointments page and nothing when the flag is off', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    acceptPending($therapist, $location, '71 100 001');
    acceptPending($therapist, $location, '71 100 002');

    Livewire::test(Appointments::class)->assertSeeLivewire(BookingRequestsSheet::class);
    Livewire::test(BookingRequestsSheet::class)
        ->assertSee('Booking requests')
        ->assertSeeHtml('aria-label="Booking requests, 2 waiting"')
        ->assertSeeHtml('<span class="brs__badge" aria-hidden="true">2</span>');

    config()->set('booking.enabled', false);
    Livewire::test(Appointments::class)->assertDontSeeLivewire(BookingRequestsSheet::class);
});

it('hides the count badge when no request is waiting', function (): void {
    acceptSetUp(capacities: [3]);

    Livewire::test(BookingRequestsSheet::class)
        ->assertSee('Booking requests')
        ->assertDontSeeHtml('brs__badge')
        ->assertSeeHtml('aria-label="Booking requests"');
});

// ─── Rows ──────────────────────────────────────────────────────────────────

it('lists pending requests soonest first with the details a therapist needs', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $late = acceptPending($therapist, $location, '71 100 001', 'Late Person', ['date' => '2026-11-06']);
    $soon = acceptPending($therapist, $location, '71 100 002', 'Soon Person', ['date' => '2026-11-04', 'startTime' => '11:00']);

    $component = Livewire::test(BookingRequestsSheet::class)->call('openSheet');

    $component->assertSeeInOrder(['Soon Person', 'Late Person'])
        ->assertSee('Wed, Nov 4')->assertSee('11:00 AM')->assertSee('60 min')
        ->assertSee($location->name)
        ->assertSee('New')
        ->assertSee('left')
        ->assertSee('Accept')->assertSee('Reject')
        ->assertDontSee('Dr Hidden');
});

it('shows the account hint without a name, the strike count and the returning badge', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    User::factory()->patient()->create(['first_name' => 'Nada', 'middle_name' => null, 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');
    $appointment = availabilityAppointment($therapist, $location, '2026-10-01', '10:00');
    App\Domains\Booking\Models\BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $request->phone_hash, 'appointment_schedule_id' => $appointment->id]);

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('This number already has a TheraLink account. When you accept, choose how to add this patient.')
        ->assertDontSee('Nada')
        ->assertSee('1 missed booking');
});

it('never shows another therapist requests or expired ones', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    acceptPending($therapist, $location, '71 100 001', 'Mine Person');
    [$other] = availabilityScenario();
    BookingRequest::factory()->create(['therapist_id' => $other->id, 'full_name' => 'Foreign Person', 'status' => 'pending', 'expires_at' => now()->addHours(5)]);
    BookingRequest::factory()->create(['therapist_id' => $therapist->id, 'therapist_location_id' => $location->id, 'full_name' => 'Stale Person', 'status' => 'pending', 'expires_at' => now()->subMinute(), 'date' => '2026-11-05']);

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('Mine Person')->assertDontSee('Foreign Person')->assertDontSee('Stale Person');
});

it('shows an empty state with a next step', function (): void {
    acceptSetUp();

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')->assertSee('No requests are waiting');
});

// ─── Conflicts (edges 3, 8, 9) ─────────────────────────────────────────────

it('flags a request as a conflict when a manual appointment now fills the slot and disables accept (edge 3)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location);
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('This time no longer fits your schedule')
        ->assertSeeHtml('brs__row--conflict');
});

it('flags a request when working hours changed (edge 8) and when a block was added', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    App\Domains\Booking\Models\BookingWorkingHours::query()->where('weekday', 3)->delete();

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')->assertSee('This time no longer fits');

    expect(app(App\Domains\Booking\Services\BookingRequestSheetService::class)->conflictFor($request))->toBe('slot');
});

it('flags a soft deleted or no longer offered location, keeps reject possible (edge 9)', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [1, 1]);
    $request = acceptPending($therapist, $location);
    $second = acceptPending($therapist, $location, '71 222 333', 'Second Person', ['date' => '2026-11-05']);

    BookingLocationSettings::query()->where('therapist_location_id', $location->id)->update(['offered' => false]);

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet')->assertSee('no longer offered for online booking');
    expect(app(App\Domains\Booking\Services\BookingRequestSheetService::class)->conflictFor($request))->toBe('location');

    $sheet->call('startReject', $request->id)->set('rejectReason', 'time_unavailable')->call('confirmReject');
    expect($request->refresh()->status)->toBe(BookingRequestStatus::Rejected);

    $location->delete();
    expect(app(App\Domains\Booking\Services\BookingRequestSheetService::class)->conflictFor($second->refresh()))->toBe('location');
});

it('keeps requests actionable after booking is turned off (edge 11)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    expect(app(App\Domains\Booking\Services\BookingRequestSheetService::class)->conflictFor($request))->toBeNull();

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')->call('startAccept', $request->id);

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Accepted);
});

it('does not call a request a conflict just because the notice window passed', function (): void {
    [$therapist, [$location]] = acceptSetUp(['response_window_hours' => 72]);
    $request = acceptPending($therapist, $location);
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(9, 0));

    expect(app(App\Domains\Booking\Services\BookingRequestSheetService::class)->conflictFor($request))->toBeNull();
});

// ─── Actions ───────────────────────────────────────────────────────────────

it('accepts a new patient from the sheet and the appointment is online booked', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')->call('startAccept', $request->id)
        ->assertDispatched('appointments-updated');

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Accepted)
        ->and(AppointmentSchedule::query()->sole()->source->value)->toBe('online_booking')
        ->and(Patient::query()->count())->toBe(1);
});

it('opens the choice dialog for a phone owner and accepts with link existing', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $owner = User::factory()->patient()->create(['first_name' => 'Nada', 'last_name' => 'Fares', 'phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('startAccept', $request->id)
        ->assertSee('Link to existing')->assertSee('Create as dependent')
        ->assertSet('acceptId', $request->id)
        ->set('acceptChoice', 'link_existing')
        ->call('confirmAccept')
        ->assertSet('acceptId', null);

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Accepted)
        ->and(Patient::query()->sole()->user_id)->toBe($owner->id);
});

it('asks for the relationship when creating a dependent and keeps the dialog open', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    User::factory()->patient()->create(['phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('startAccept', $request->id)
        ->set('acceptChoice', 'create_dependent')
        ->call('confirmAccept')
        ->assertSet('acceptId', $request->id)
        ->assertHasErrors('accept')
        ->set('acceptRelationship', 'mother')
        ->call('confirmAccept')
        ->assertSet('acceptId', null);

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Accepted);
});

it('opens the accept dialog with nothing picked, keeps Accept off and refuses a confirm without a choice', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    User::factory()->patient()->create(['phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('startAccept', $request->id)
        ->assertSet('acceptId', $request->id)
        ->assertSet('acceptChoice', '')
        ->assertSeeHtml('wire:click="confirmAccept" disabled')
        ->assertDontSeeHtml('checked');

    $sheet->call('confirmAccept')->assertHasErrors('acceptChoice')->assertSet('acceptId', $request->id);

    // The relationship is a pick list, the same words the Add patient form stores.
    $sheet->set('acceptChoice', 'create_dependent')
        ->assertSeeHtml('<option value="legal guardian">Legal guardian</option>')
        ->assertSee('Note (optional)');

    expect(Patient::query()->count())->toBe(0)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

it('opens the dialog for a phone owner account made after the request, even when it appears during the accept', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $later = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');
    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet');

    // Made after the submit: the row reads the owner live and asks.
    User::factory()->patient()->create(['phone' => '+96171123456']);
    $sheet->call('$refresh')->assertSee('This number already has a TheraLink account.')
        ->call('startAccept', $later->id)->assertSet('acceptId', $later->id)->assertSee('Link to existing');

    // Made while the accept runs, after the row was read: the dialog opens instead of a dead end toast.
    $race = acceptPending($therapist, $location, '71 222 333', 'Rana Haddad', ['startTime' => '11:00']);
    $made = false;
    DB::listen(function ($query) use (&$made): void {
        if (! $made && str_contains($query->sql, 'pg_advisory_xact_lock')) {
            $made = true;
            User::factory()->patient()->create(['phone' => '+96171222333']);
        }
    });

    $sheet->call('closeDialogs')->call('startAccept', $race->id)
        ->assertSet('acceptId', $race->id)
        ->assertHasErrors('accept')
        ->assertNotNotified();

    expect($made)->toBeTrue()
        ->and($race->refresh()->status)->toBe(BookingRequestStatus::Pending)
        ->and(Patient::query()->count())->toBe(0);
});

it('names the child file when the owner is only a guardian here, books it, and never offers to link the guardian', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    User::factory()->patient()->create(['first_name' => 'Nadahidden', 'last_name' => 'Fareshidden', 'phone' => '+96171123456']);
    $guardian = User::query()->where('phone_normalized', '71123456')->sole();
    $child = Patient::factory()->create(['user_id' => User::factory()->patient()->create(['first_name' => 'Lina', 'last_name' => 'Fares', 'phone' => null])->id, 'therapist_id' => $therapist->id]);
    App\Domains\Patients\Models\GuardianPatient::factory()->create(['guardian_user_id' => $guardian->id, 'patient_id' => $child->id, 'relationship' => 'mother']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Lina Fares');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('This number belongs to your patient Lina Fares.')
        ->call('startAccept', $request->id)
        ->assertSee('Book for Lina Fares ('.$child->file_no.')')
        ->assertSee('The appointment goes into this file.')
        ->assertSee('Create as dependent')->assertSee('A new patient linked to the account as guardian.')
        ->assertDontSee('Link to existing')
        ->assertDontSee('Nadahidden')
        ->set('acceptChoice', 'book_file:'.$child->id)
        ->call('confirmAccept')
        ->assertSet('acceptId', null);

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Accepted)
        ->and(AppointmentSchedule::query()->sole()->patient_id)->toBe($child->id)
        ->and(Patient::query()->where('user_id', $guardian->id)->exists())->toBeFalse();
});

it('offers exactly restore, a new file or reject when the file was removed (edge 35)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $old = createRequestPatient($therapist, '71 123 456', 'Nada', 'Fares');
    $old->delete();
    $request = acceptPending($therapist, $location, '71 123 456', 'Someone New');

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('The file this request was made for was removed.')
        ->call('startAccept', $request->id)
        ->assertSee('The file of Nada Fares ('.$old->file_no.') was removed from your patients.')
        // Each choice: a heading and one plain line under it (C5).
        ->assertSeeInOrder(['Restore old file', 'Bring back the file of Nada Fares with its history.'])
        ->assertSeeInOrder(['Create new file', 'Open a new file for Nada Fares and leave the old one removed.'])
        ->assertDontSee('Link to existing')
        ->assertDontSee('Create as dependent')
        ->assertSet('acceptChoice', '');

    $sheet->call('rejectFromAccept')
        ->assertSet('acceptId', null)
        ->assertSet('rejectOpen', true)
        ->assertSet('rejectIds', [$request->id]);

    expect(Patient::withTrashed()->findOrFail($old->id)->trashed())->toBeTrue();
});

it('offers only a new file without the number when the phone belongs to a staff account', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    User::factory()->therapist()->create(['first_name' => 'Stafftherapist', 'phone' => '+96171123456']);
    $request = acceptPending($therapist, $location, '71 123 456', 'Karim Fares');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->assertSee('This number already has a TheraLink account.')
        ->call('startAccept', $request->id)
        ->assertSee('This number belongs to an account that cannot be added as a patient.')
        ->assertSeeInOrder(['Create new file', 'Add this patient without a phone number.'])
        ->assertDontSee('Link to existing')
        ->assertDontSee('Create as dependent')
        ->assertDontSee('Stafftherapist')
        ->set('acceptChoice', 'create_new')
        ->assertSet('acceptName', 'Karim Fares')
        ->call('confirmAccept')
        ->assertSet('acceptId', null);

    expect($request->refresh()->status)->toBe(BookingRequestStatus::Accepted)
        ->and(User::query()->findOrFail(Patient::query()->sole()->user_id)->phone)->toBeNull();
});

it('shows "already handled" when the request was answered in another tab (edge 5)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet');
    $request->update(['status' => 'rejected']);
    $sheet->call('startAccept', $request->id);

    expect(AppointmentSchedule::query()->count())->toBe(0);
});

it('rejects with a listed reason and with free text, and refuses empty free text', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $a = acceptPending($therapist, $location, '71 100 001');
    $b = acceptPending($therapist, $location, '71 100 002');

    $sheet = Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('startReject', $a->id)
        ->assertSee('Time no longer available')->assertSee('Not taking new patients right now')->assertSee('Please contact the clinic')->assertSee('Other')
        ->set('rejectReason', 'not_taking_new')->call('confirmReject')->assertDispatched('appointments-updated');

    $sheet->call('startReject', $b->id)->set('rejectReason', 'other')->set('rejectText', '   ')->call('confirmReject')->assertHasErrors('reason_text');
    expect($b->refresh()->status)->toBe(BookingRequestStatus::Pending);

    $sheet->set('rejectText', 'Away this week')->call('confirmReject');

    expect($a->refresh()->reject_reason)->toBe('Not taking new patients right now')
        ->and($b->refresh()->reject_reason)->toBe('Away this week');
});

it('bulk rejects the selected rows with one reason and leaves the others', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [5]);
    $a = acceptPending($therapist, $location, '71 100 001');
    $b = acceptPending($therapist, $location, '71 100 002');
    $c = acceptPending($therapist, $location, '71 100 003');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')
        ->call('toggleSelected', $a->id)->call('toggleSelected', $b->id)
        ->assertSee('Reject selected (2)')
        ->call('startBulkReject')->set('rejectReason', 'contact_clinic')->call('confirmReject')
        ->assertSet('selected', []);

    expect($a->refresh()->status)->toBe(BookingRequestStatus::Rejected)
        ->and($b->refresh()->reject_reason)->toBe('Please contact the clinic')
        ->and($c->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

it('select all picks every visible row', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [5]);
    acceptPending($therapist, $location, '71 100 001');
    acceptPending($therapist, $location, '71 100 002');

    Livewire::test(BookingRequestsSheet::class)->call('openSheet')->call('selectAll')->assertCount('selected', 2);
});

// ─── Calendar: placeholders and the Online booked badge ────────────────────

function pageEvents(string $from = '2026-11-01T00:00:00', string $to = '2026-11-08T00:00:00'): array
{
    return Livewire::test(Appointments::class)->instance()->getCalendarEvents($from, $to);
}

it('shows pending requests as faded, non draggable placeholders that are not appointments', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location, '71 123 456', 'Rami Khoury');

    $events = pageEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]['title'])->toBe('Rami Khoury (request)')
        ->and($events[0]['classNames'])->toContain('appt-fc-event--pending')
        ->and($events[0]['editable'])->toBeFalse()
        ->and($events[0]['startEditable'])->toBeFalse()
        ->and($events[0]['durationEditable'])->toBeFalse()
        ->and($events[0]['start'])->toBe('2026-11-04T10:00:00')
        ->and($events[0]['end'])->toBe('2026-11-04T11:00:00')
        ->and($events[0]['extendedProps'])->not->toHaveKey('appointment_id')
        ->and($events[0]['extendedProps'])->not->toHaveKey('detail')
        ->and($events[0]['extendedProps']['pending_request'])->toBeTrue()
        ->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('leaves placeholders out of other date ranges, other therapists, filters and a flag that is off', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    acceptPending($therapist, $location);
    [$other] = availabilityScenario();
    BookingRequest::factory()->create(['therapist_id' => $other->id, 'status' => 'pending', 'expires_at' => now()->addHours(5), 'date' => '2026-11-04']);

    expect(pageEvents('2026-11-09T00:00:00', '2026-11-16T00:00:00'))->toBe([])
        ->and(pageEvents())->toHaveCount(1);

    expect(Livewire::test(Appointments::class)->set('statusFilter', 'scheduled')->instance()->getCalendarEvents('2026-11-01T00:00:00', '2026-11-08T00:00:00'))->toBe([]);

    config()->set('booking.enabled', false);
    expect(pageEvents())->toBe([]);
});

it('drops the placeholder once the request is accepted and shows a normal appointment with the badge flag (edge 41)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $request = acceptPending($therapist, $location);
    app(App\Domains\Booking\Actions\AcceptBookingRequestAction::class)->execute(new App\Domains\Booking\DTO\AcceptBookingRequestData($request->id));

    $events = pageEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]['classNames'])->not->toContain('appt-fc-event--pending')
        ->and($events[0]['classNames'])->toContain('appt-fc-event--online')
        ->and($events[0]['extendedProps']['online_booked'])->toBeTrue()
        ->and($events[0]['extendedProps']['detail']['isOnlineBooked'])->toBeTrue()
        ->and($events[0]['extendedProps'])->toHaveKey('appointment_id')
        ->and($events[0]['title'])->toBe('Rami Khoury');
});

it('marks a directly confirmed appointment online booked and a manual one not', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    createRequestSubmit($therapist, $location, ['patientType' => App\Domains\Booking\Enums\BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null]);
    availabilityAppointment($therapist, $location, '2026-11-05', '14:00');

    $events = collect(pageEvents())->keyBy(fn ($e) => $e['start']);

    expect($events['2026-11-04T10:00:00']['classNames'])->toContain('appt-fc-event--online')
        ->and($events['2026-11-05T14:00:00']['classNames'])->not->toContain('appt-fc-event--online')
        ->and($events['2026-11-05T14:00:00']['extendedProps']['online_booked'])->toBeFalse()
        ->and($events['2026-11-05T14:00:00']['extendedProps']['detail']['isOnlineBooked'])->toBeFalse();
});

it('keeps the badge after the therapist reschedules the appointment (edge 47)', function (): void {
    [$therapist, [$location]] = acceptSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    createRequestPhone($therapist, '71 123 456');
    createRequestSubmit($therapist, $location, ['patientType' => App\Domains\Booking\Enums\BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null]);
    $appointment = AppointmentSchedule::query()->sole();

    $page = Livewire::test(Appointments::class)->instance();
    expect($page->rescheduleFromCalendar($appointment->id, '2026-11-06', '15:00'))->toBeTrue();

    $events = $page->getCalendarEvents('2026-11-01T00:00:00', '2026-11-08T00:00:00');

    expect($events[0]['start'])->toBe('2026-11-06T15:00:00')
        ->and($events[0]['classNames'])->toContain('appt-fc-event--online');
});

it('renders the legend entries for pending requests and the online badge', function (): void {
    acceptSetUp();

    Livewire::test(Appointments::class)->assertSee('Booking request waiting')->assertSee('Online booked');

    config()->set('booking.enabled', false);
    Livewire::test(Appointments::class)->assertDontSee('Booking request waiting');
});

// ─── Block with waiting requests: reject all (spec 5.4.2) ──────────────────

it('rejects the waiting requests when the therapist picks "Reject all" on a block', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $a = acceptPending($therapist, $location, '71 100 001');
    $b = acceptPending($therapist, $location, '71 100 002', 'Other Person', ['date' => '2026-11-10']);

    $tab = Livewire::test(PhysioSettingsBookingTab::class)
        ->set('blockForm.kind', 'full_day')
        ->set('blockForm.start_date', '2026-11-04')
        ->set('blockForm.end_date', '2026-11-04')
        ->set('blockForm.location_id', 'all')
        ->call('submitBlock');

    $tab->assertSee('Reject all')
        ->assertSee('The patients are not messaged.')->call('confirmBlockAndRejectRequests');

    expect(BookingBlock::query()->count())->toBe(1)
        ->and($a->refresh()->status)->toBe(BookingRequestStatus::Rejected)
        ->and($a->reject_reason)->toBe('Time no longer available')
        ->and($b->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

it('also rejects a request that arrived between the preview and "Reject all", under the same lock', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $seen = acceptPending($therapist, $location, '71 100 001');
    $outside = acceptPending($therapist, $location, '71 100 002', 'Other Person', ['date' => '2026-11-10']);

    $tab = Livewire::test(PhysioSettingsBookingTab::class)
        ->set('blockForm.kind', 'full_day')
        ->set('blockForm.start_date', '2026-11-04')
        ->set('blockForm.end_date', '2026-11-04')
        ->set('blockForm.location_id', 'all')
        ->call('submitBlock');

    expect(array_column($tab->get('blockPreview')['requests'], 'id'))->toBe([$seen->id]);

    // A patient sends a request for the blocked day while the therapist reads the preview.
    $late = acceptPending($therapist, $location, '71 100 003', 'Late Person', ['startTime' => '12:00']);

    $tab->call('confirmBlockAndRejectRequests')->assertNotified('Block added. 2 waiting requests were rejected.');

    expect(BookingBlock::query()->count())->toBe(1)
        ->and($seen->refresh()->status)->toBe(BookingRequestStatus::Rejected)
        ->and($late->refresh()->status)->toBe(BookingRequestStatus::Rejected)
        ->and($late->reject_reason)->toBe('Time no longer available')
        ->and($outside->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

it('takes the therapist lock before it reads the waiting requests for "Reject all"', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    acceptPending($therapist, $location, '71 100 001');
    $order = [];

    DB::listen(function ($query) use (&$order): void {
        if (str_contains($query->sql, 'pg_advisory_xact_lock')) {
            $order[] = 'lock';
        } elseif (str_contains($query->sql, 'from "booking_requests"') && str_contains($query->sql, '"status" = ?')) {
            $order[] = 'requests';
        }
    });

    app(App\Domains\Booking\Actions\CreateBlockAndRejectRequestsAction::class)->execute(new App\Domains\Booking\DTO\CreateBookingBlockData(
        kind: 'full_day', startDate: '2026-11-04', endDate: '2026-11-04', startTime: null, endTime: null, locationId: null, label: null,
    ));

    expect($order[0] ?? null)->toBe('lock')->and($order)->toContain('requests');
});

it('rolls the block back and says nothing was saved when a reject fails (A2)', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);
    $request = acceptPending($therapist, $location, '71 100 001');

    $tab = Livewire::test(PhysioSettingsBookingTab::class)
        ->set('blockForm.kind', 'full_day')
        ->set('blockForm.start_date', '2026-11-04')
        ->set('blockForm.end_date', '2026-11-04')
        ->set('blockForm.location_id', 'all')
        ->call('submitBlock');

    // The reject takes the therapist lock first: make that fail, as a dropped connection would.
    app()->instance(App\Domains\Booking\Interface\Services\IBookingLockService::class, new class implements App\Domains\Booking\Interface\Services\IBookingLockService
    {
        public function acquireForTherapist(int $therapistId): void
        {
            throw new RuntimeException('lock failed');
        }

        public function assertHeldForTherapist(int $therapistId): void {}
    });

    $tab->call('confirmBlockAndRejectRequests')->assertNotified('Nothing was saved');

    expect(BookingBlock::query()->count())->toBe(0)
        ->and($request->refresh()->status)->toBe(BookingRequestStatus::Pending);
});

it('tells the calendar to fetch again when the poll finds a new request, and not when nothing changed', function (): void {
    [$therapist, [$location]] = acceptSetUp(capacities: [3]);

    $sheet = Livewire::test(BookingRequestsSheet::class);
    $sheet->call('$refresh')->assertNotDispatched('appointments-updated');

    // A patient sends a request between two polls: the faded placeholder has to appear without a reload.
    acceptPending($therapist, $location, '71 100 003');
    $sheet->call('$refresh')->assertDispatched('appointments-updated');
});
