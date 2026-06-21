<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Reports;
use Livewire\Livewire;

function caseReportTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function caseReportPatient(TherapistProfile $profile, array $overrides = []): array
{
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ], $overrides));

    return ['user' => $patientUser, 'patient' => $patient];
}

it('lists and downloads a reportable closed case for an approved relationship', function (): void {
    ['profile' => $profile] = caseReportTherapist();
    ['user' => $patientUser, 'patient' => $patient] = caseReportPatient($profile);

    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'report_generated_at' => now()->subDay(),
        'title' => 'Verify Case Report Download',
    ]);

    $this->actingAs($patientUser);

    $component = Livewire::test(Reports::class);

    expect($component->instance()->reportableCasesForPatient($patient))->toHaveCount(1)
        ->and($component->instance()->reportableCasesForPatient($patient)->first()->id)->toBe($case->id);

    $component
        ->assertSee('Verify Case Report Download')
        ->assertSee('Download report');

    $component->call('downloadCaseReport', $case->id);

    expect(AuditLog::query()
        ->where('action', 'patient.case_report_downloaded')
        ->where('entity_id', $case->id)
        ->where('user_id', $patientUser->id)
        ->exists())->toBeTrue();
});

it('shows an unobtrusive empty note when approved but no reportable cases exist', function (): void {
    ['profile' => $profile] = caseReportTherapist();
    ['user' => $patientUser, 'patient' => $patient] = caseReportPatient($profile);

    Injury::factory()->forPatient($patient)->create([
        'status' => 'active',
        'report_generated_at' => null,
    ]);

    $this->actingAs($patientUser);

    Livewire::test(Reports::class)
        ->assertSee('No closed case reports available yet');

    expect(Livewire::test(Reports::class)->instance()->reportableCasesForPatient($patient))->toHaveCount(0);
});

it('rejects download for an injury outside the viewer visible approved relationships', function (): void {
    ['profile' => $profile] = caseReportTherapist();
    ['user' => $ownerUser, 'patient' => $ownerPatient] = caseReportPatient($profile);
    ['user' => $otherUser] = caseReportPatient($profile);

    $case = Injury::factory()->forPatient($ownerPatient)->closed()->create([
        'report_generated_at' => now(),
    ]);

    $this->actingAs($otherUser);

    Livewire::test(Reports::class)
        ->call('downloadCaseReport', $case->id)
        ->assertForbidden();
});

it('never exposes download for pending or declined relationships even when the case is closed', function (): void {
    ['profile' => $profile] = caseReportTherapist();

    $pendingUser = User::factory()->patient()->create(['is_active' => true]);
    $pendingPatient = Patient::factory()->create([
        'user_id' => $pendingUser->id,
        'therapist_id' => $profile->id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
    ]);
    $pendingCase = Injury::factory()->forPatient($pendingPatient)->closed()->create([
        'report_generated_at' => now(),
    ]);

    $declinedUser = User::factory()->patient()->create(['is_active' => true]);
    $declinedPatient = Patient::factory()->create([
        'user_id' => $declinedUser->id,
        'therapist_id' => $profile->id,
        'reports_access_status' => PatientReportsAccessStatus::Declined->value,
    ]);
    $declinedCase = Injury::factory()->forPatient($declinedPatient)->closed()->create([
        'report_generated_at' => now(),
    ]);

    $this->actingAs($pendingUser);

    expect(Livewire::test(Reports::class)->instance()->reportableCasesForPatient($pendingPatient))->toHaveCount(0);

    Livewire::test(Reports::class)
        ->call('downloadCaseReport', $pendingCase->id)
        ->assertForbidden();

    $this->actingAs($declinedUser);

    expect(Livewire::test(Reports::class)->instance()->reportableCasesForPatient($declinedPatient))->toHaveCount(0);

    Livewire::test(Reports::class)
        ->call('downloadCaseReport', $declinedCase->id)
        ->assertForbidden();
});

it('scopes reportable cases to the therapist on the patient relationship', function (): void {
    ['profile' => $profileA] = caseReportTherapist();
    ['profile' => $profileB] = caseReportTherapist();

    $patientUser = User::factory()->patient()->create(['is_active' => true]);

    $patientA = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profileA->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profileB->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);

    $caseA = Injury::factory()->forPatient($patientA)->closed()->create(['report_generated_at' => now()]);
    Injury::factory()->forPatient($patientA)->closed()->create([
        'report_generated_at' => now(),
        'therapist_id' => $profileB->user_id,
    ]);

    $this->actingAs($patientUser);

    $reportable = Livewire::test(Reports::class)->instance()->reportableCasesForPatient($patientA);

    expect($reportable)->toHaveCount(1)
        ->and($reportable->first()->id)->toBe($caseA->id);
});
