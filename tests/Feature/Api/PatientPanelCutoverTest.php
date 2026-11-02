<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
});

it('serves the patient panel as React without the preview flag', function (): void {
    config(['theralink.react_preview' => false]);

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved,
    ]);

    $this->get('/patient-dashboard')->assertRedirect('/login');

    $this->actingAs($therapist)->get('/patient-dashboard')->assertRedirect('/physio-dashboard');

    $html = $this->actingAs($patientUser)->get('/patient-dashboard/profile')->assertOk()->getContent();

    expect($html)->toContain('id="root"')
        ->and($html)->toContain('data-portal="patient"')
        ->and($html)->not->toContain('fi-panel-patient')
        ->and($html)->toContain('TheraLink · Patient Portal')
        ->and($html)->toContain('\u0022basename\u0022:\u0022\u0022');
});

it('answers 404 for the patient booking page when booking is off and serves React when it is on', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved,
    ]);

    config(['booking.enabled' => false]);

    $this->actingAs($patientUser)->get('/patient-dashboard/book-appointment')->assertNotFound();

    config(['booking.enabled' => true]);

    $html = $this->actingAs($patientUser)->get('/patient-dashboard/book-appointment')->assertOk()->getContent();

    expect($html)->toContain('id="root"')
        ->and($html)->toContain('\u0022basename\u0022:\u0022\u0022');
});

it('keeps the patient case report on the server route', function (): void {
    $therapist = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);
    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'report_generated_at' => now()->subDay(),
    ]);

    $this->actingAs($patientUser)
        ->get(route('filament.patient.report.case.view', EncryptedId::encode($case->id)))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});
