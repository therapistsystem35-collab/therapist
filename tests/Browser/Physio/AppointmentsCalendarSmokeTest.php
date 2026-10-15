<?php

declare(strict_types=1);

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\DomClick;
use Tests\Browser\Support\PhysioAppointmentsBrowser;
use Tests\Browser\Support\PhysioPatientsBrowser;

/**
 * Phase 5 — Appointments calendar smoke (isolate; expect flakes).
 *
 * If FullCalendar does not paint the event title after assertPresent + assertSee,
 * keep Feature AppointmentsPageTest as source of truth — do not add sleep(5).
 */

/**
 * @return array{therapist: User, patientName: string, apptDate: string}
 */
function physioAppointmentCalendarFixture(bool $withPaidSession = false): array
{
    (new TransactionCategorySeeder)->run();

    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-appt-'.($withPaidSession ? 'paid' : 'smoke').'@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eAppt',
        'middle_name' => null,
        'last_name' => $withPaidSession ? 'PaidDay' : 'Calendar',
    ]);
    $patient->load('user');

    $apptDate = now()->format('Y-m-d');
    $patientName = $patient?->fullName() ?? '';

    AppointmentSchedule::factory()->scheduled()->clinic()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => $apptDate,
        'time' => '10:00:00',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $therapist->therapistProfile?->locations()->first()?->id,
    ]);

    if ($withPaidSession) {
        $injury = Injury::factory()->forPatient($patient)->create([
            'title' => 'Appt Day Session',
            'injury_date' => now()->subMonth()->format('Y-m-d'),
        ]);

        WorkoutSession::factory()->create([
            'injury_id' => $injury->id,
            'therapist_id' => $therapist->id,
            'session_date' => $apptDate,
            'duration_minutes' => 45,
        ]);

        $sessionFees = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('name', 'Session Fees')
            ->firstOrFail();

        Transaction::factory()->income()->create([
            'therapist_id' => $therapist->id,
            'patient_id' => $patient->id,
            'transaction_category_id' => $sessionFees->id,
            'type' => TransactionType::Income->value,
            'description' => sprintf('Session fee — %s — %s', $patientName, $apptDate),
            'amount' => '80.00',
            'transaction_date' => $apptDate,
            'session_date' => $apptDate,
        ]);
    }

    return [
        'therapist' => $therapist,
        'patientName' => $patientName,
        'apptDate' => $apptDate,
    ];
}

test('appointments calendar paints and opens detail for today', function (): void {
    ['therapist' => $therapist, 'patientName' => $patientName] = physioAppointmentCalendarFixture();

    $page = PhysioAppointmentsBrowser::loginAndOpen($therapist);

    $page->resize(1280, 900)
        ->assertPresent('#appt-fullcalendar')
        ->assertSee('Appointments');
    PhysioAppointmentsBrowser::assertEventForPatient($page, $patientName);

    DomClick::selector($page, '.fc-event');
    $page->assertSee('Follow-up')
        ->assertSee('Scheduled')
        ->assertSee($patientName);
})->group('e2e', 'e2e-phase-5');

test('appointment booking modal closes from cancel and close buttons', function (): void {
    ['therapist' => $therapist] = physioAppointmentCalendarFixture();

    $page = PhysioAppointmentsBrowser::loginAndOpen($therapist);

    $page->resize(1280, 900)
        ->assertPresent('#appt-fullcalendar');

    DomClick::text($page, 'Add Appointment');
    $page->assertSee('New appointment');

    DomClick::text($page, 'Cancel', '#appointment-form');
    $page->assertDontSee('New appointment');

    DomClick::text($page, 'Add Appointment');
    $page->assertSee('New appointment');

    DomClick::selector($page, '[aria-labelledby="appointment-form-title"] [aria-label="Close"]');
    $page->assertDontSee('New appointment');
})->group('e2e', 'e2e-phase-5');

test('appointment detail shows Paid badge for day session fees when visible', function (): void {
    ['therapist' => $therapist, 'patientName' => $patientName] = physioAppointmentCalendarFixture(withPaidSession: true);

    $page = PhysioAppointmentsBrowser::loginAndOpen($therapist);

    $page->resize(1280, 900)
        ->assertPresent('#appt-fullcalendar');
    PhysioAppointmentsBrowser::assertEventForPatient($page, $patientName);

    DomClick::selector($page, '.fc-event');
    $page->assertSee('Sessions this day')
        ->assertSee('Paid')
        ->assertSee('Appt Day Session');
})->group('e2e', 'e2e-phase-5');

test('physio opens appointment booking modal from patient profile', function (): void {
    ['therapist' => $therapist] = physioAppointmentCalendarFixture();
    $patient = makePatient((int) $therapist->id);

    $page = AuthBrowser::openDashboard($therapist);
    $page->navigate(PhysioPatientsBrowser::profilePath((int) $patient->id))
        ->assertSee('Schedule');

    DomClick::text($page, 'Schedule');
    $page->assertSee('New appointment')
        ->assertSee('Save appointment');
})->group('e2e', 'e2e-phase-5');

test('appointment detail shows Not paid badge for unpaid day session when visible', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-appt-unpaid@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eAppt',
        'middle_name' => null,
        'last_name' => 'UnpaidDay',
    ]);
    $patient->load('user');
    $patientName = $patient?->fullName() ?? '';
    $apptDate = now()->format('Y-m-d');

    AppointmentSchedule::factory()->scheduled()->clinic()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => $apptDate,
        'time' => '11:00:00',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $therapist->therapistProfile?->locations()->first()?->id,
    ]);

    $injury = Injury::factory()->forPatient($patient)->create([
        'title' => 'Unpaid Day Session',
        'injury_date' => now()->subMonth()->format('Y-m-d'),
    ]);

    WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->id,
        'session_date' => $apptDate,
        'duration_minutes' => 45,
    ]);

    $page = PhysioAppointmentsBrowser::loginAndOpen($therapist);
    $page->resize(1280, 900)
        ->assertPresent('#appt-fullcalendar');
    PhysioAppointmentsBrowser::assertEventForPatient($page, $patientName);

    DomClick::selector($page, '.fc-event');
    $page->assertSee('Sessions this day')
        ->assertSee('Not paid')
        ->assertSee('Unpaid Day Session');
})->group('e2e', 'e2e-phase-5');

test('physio completes a scheduled appointment from calendar detail', function (): void {
    ['therapist' => $therapist, 'patientName' => $patientName] = physioAppointmentCalendarFixture();

    $page = PhysioAppointmentsBrowser::loginAndOpen($therapist);
    $page->resize(1280, 900)
        ->assertPresent('#appt-fullcalendar');
    PhysioAppointmentsBrowser::assertEventForPatient($page, $patientName);

    DomClick::selector($page, '.fc-event');
    $page->assertSee('Scheduled');
    DomClick::selector($page, 'button.appt-detail-btn-complete');
    $page->assertSee('Completed');

    expect(
        AppointmentSchedule::query()
            ->where('therapist_id', $therapist->id)
            ->where('status', AppointmentStatus::Completed->value)
            ->exists()
    )->toBeTrue();
})->group('e2e', 'e2e-phase-5');

test('physio cancels a scheduled appointment from calendar detail', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-appt-cancel@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eAppt',
        'middle_name' => null,
        'last_name' => 'CancelMe',
    ]);
    $patient->load('user');
    $patientName = $patient?->fullName() ?? '';

    AppointmentSchedule::factory()->scheduled()->clinic()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'date' => now()->format('Y-m-d'),
        'time' => '14:00:00',
        'duration' => 45,
        'type' => AppointmentType::FollowUp->value,
        'status' => AppointmentStatus::Scheduled->value,
        'location_type' => AppointmentLocationType::Clinic->value,
        'therapist_location_id' => $therapist->therapistProfile?->locations()->first()?->id,
    ]);

    $page = PhysioAppointmentsBrowser::loginAndOpen($therapist);
    $page->resize(1280, 900)
        ->assertPresent('#appt-fullcalendar');
    PhysioAppointmentsBrowser::assertEventForPatient($page, $patientName);

    DomClick::selector($page, '.fc-event');
    $page->assertSee('Scheduled');
    DomClick::selector($page, 'button.appt-detail-btn-cancel-outline');
    $page->assertSee('Cancelled');

    expect(
        AppointmentSchedule::query()
            ->where('patient_id', $patient->id)
            ->where('status', AppointmentStatus::Cancelled->value)
            ->exists()
    )->toBeTrue();
})->group('e2e', 'e2e-phase-5');

test('physio books appointment from patient profile and event appears on calendar', function (): void {
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-physio-appt-book@example.com',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->withDefaultLocation()->create([
        'user_id' => $therapist->id,
        'currency' => 'USD',
    ]);

    $patient = makePatient((int) $therapist->id);
    $patient->user->update([
        'first_name' => 'E2eBook',
        'middle_name' => null,
        'last_name' => 'CalendarSave',
    ]);
    $patient->load('user');
    $patientName = $patient?->fullName() ?? '';
    $bookDate = now()->format('Y-m-d');

    $page = AuthBrowser::openDashboard($therapist);
    $page->navigate(PhysioPatientsBrowser::profilePath((int) $patient->id))
        ->resize(1280, 900)
        ->assertSee('Schedule');

    DomClick::text($page, 'Schedule');
    $page->assertSee('New appointment')
        ->assertSee('Save appointment')
        ->assertPresent('#booking-date')
        ->fill('#booking-date', $bookDate)
        ->fill('#booking-time-hour', '10')
        ->fill('#booking-time-minute', '15');

    DomClick::text($page, 'Save appointment');
    $page->assertSee('Appointment booked successfully')
        ->assertDontSee('New appointment');

    expect(AppointmentSchedule::query()->where('patient_id', $patient->id)->exists())->toBeTrue();

    // Fresh auth + calendar load avoids stale Livewire/page state after booking.
    $page = AuthBrowser::openAs($therapist, PhysioAppointmentsBrowser::appointmentsPath());
    PhysioAppointmentsBrowser::assertEventForPatient($page, $patientName);
})->group('e2e', 'e2e-phase-5');
