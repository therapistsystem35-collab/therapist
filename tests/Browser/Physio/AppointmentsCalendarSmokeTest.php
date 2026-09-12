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
    (new TransactionCategorySeeder())->run();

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
    $patientName = \App\Domains\Patients\Presenters\PatientPresenter::fullName($patient);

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
            'transaction_category_id' => $sessionFees->id,
            'type' => TransactionType::Income->value,
            'description' => sprintf('Session fee — %s — %s', $patientName, $apptDate),
            'amount' => '80.00',
            'transaction_date' => $apptDate,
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
        ->assertSee('Appointments')
        ->assertSee($patientName)
        ->click('.fc-event')
        ->assertSee('Follow-up')
        ->assertSee('Scheduled')
        ->assertSee($patientName);
})->group('e2e', 'e2e-phase-5');

test('appointment detail shows Paid badge for day session fees when visible', function (): void {
    ['therapist' => $therapist, 'patientName' => $patientName] = physioAppointmentCalendarFixture(withPaidSession: true);

    $page = PhysioAppointmentsBrowser::loginAndOpen($therapist);

    $page->resize(1280, 900)
        ->assertPresent('#appt-fullcalendar')
        ->assertSee($patientName)
        ->click('.fc-event')
        ->assertSee('Sessions this day')
        ->assertSee('Paid')
        ->assertSee('Appt Day Session');
})->group('e2e', 'e2e-phase-5');

test('physio opens appointment booking modal from patient profile', function (): void {
    ['therapist' => $therapist] = physioAppointmentCalendarFixture();
    $patient = makePatient((int) $therapist->id);

    $page = AuthBrowser::loginToDashboard($therapist);
    $page->navigate(PhysioPatientsBrowser::profilePath((int) $patient->id))
        ->assertSee('Schedule')
        ->click('Schedule')
        ->assertSee('New appointment')
        ->assertSee('Save appointment');
})->group('e2e', 'e2e-phase-5');

