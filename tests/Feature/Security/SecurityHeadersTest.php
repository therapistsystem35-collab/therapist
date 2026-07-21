<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('adds nosniff to admin panel html responses', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/notifications')->assertOk();

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN');
});

it('adds nosniff to the health endpoint', function (): void {
    $response = $this->get('/up')->assertOk();

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN');
});

it('adds nosniff to app-proxied inline patient pdf responses', function (): void {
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

    $response = $this->actingAs($patientUser)
        ->get(route('filament.patient.report.case.view', EncryptedId::encode($case->id)))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN');
});
