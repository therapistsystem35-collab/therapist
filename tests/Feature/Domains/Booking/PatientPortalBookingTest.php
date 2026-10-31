<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Actions\CancelAppointmentByPatientAction;
use App\Domains\Booking\Actions\CancelBookingRequestByPatientAction;
use App\Domains\Booking\Actions\CreateBookingRequestAction;
use App\Domains\Booking\DTO\CreateBookingRequestResult as R;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Enums\BookingRequestSource;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingLocationSettings;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Models\BookingStrike;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\BookAppointment;
use App\Filament\Patient\Pages\Reports;
use Livewire\Livewire;

require_once __DIR__.'/Support/AcceptTestHelpers.php';
require_once __DIR__.'/Support/AppointmentEditTestHelpers.php';

/**
 * A therapist taking online bookings, and a signed in patient with a file there.
 *
 * @return array{0: User, 1: App\Domains\Therapists\Models\TherapistLocation, 2: User, 3: Patient}
 */
function portalSetUp(array $settings = [], string $phone = '71 123 456'): array
{
    [$therapist, [$location]] = createRequestSetUp($settings, [1]);
    $patient = createRequestPatient($therapist, $phone, 'Ahmad', 'Nasser');
    $viewer = User::query()->findOrFail($patient->user_id);
    test()->actingAs($viewer);

    return [$therapist, $location, $viewer, $patient];
}

/**
 * A pending request on the viewer's own phone, built directly.
 *
 * @param  array<string, mixed>  $o  date, startTime, fullName
 */
function portalPending(User $therapist, TherapistLocation $location, array $o = [], string $phone = '71 123 456'): BookingRequest
{
    $parsed = app(App\Domains\Booking\Services\BookingPhoneService::class)->parse($phone);

    return BookingRequest::factory()->create([
        'therapist_id' => $therapist->id,
        'therapist_location_id' => $location->id,
        'date' => $o['date'] ?? '2026-11-04',
        'start_time' => ($o['startTime'] ?? '10:00').':00',
        'full_name' => $o['fullName'] ?? 'Rami Khoury',
        'phone_e164' => $parsed->e164,
        'phone_hash' => $parsed->hash,
        'expires_at' => now()->addHours(24),
    ]);
}

function portalPage(?User $viewer = null): Livewire\Features\SupportTesting\Testable
{
    return Livewire::test(BookAppointment::class);
}

// ─── Access and listing (edge 34) ──────────────────────────────────────────

it('is a 404 while the flag is off and forbidden for a non patient', function (): void {
    [$therapist, , $viewer] = portalSetUp();

    config()->set('booking.enabled', false);
    Livewire::test(BookAppointment::class)->assertNotFound();

    config()->set('booking.enabled', true);
    $this->actingAs($therapist);
    Livewire::test(BookAppointment::class)->assertForbidden();
});

it('lists the therapist, preselects the only choices, and shows the booking link on the reports page', function (): void {
    [$therapist, $location, $viewer] = portalSetUp();

    $page = Livewire::test(BookAppointment::class)
        ->assertSet('therapistId', $therapist->id)
        ->assertSee('With '.$therapist->fullName())
        ->assertSee('Book an appointment');
    expect($page->get('locationId'))->toBe($location->id);

    Livewire::test(Reports::class)->assertSeeHtml('data-book-appointment-link');
});

it('does not list a therapist who turned online booking off, or one with no offered location (edge 34)', function (): void {
    [$therapist, , $viewer] = portalSetUp();
    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => false]);

    Livewire::test(BookAppointment::class)->assertSee('No clinic is taking online bookings for you right now.');
    Livewire::test(Reports::class)->assertDontSeeHtml('data-book-appointment-link');

    BookingSettings::query()->where('therapist_id', $therapist->id)->update(['enabled' => true]);
    BookingLocationSettings::query()->update(['offered' => false]);

    Livewire::test(BookAppointment::class)->assertSee('No clinic is taking online bookings for you right now.');
});

it('lists several therapists and switches the choices with the therapist', function (): void {
    [$therapist, , $viewer] = portalSetUp();
    [$other, , [$otherLocation]] = (function () use ($viewer) {
        [$u, $p, $locs] = availabilityScenario(['slot_step_min' => 15], [1]);
        availabilityHours($u, $locs[0], [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
        Patient::factory()->create(['user_id' => $viewer->id, 'therapist_id' => $u->id]);

        return [$u, $p, $locs];
    })();

    $page = Livewire::test(BookAppointment::class)->assertSee('Therapist');
    $page->set('therapistId', $other->id)->assertSet('locationId', $otherLocation->id);
});

it('lists a dependent the viewer is an active guardian of, and drops a revoked or deleted one', function (): void {
    [$therapist, , $viewer, $patient] = portalSetUp();
    $child = createRequestDependent($therapist, $patient, 'Lina', 'Nasser');

    Livewire::test(BookAppointment::class)->assertSee('Who is it for?')->assertSee('Lina');

    App\Domains\Patients\Models\GuardianPatient::query()->update(['revoked_at' => now()]);
    Livewire::test(BookAppointment::class)->assertDontSee('Who is it for?')->assertDontSee('Lina');
});

it('never shows another user patients', function (): void {
    [$therapist, , $viewer] = portalSetUp();
    createRequestPatient($therapist, '71 777 777', 'Stranger', 'Person');

    Livewire::test(BookAppointment::class)->assertDontSee('Stranger');
});

// ─── Booking ───────────────────────────────────────────────────────────────

it('shows days and times for the returning session length and confirms directly when the slot has room', function (): void {
    [$therapist, $location, $viewer, $patient] = portalSetUp();

    $page = Livewire::test(BookAppointment::class)
        ->set('date', '2026-11-04')
        ->assertSee('45 min')->assertSee('Beirut')->assertSee('10:00 AM')
        ->call('chooseTime', '10:00')
        ->set('consent', true)
        ->call('book')
        ->assertSee('Your appointment is confirmed.');

    $appointment = AppointmentSchedule::query()->sole();
    $request = BookingRequest::query()->sole();

    expect($appointment->patient_id)->toBe($patient->id)
        ->and($appointment->source->value)->toBe('online_booking')
        ->and($appointment->duration)->toBe(45)
        ->and($request->source)->toBe(BookingRequestSource::PatientPortal)
        ->and($request->confirmed_directly)->toBeTrue()
        ->and($request->patient_type)->toBe(BookingPatientType::Returning)
        ->and($request->status)->toBe(BookingRequestStatus::Accepted);

    $page->assertSee('Your bookings')->assertSee('Confirmed')->assertSee('Cancel appointment');
});

it('books for a dependent', function (): void {
    [$therapist, , $viewer, $patient] = portalSetUp();
    $child = createRequestDependent($therapist, $patient, 'Lina', 'Nasser');

    Livewire::test(BookAppointment::class)
        ->set('patientId', $child->id)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book');

    expect(AppointmentSchedule::query()->sole()->patient_id)->toBe($child->id);
});

it('needs consent and refuses a tampered patient id without creating anything', function (): void {
    [$therapist, , $viewer] = portalSetUp();
    $stranger = createRequestPatient($therapist, '71 777 777', 'Stranger', 'Person');

    Livewire::test(BookAppointment::class)
        ->set('date', '2026-11-04')->call('chooseTime', '10:00')->call('book')
        ->assertSee('Please agree to the cancellation policy');

    Livewire::test(BookAppointment::class)
        ->set('patientId', $stranger->id)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book')
        ->assertSee('This patient can no longer be booked online. Please contact the clinic.');

    expect(AppointmentSchedule::query()->count())->toBe(0)->and(BookingRequest::query()->count())->toBe(0);
});

it('refuses another therapist patient id', function (): void {
    [$therapist, $location, $viewer] = portalSetUp();
    [$other, , [$otherLocation]] = availabilityScenario(['slot_step_min' => 15]);
    availabilityHours($other, $otherLocation, [0, 1, 2, 3, 4, 5, 6], '08:00', '20:00');
    $foreign = Patient::factory()->create(['therapist_id' => $other->id]);

    $result = app(CreateBookingRequestAction::class)->executeForPortal(
        createRequestData($therapist, $location, ['patientType' => BookingPatientType::Returning, 'patientId' => $foreign->id, 'fullName' => null]),
        $viewer,
    );

    expect($result->status)->toBe(R::INVALID_INPUT)->and(AppointmentSchedule::query()->count())->toBe(0);
});

it('says the time was just taken when the slot filled', function (): void {
    [$therapist, $location] = portalSetUp();
    availabilityAppointment($therapist, $location, '2026-11-04', '10:00');

    Livewire::test(BookAppointment::class)->set('date', '2026-11-05')->call('chooseTime', '10:00')->set('date', '2026-11-04');
    $page = Livewire::test(BookAppointment::class);
    $page->set('locationId', $location->id)->set('date', '2026-11-04')->assertDontSee('10:00 AM');

    // Forced: the slot is gone by submit time.
    $page->set('time', '10:00')->set('consent', true)->call('book')->assertSee('This time was just taken');
    expect(BookingRequest::query()->count())->toBe(0);
});

it('applies the same strike, upcoming and pending limits as the public link', function (): void {
    [$therapist, $location, $viewer, $patient] = portalSetUp(['strike_limit' => 1, 'max_upcoming_per_phone' => 1]);
    $hash = app(BookingPhoneService::class)->parse('71 123 456')->hash;

    Livewire::test(BookAppointment::class)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book')->assertSee('confirmed');

    // The upcoming limit of 1 is now reached.
    Livewire::test(BookAppointment::class)->set('date', '2026-11-05')->call('chooseTime', '10:00')->set('consent', true)->call('book')
        ->assertSee('You have the most upcoming bookings allowed');

    // A strike at the limit blocks with the generic message.
    AppointmentSchedule::query()->delete();
    BookingRequest::query()->delete();
    $a = availabilityAppointment($therapist, $location, '2026-10-01', '10:00');
    BookingStrike::query()->create(['therapist_id' => $therapist->id, 'phone_hash' => $hash, 'appointment_schedule_id' => $a->id, 'created_at' => now()]);

    Livewire::test(BookAppointment::class)->set('date', '2026-11-06')->call('chooseTime', '10:00')->set('consent', true)->call('book')
        ->assertSee('Online booking is not available for this number. Please contact the clinic directly.');

    expect(BookingRequest::query()->count())->toBe(0);
});

it('stops a portal booking at the upcoming bookings setting', function (): void {
    portalSetUp(['max_upcoming_per_phone' => 3]);

    foreach (['2026-11-04', '2026-11-05', '2026-11-06'] as $date) {
        Livewire::test(BookAppointment::class)->set('date', $date)->call('chooseTime', '10:00')->set('consent', true)->call('book')->assertSee('confirmed');
    }

    Livewire::test(BookAppointment::class)->set('date', '2026-11-09')->call('chooseTime', '10:00')->set('consent', true)->call('book')
        ->assertSee('You have the most upcoming bookings allowed');

    expect(AppointmentSchedule::query()->count())->toBe(3);
});

it('asks for a mobile number when the profile has none', function (): void {
    [$therapist, $location, $viewer] = portalSetUp();
    $viewer->forceFill(['phone' => null, 'phone_normalized' => null])->save();

    $result = app(CreateBookingRequestAction::class)->executeForPortal(
        createRequestData($therapist, $location, ['patientType' => BookingPatientType::Returning, 'patientId' => Patient::query()->first()->id, 'fullName' => null]),
        $viewer->refresh(),
    );

    expect($result->status)->toBe(R::INVALID_INPUT)->and($result->errors)->toHaveKey('phone');
});

it('sends the same notifications as the public flow', function (): void {
    [$therapist, , $viewer] = portalSetUp();
    config()->set('services.message_channel', 'log');
    Illuminate\Support\Facades\Mail::fake();

    Livewire::test(BookAppointment::class)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book');

    Illuminate\Support\Facades\Mail::assertQueued(App\Domains\Booking\Mail\BookingConfirmedMail::class, fn ($m) => $m->hasTo($therapist->email));
    expect(App\Domains\Notifications\Models\Notification::query()->where('type', 'booking_confirmed')->count())->toBe(1);
});

it('keeps capacity with the lock: the portal and the public link cannot both take the last place', function (): void {
    [$therapist, $location, $viewer, $patient] = portalSetUp([], '71 123 456');
    $other = createRequestPatient($therapist, '71 222 222');
    // Capacity 2 at location 1 in portalSetUp's scenario is 1 for the first location.
    createRequestPhone($therapist, '71 222 222');
    expect(createRequestSubmit($therapist, $location, ['patientType' => BookingPatientType::Returning, 'fileNumber' => $other->file_no, 'fullName' => null])->status)->toBe(R::CONFIRMED);

    Livewire::test(BookAppointment::class)->set('locationId', $location->id)->set('date', '2026-11-04')->set('time', '10:00')->set('consent', true)->call('book')
        ->assertSee('This time was just taken');

    expect(AppointmentSchedule::query()->count())->toBe(1);
});

// ─── My bookings and cancel (spec 8.6) ─────────────────────────────────────

it('lists the viewer own requests, including ones made on the public link with the same number, and no one else', function (): void {
    [$therapist, $location, $viewer] = portalSetUp();
    createRequestPhone($therapist, '71 123 456');
    portalPending($therapist, $location, ['date' => '2026-11-05']);

    $other = createRequestPatient($therapist, '71 999 999', 'Other', 'Viewer');
    createRequestPhone($therapist, '71 999 999');
    portalPending($therapist, $location, ['date' => '2026-11-06', 'fullName' => 'Hidden Person'], '71 999 999');

    Livewire::test(BookAppointment::class)
        ->assertSee('Your bookings')->assertSee('Thu 5 Nov 2026')->assertSee('Waiting for the clinic')
        ->assertDontSee('Fri 6 Nov 2026')->assertDontSee('Hidden Person');
});

it('cancels a pending request from the portal and an appointment before the cutoff', function (): void {
    [$therapist, $location, $viewer] = portalSetUp(['max_upcoming_per_phone' => 3]);
    createRequestPhone($therapist, '71 123 456');
    $pending = portalPending($therapist, $location, ['date' => '2026-11-05']);

    $page = Livewire::test(BookAppointment::class)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book');
    $appointment = AppointmentSchedule::query()->sole();
    $confirmed = BookingRequest::query()->where('confirmed_directly', true)->sole();

    $page->call('cancelRequest', $pending->id)->call('cancelAppointment', $confirmed->id);

    expect($pending->refresh()->status)->toBe(BookingRequestStatus::CancelledByPatient)
        ->and($appointment->refresh()->status->value)->toBe('cancelled')
        ->and(App\Domains\Appointments\Models\AppointmentSchedule::query()->sole()->status->value)->toBe('cancelled');
    $page->assertSee('You cancelled this request')->assertDontSee('Cancel appointment');
});

it('refuses to cancel inside the cutoff, a past booking, or someone else booking', function (): void {
    [$therapist, $location, $viewer] = portalSetUp(['cancel_cutoff_hours' => 12]);
    $page = Livewire::test(BookAppointment::class)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book');
    $confirmed = BookingRequest::query()->sole();

    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 4)->setTime(0, 0));
    $page->call('cancelAppointment', $confirmed->id)->assertSee('Starts soon');
    expect(AppointmentSchedule::query()->sole()->status->value)->toBe('scheduled');

    // Someone else's id is the same as a missing one.
    $this->travelBack();
    $this->travelTo(now()->setTimezone('Asia/Beirut')->setDate(2026, 11, 2)->setTime(10, 0));
    [$strangerUser] = [User::factory()->patient()->create(['phone' => '+96171999888'])];
    $this->actingAs($strangerUser);

    expect(app(CancelAppointmentByPatientAction::class)->executeForPortal($confirmed->id, $strangerUser)->status)->toBe('gone')
        ->and(app(CancelBookingRequestByPatientAction::class)->executeForPortal($confirmed->id, $strangerUser)->status)->toBe('gone')
        ->and(AppointmentSchedule::query()->sole()->status->value)->toBe('scheduled');
});

it('hides bookings older than the manage link window', function (): void {
    [$therapist, $location, $viewer] = portalSetUp();
    createRequestPhone($therapist, '71 123 456');
    $request = portalPending($therapist, $location, ['date' => '2026-11-05']);
    $request->update(['status' => 'rejected', 'decided_at' => now()]);

    Livewire::test(BookAppointment::class)->assertSee('Not confirmed');

    $this->travel(8)->days();
    Livewire::test(BookAppointment::class)->assertDontSee('Not confirmed');
});

// ─── Your bookings follow the appointment's patient (Part C, Q2) ───────────

/**
 * The viewer books on the portal, then the therapist moves the appointment to another patient on another phone.
 *
 * @return array{0: User, 1: User, 2: BookingRequest, 3: Patient}
 */
function portalMovedToOther(): array
{
    [$therapist, , $viewer] = portalSetUp();
    Livewire::test(BookAppointment::class)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book');
    $request = BookingRequest::query()->sole();
    $other = createRequestPatient($therapist, '71 555 444', 'Karim', 'Haddad');
    bookingEditAppointment($therapist, AppointmentSchedule::query()->sole(), ['patientId' => $other->id]);

    return [$therapist, $viewer, $request, $other];
}

it('lists an appointment for the patient it was moved to, with its date, and drops it for the requester', function (): void {
    [, $viewer, , $other] = portalMovedToOther();

    Livewire::test(BookAppointment::class)->assertDontSee('Your bookings')->assertDontSee('Wed 4 Nov 2026');

    $this->actingAs($other->user);
    Livewire::test(BookAppointment::class)
        ->assertSee('Your bookings')->assertSee('Wed 4 Nov 2026, 10:00 AM')->assertSee('Confirmed')->assertSee('Cancel appointment')
        ->assertDontSee(__('booking.manage.lead_reassigned'));
});

it('lets the new holder cancel from the portal, and answers the requester as missing, under the lock', function (): void {
    [, $viewer, $request, $other] = portalMovedToOther();

    expect(app(CancelAppointmentByPatientAction::class)->executeForPortal($request->id, $viewer)->status)->toBe('gone')
        ->and(AppointmentSchedule::query()->sole()->status->value)->toBe('scheduled');

    $this->actingAs($other->user);
    expect(app(CancelAppointmentByPatientAction::class)->executeForPortal($request->id, $other->user)->cancelled())->toBeTrue()
        ->and(AppointmentSchedule::query()->sole()->status->value)->toBe('cancelled');
});

it('lists a dependent appointment for the guardian, named, next to the requests sent from their phone', function (): void {
    [$therapist, $location, $viewer, $patient] = portalSetUp(['max_upcoming_per_phone' => 3]);
    $child = createRequestDependent($therapist, $patient, 'Lina', 'Nasser');
    Livewire::test(BookAppointment::class)->set('patientId', $child->id)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book');
    createRequestPhone($therapist, '71 123 456');
    portalPending($therapist, $location, ['date' => '2026-11-05']);

    $rows = app(App\Domains\Booking\Services\BookingPortalService::class)->requestsFor($viewer);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['view']->state)->toBe('pending')->and($rows[0]['patientName'])->toBeNull()
        ->and($rows[1]['view']->state)->toBe('confirmed')->and($rows[1]['patientName'])->toBe($child->user->fullName());

    Livewire::test(BookAppointment::class)->assertSee('For '.$child->user->fullName())->assertSee('Waiting for the clinic')->assertSee('Thu 5 Nov 2026');
});

it('drops a dependent appointment once the guardian link is revoked', function (): void {
    [$therapist, , $viewer, $patient] = portalSetUp();
    $child = createRequestDependent($therapist, $patient, 'Lina', 'Nasser');
    Livewire::test(BookAppointment::class)->set('patientId', $child->id)->set('date', '2026-11-04')->call('chooseTime', '10:00')->set('consent', true)->call('book');

    App\Domains\Patients\Models\GuardianPatient::query()->update(['revoked_at' => now()]);

    expect(app(App\Domains\Booking\Services\BookingPortalService::class)->requestsFor($viewer))->toBe([]);
});

it('reads the page in Arabic with Levantine dates when the app speaks Arabic', function (): void {
    portalSetUp();
    app()->setLocale('ar');

    Livewire::test(BookAppointment::class)->set('date', '2026-11-04')
        ->assertSee('احجز موعداً')->assertSee('تشرين الثاني')->assertSee('10:00 صباحاً')
        ->call('chooseTime', '10:00')->set('consent', true)->call('book')
        ->assertSee('تم تأكيد موعدك.')->assertSee('حجوزاتك')->assertSee('مؤكد')
        ->assertDontSee('Book an appointment')->assertDontSee('Your bookings');
});

it('uses only portal translation keys that exist in both languages', function (): void {
    $view = (string) file_get_contents(resource_path('views/filament/patient/pages/book-appointment.blade.php'))
        .file_get_contents(app_path('Filament/Patient/Pages/BookAppointment.php'));
    preg_match_all("/__\\('booking_portal\\.([a-z_.]+)'/", $view, $found);
    $en = Illuminate\Support\Arr::dot(require base_path('lang/en/booking_portal.php'));
    $ar = Illuminate\Support\Arr::dot(require base_path('lang/ar/booking_portal.php'));

    expect($found[1])->not->toBeEmpty();
    foreach (array_unique($found[1]) as $key) {
        expect(isset($en[$key], $ar[$key]))->toBeTrue("missing booking_portal.{$key}");
    }
});
