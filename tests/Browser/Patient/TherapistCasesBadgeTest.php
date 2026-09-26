<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Tests\Browser\Support\AuthBrowser;
use Tests\Browser\Support\PatientCaseDetailBrowser;

/**
 * Phase 3 — Patient therapist-detail Active / Closed case badges.
 */

/**
 * @return array{patientUser: User, patient: Patient}
 */
function patientTherapistCasesBadgeFixture(): array
{
    $therapist = User::factory()->therapist()->create([
        'email' => 'e2e-cases-badge-physio@example.com',
        'first_name' => 'BadgeDoc',
        'last_name' => 'Cases',
        'is_active' => true,
    ]);
    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $therapist->id,
    ]);

    $patientUser = User::factory()->patient()->create([
        'phone' => '+96171990201',
        'email' => null,
        'is_active' => true,
        'account_claimed_at' => now(),
    ]);

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);

    Injury::factory()->forPatient($patient)->create([
        'title' => 'Active Shoulder Case',
        'injury_date' => '2026-05-01',
        'status' => 'active',
    ]);

    Injury::factory()->forPatient($patient)->closed()->create([
        'title' => 'Closed Ankle Case',
        'injury_date' => '2026-01-10',
    ]);

    return compact('patientUser', 'patient');
}

test('patient therapist detail shows Active and Closed case status badges', function (): void {
    ['patientUser' => $patientUser, 'patient' => $patient] = patientTherapistCasesBadgeFixture();

    AuthBrowser::loginToDashboard($patientUser)
        ->navigate(PatientCaseDetailBrowser::therapistDetailPath((int) $patient->id))
        ->assertSee('Treatment cases')
        ->assertSee('Active treatment')
        ->assertSee('Past treatment')
        ->assertSee('Active Shoulder Case')
        ->assertSee('Closed Ankle Case')
        ->assertSee('Active')
        ->assertSee('Closed');
})->group('e2e', 'e2e-phase-3');
