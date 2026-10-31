<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Events\AppointmentPatientChanged;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\IBookingRequestRepository;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingPortalService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/AppointmentEditTestHelpers.php';

/*
|--------------------------------------------------------------------------
| The appointment is the single source of truth (A6, A7)
|--------------------------------------------------------------------------
|
| After a confirm or an accept the request is only the intake record. The manage page, the calendar
| file and link, and the portal list read the appointment's date, time, length and place, and the
| limits and strikes follow the appointment's current patient.
|
*/

/**
 * A returning patient confirmed directly on Wed 4 Nov 10:00 for 45 minutes.
 *
 * @return array{0: string, 1: AppointmentSchedule, 2: BookingRequest, 3: Patient}
 */
function truthConfirmed(User $therapist, TherapistLocation $location, string $phone = '71 123 456'): array
{
    $patient = createRequestPatient($therapist, $phone);
    createRequestPhone($therapist, $phone);
    $result = createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null]);
    expect($result->status)->toBe(R::CONFIRMED);

    return [$result->plainToken, AppointmentSchedule::query()->findOrFail($result->appointmentId), $result->request, $patient];
}

function truthIcs(string $token): string
{
    return (string) test()->get("/booking/{$token}/calendar/ics")->assertOk()->getContent();
}

function truthSequence(string $ics): int
{
    preg_match('/^SEQUENCE:(\d+)\r$/m', $ics, $m);

    return (int) ($m[1] ?? -1);
}

function truthUpcoming(User $therapist, string $rawPhone): int
{
    $hash = app(BookingPhoneService::class)->parse($rawPhone)->hash;

    return app(IBookingRequestRepository::class)->countUpcomingOnlineForPhone((int) $therapist->id, $hash, CarbonImmutable::now()->setTimezone('Asia/Beirut'));
}

// ─── A6: reschedule, location, length ──────────────────────────────────────

it('shows a rescheduled appointment on the manage page, the calendar file and the Google link, with a higher SEQUENCE', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = truthConfirmed($therapist, $location);
    $before = truthIcs($token);

    $this->travel(10)->minutes();
    bookingEditAppointment($therapist, $appointment, ['date' => '2026-11-06', 'time' => '14:30:00']);

    $this->get("/booking/{$token}")->assertOk()
        ->assertSee('Friday 6 November 2026')->assertSee('2:30 PM')
        ->assertDontSee('Wednesday 4 November 2026')->assertDontSee('10:00 AM');

    $after = truthIcs($token);
    expect($after)->toContain('DTSTART:20261106T123000Z')->toContain('DTEND:20261106T131500Z')
        ->and(truthSequence($before))->toBe(0)
        ->and(truthSequence($after))->toBeGreaterThan(truthSequence($before))
        // The same entry: calendars replace it instead of adding a second one.
        ->and(preg_match('/^UID:(.*)$/m', $before, $a))->toBe(1)
        ->and($after)->toContain(trim($a[0]));

    expect($this->get("/booking/{$token}/calendar/google")->headers->get('Location'))->toContain('dates=20261106T123000Z%2F20261106T131500Z');

    // The request keeps what was asked for: it is only the intake.
    expect(BookingRequest::query()->sole()->date->toDateString())->toBe('2026-11-04');
});

it('shows a new location with its address, directions and clinic phone, and puts it in the calendar file', function (): void {
    [$therapist, [$a, $b]] = createRequestSetUp(capacities: [1, 1]);
    $a->update(['name' => 'Hamra Clinic', 'address' => 'Hamra Street 5', 'phone' => '+9611111111']);
    $b->update(['name' => 'Jounieh Clinic', 'address' => 'Main Road 9', 'maps_url' => 'https://maps.example/jounieh', 'phone' => '+9619222222']);
    [$token, $appointment] = truthConfirmed($therapist, $a);

    $this->travel(1)->minutes();
    bookingEditAppointment($therapist, $appointment, ['therapistLocationId' => $b->id]);

    $this->get("/booking/{$token}")->assertOk()
        ->assertSee('Jounieh Clinic')->assertSee('Main Road 9')->assertSee('https://maps.example/jounieh', false)
        ->assertSee('tel:+9619222222', false)->assertDontSee('tel:+9611111111', false)
        ->assertDontSee('Hamra Clinic')->assertDontSee('Hamra Street 5');

    expect(truthIcs($token))->toContain('LOCATION:Jounieh Clinic\, Main Road 9')->not->toContain('Hamra');
});

it('shows a new length on the manage page and ends the calendar entry with it', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = truthConfirmed($therapist, $location);

    $this->travel(1)->minutes();
    bookingEditAppointment($therapist, $appointment, ['duration' => 90]);

    $this->get("/booking/{$token}")->assertOk()->assertSee('90 min')->assertDontSee('45 min');
    expect(truthIcs($token))->toContain('DTSTART:20261104T080000Z')->toContain('DTEND:20261104T093000Z');
});

it('lists the rescheduled date, time and place in the portal "Your bookings"', function (): void {
    [$therapist, [$a, $b]] = createRequestSetUp(capacities: [1, 1]);
    $b->update(['name' => 'Jounieh Clinic']);
    [, $appointment, , $patient] = truthConfirmed($therapist, $a);
    bookingEditAppointment($therapist, $appointment, ['date' => '2026-11-06', 'time' => '14:30:00', 'therapistLocationId' => $b->id]);

    $rows = app(BookingPortalService::class)->requestsFor($patient->user);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['view']->date?->toDateString())->toBe('2026-11-06')
        ->and($rows[0]['view']->time)->toBe('14:30')
        ->and($rows[0]['view']->location?->name)->toBe('Jounieh Clinic');

    $this->actingAs($patient->user);
    Livewire\Livewire::test(App\Filament\Patient\Pages\BookAppointment::class)
        ->assertSee('Your bookings')->assertSee('Fri 6 Nov 2026, 2:30 PM')->assertSee('Jounieh Clinic')->assertDontSee('Wed 4 Nov 2026');
});

it('cannot move an appointment to another therapist: the update path strips therapist_id', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = truthConfirmed($therapist, $location);
    [$other] = availabilityScenario();

    app(AppointmentRepository::class)->update((int) $appointment->id, ['therapist_id' => $other->id]);

    expect($appointment->refresh()->therapist_id)->toBe($therapist->id);
    $this->get("/booking/{$token}")->assertSee($therapist->fullName());
});

// ─── A7: the clinic moves the appointment to another patient ───────────────

it('fires AppointmentPatientChanged after a patient change only, not after a time change with the same patient', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [, $appointment, , $patient] = truthConfirmed($therapist, $location);
    $other = createRequestPatient($therapist, '71 999 888', 'Other', 'Person');
    Event::fake([AppointmentPatientChanged::class]);

    // The edit modal always sends the patient: the same one is no change.
    bookingEditAppointment($therapist, $appointment, ['time' => '11:00:00']);
    Event::assertNotDispatched(AppointmentPatientChanged::class);

    bookingEditAppointment($therapist, $appointment, ['patientId' => $other->id]);
    Event::assertDispatched(AppointmentPatientChanged::class, fn (AppointmentPatientChanged $e): bool => $e->appointmentId === $appointment->id
        && $e->therapistId === $therapist->id && $e->fromPatientId === $patient->id && $e->toPatientId === $other->id);
});

it('turns the requester link view only, without details, cancel or calendar, once the appointment belongs to another patient', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = truthConfirmed($therapist, $location);
    $other = createRequestPatient($therapist, '71 999 888', 'Other', 'Person');

    bookingEditAppointment($therapist, $appointment, ['patientId' => $other->id, 'date' => '2026-11-06']);

    $this->get("/booking/{$token}")->assertOk()
        ->assertSee('Please contact the clinic')
        ->assertSee('The clinic has changed this booking. Please contact the clinic for the details.')
        ->assertSee($location->phone)
        ->assertDontSee('Friday 6 November 2026')->assertDontSee('Wednesday 4 November 2026')->assertDontSee($other->user->fullName())
        ->assertDontSee('Cancel appointment')->assertDontSee('Add to Google Calendar')->assertDontSee('Add to calendar (.ics)');

    $this->get("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");
    $this->get("/booking/{$token}/calendar/ics")->assertRedirect("/booking/{$token}");
    $this->post("/booking/{$token}/cancel/appointment")->assertRedirect("/booking/{$token}");

    expect($appointment->refresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and(AuditLog::query()->where('action', 'appointment.cancelled_by_patient')->count())->toBe(0);
    $this->get("/booking/{$token}")->assertSee('This can no longer be cancelled here.');
});

it('moves the upcoming count to the new patient phone and audits the change without any phone', function (): void {
    [$therapist, [$location]] = createRequestSetUp(['max_upcoming_per_phone' => 1], [2]);
    [, $appointment, $request, $patient] = truthConfirmed($therapist, $location);
    $other = createRequestPatient($therapist, '71 999 888', 'Other', 'Person');

    expect(truthUpcoming($therapist, '71 123 456'))->toBe(1)->and(truthUpcoming($therapist, '71 999 888'))->toBe(0);

    bookingEditAppointment($therapist, $appointment, ['patientId' => $other->id]);

    $request->refresh();
    $newHash = app(BookingPhoneService::class)->parse('71 999 888')->hash;
    $log = AuditLog::query()->where('action', 'booking_request.holder_changed')->sole();

    expect(truthUpcoming($therapist, '71 123 456'))->toBe(0)
        ->and(truthUpcoming($therapist, '71 999 888'))->toBe(1)
        ->and($request->holder_phone_hash)->toBe($newHash)
        ->and($request->holder_changed_at)->not->toBeNull()
        // The intake record keeps who asked.
        ->and($request->phone_hash)->toBe(app(BookingPhoneService::class)->parse('71 123 456')->hash)
        ->and($log->actor_type)->toBe(AuditActorType::Therapist)
        ->and($log->user_id)->toBe($therapist->id)
        ->and($log->entity_id)->toBe($request->id)
        ->and($log->new_values)->toMatchArray(['appointment_schedule_id' => $appointment->id, 'patient_id' => $other->id, 'holder' => 'other_phone'])
        ->and(json_encode([$log->old_values, $log->new_values]))->not->toContain($newHash)->not->toContain($request->phone_hash)->not->toContain('961');

    // At a limit of one, the requester can book again; the new patient has the place now.
    createRequestPhone($therapist, '71 123 456');
    expect(createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $patient->file_no, 'fullName' => null, 'date' => '2026-11-05'])->status)->toBe(R::CONFIRMED);
    createRequestPhone($therapist, '71 999 888');
    expect(createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $other->file_no, 'fullName' => null, 'date' => '2026-11-05', 'startTime' => '12:00'])->status)->toBe(R::UPCOMING_LIMIT);
});

it('keys the strike by the new patient phone when the appointment is missed after the change', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    [, $appointment] = truthConfirmed($therapist, $location);
    $other = createRequestPatient($therapist, '71 999 888', 'Other', 'Person');
    bookingEditAppointment($therapist, $appointment, ['patientId' => $other->id]);

    $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00', 'Asia/Beirut'));
    app(AppointmentService::class)->markNoShow($appointment->id, $therapist->id);

    expect(BookingStrike::query()->sole()->phone_hash)->toBe(app(BookingPhoneService::class)->parse('71 999 888')->hash);
});

it('moves an existing strike to the new patient phone when the patient changes after the no-show', function (): void {
    [$therapist, [$location]] = acceptSetUp(['strike_limit' => 3]);
    [, $appointment] = truthConfirmed($therapist, $location);
    $other = createRequestPatient($therapist, '71 999 888', 'Other', 'Person');

    $this->travelTo(CarbonImmutable::parse('2026-11-04 12:00', 'Asia/Beirut'));
    app(AppointmentService::class)->markNoShow($appointment->id, $therapist->id);
    expect(BookingStrike::query()->sole()->phone_hash)->toBe(app(BookingPhoneService::class)->parse('71 123 456')->hash);

    bookingEditAppointment($therapist, $appointment, ['patientId' => $other->id]);

    expect(BookingStrike::query()->sole()->phone_hash)->toBe(app(BookingPhoneService::class)->parse('71 999 888')->hash)
        ->and($appointment->refresh()->status)->toBe(AppointmentStatus::Missed)
        ->and(AuditLog::query()->where('action', 'booking_strike.removed')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'booking_strike.added')->count())->toBe(2);
});

it('keeps the link working when the appointment moves to a child file of the same phone', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment, $request, $parent] = truthConfirmed($therapist, $location);
    $child = createRequestDependent($therapist, $parent);

    bookingEditAppointment($therapist, $appointment, ['patientId' => $child->id]);

    $this->get("/booking/{$token}")->assertOk()->assertSee('Confirmed')->assertSee('Cancel appointment')->assertSee('Add to Google Calendar');
    expect($request->refresh()->holder_phone_hash)->toBe($request->phone_hash)
        ->and(truthUpcoming($therapist, '71 123 456'))->toBe(1)
        ->and(AuditLog::query()->where('action', 'booking_request.holder_changed')->sole()->new_values['holder'])->toBe('same_phone');
});

it('keys a dependent of another family by the active guardian phone', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = truthConfirmed($therapist, $location);
    $guardian = createRequestPatient($therapist, '71 555 444', 'Maya', 'Haddad');
    $child = createRequestDependent($therapist, $guardian, 'Jad', 'Haddad');

    bookingEditAppointment($therapist, $appointment, ['patientId' => $child->id]);

    expect(truthUpcoming($therapist, '71 555 444'))->toBe(1)->and(truthUpcoming($therapist, '71 123 456'))->toBe(0);
    $this->get("/booking/{$token}")->assertSee('Please contact the clinic')->assertDontSee('Cancel appointment');
});

it('counts a guest booking for nobody and shows the requester the view only page', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment, $request] = truthConfirmed($therapist, $location);

    bookingEditAppointment($therapist, $appointment, ['patientId' => null, 'guestPatientName' => 'Walk in guest']);

    expect($request->refresh()->holder_changed_at)->not->toBeNull()
        ->and($request->holder_phone_hash)->toBeNull()
        ->and(truthUpcoming($therapist, '71 123 456'))->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking_request.holder_changed')->sole()->new_values['holder'])->toBe('no_phone');
    $this->get("/booking/{$token}")->assertSee('Please contact the clinic')->assertDontSee('Walk in guest');
});

it('gives the link and the count back to the requester when the appointment moves back to them', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment, $request, $patient] = truthConfirmed($therapist, $location);
    $other = createRequestPatient($therapist, '71 999 888', 'Other', 'Person');

    bookingEditAppointment($therapist, $appointment, ['patientId' => $other->id]);
    bookingEditAppointment($therapist, $appointment, ['patientId' => $patient->id]);

    expect($request->refresh()->holder_changed_at)->toBeNull()
        ->and($request->holder_phone_hash)->toBeNull()
        ->and(truthUpcoming($therapist, '71 123 456'))->toBe(1)
        ->and(truthUpcoming($therapist, '71 999 888'))->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking_request.holder_changed')->count())->toBe(2);
    $this->get("/booking/{$token}")->assertSee('Confirmed')->assertSee('Cancel appointment');
});

it('closes the requester link even when the holder sync never ran, from the appointment itself', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    [$token, $appointment] = truthConfirmed($therapist, $location);
    $other = createRequestPatient($therapist, '71 999 888', 'Other', 'Person');

    // A change written before this code existed, or whose listener failed: nothing on the request.
    Illuminate\Support\Facades\DB::table('appointment_schedules')->where('id', $appointment->id)->update(['patient_id' => $other->id]);

    $this->get("/booking/{$token}")->assertSee('Please contact the clinic')->assertDontSee('Cancel appointment');
});

it('ignores a patient change on a manual appointment', function (): void {
    [$therapist, [$location]] = createRequestSetUp();
    $patient = createRequestPatient($therapist, '71 123 456');
    $other = createRequestPatient($therapist, '71 999 888', 'Other', 'Person');
    $manual = AppointmentSchedule::factory()->create(['therapist_id' => $therapist->id, 'patient_id' => $patient->id, 'therapist_location_id' => $location->id, 'date' => '2026-11-05', 'time' => '09:00:00', 'duration' => 45, 'status' => 'scheduled', 'location_type' => 'clinic']);

    bookingEditAppointment($therapist, $manual, ['patientId' => $other->id]);

    expect($manual->refresh()->patient_id)->toBe($other->id)
        ->and(AuditLog::query()->where('action', 'booking_request.holder_changed')->count())->toBe(0);
});
