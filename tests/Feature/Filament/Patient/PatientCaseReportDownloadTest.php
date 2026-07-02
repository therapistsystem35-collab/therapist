<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\CaseDetail;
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
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ], $overrides));

    return ['user' => $patientUser, 'patient' => $patient];
}

it('downloads a case report for an approved closed case via CaseDetail', function (): void {
    ['profile' => $profile] = caseReportTherapist();
    ['user' => $patientUser, 'patient' => $patient] = caseReportPatient($profile);

    $case = Injury::factory()->forPatient($patient)->closed()->create([
        'report_generated_at' => now()->subDay(),
        'title' => 'Verify Case Report Download',
    ]);

    $this->actingAs($patientUser);

    $component = Livewire::test(CaseDetail::class, ['injuryId' => $case->id]);

    $component
        ->assertSee('Verify Case Report Download')
        ->assertSee('Case report available')
        ->assertSee('View')
        ->assertSee('Download');

    $component->call('downloadCaseReport');

    expect(AuditLog::query()
        ->where('action', 'patient.case_report_downloaded')
        ->where('entity_id', $case->id)
        ->where('user_id', $patientUser->id)
        ->exists())->toBeTrue();
});

it('does not show the case report banner for an active case', function (): void {
    ['profile' => $profile] = caseReportTherapist();
    ['user' => $patientUser, 'patient' => $patient] = caseReportPatient($profile);

    $case = Injury::factory()->forPatient($patient)->create([
        'status' => 'active',
        'report_generated_at' => null,
    ]);

    $this->actingAs($patientUser);

    Livewire::test(CaseDetail::class, ['injuryId' => $case->id])
        ->assertDontSee('Case report available');
});

it('rejects download for an injury outside the viewer approved relationships', function (): void {
    ['profile' => $profile] = caseReportTherapist();
    ['user' => $ownerUser, 'patient' => $ownerPatient] = caseReportPatient($profile);
    ['user' => $otherUser] = caseReportPatient($profile);

    $case = Injury::factory()->forPatient($ownerPatient)->closed()->create([
        'report_generated_at' => now(),
    ]);

    $this->actingAs($otherUser);

    $this->get('/patient-dashboard/case/' . $case->id)
        ->assertForbidden();
});

it('rejects download for pending or declined relationships', function (): void {
    ['profile' => $profile] = caseReportTherapist();

    $pendingUser = User::factory()->patient()->create(['is_active' => true]);
    $pendingPatient = Patient::factory()->create([
        'user_id' => $pendingUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
    ]);
    $pendingCase = Injury::factory()->forPatient($pendingPatient)->closed()->create([
        'report_generated_at' => now(),
    ]);

    $declinedUser = User::factory()->patient()->create(['is_active' => true]);
    $declinedPatient = Patient::factory()->create([
        'user_id' => $declinedUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Declined->value,
    ]);
    $declinedCase = Injury::factory()->forPatient($declinedPatient)->closed()->create([
        'report_generated_at' => now(),
    ]);

    $this->actingAs($pendingUser);

    $this->get('/patient-dashboard/case/' . $pendingCase->id)
        ->assertForbidden();

    $this->actingAs($declinedUser);

    $this->get('/patient-dashboard/case/' . $declinedCase->id)
        ->assertForbidden();
});

it('scopes case detail access to the therapist on the patient relationship', function (): void {
    ['profile' => $profileA] = caseReportTherapist();
    ['profile' => $profileB] = caseReportTherapist();

    $patientUser = User::factory()->patient()->create(['is_active' => true]);

    $patientA = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profileA->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ]);

    $caseA = Injury::factory()->forPatient($patientA)->closed()->create([
        'report_generated_at' => now(),
        'title' => 'Therapist A Case',
    ]);

    $this->actingAs($patientUser);

    Livewire::test(CaseDetail::class, ['injuryId' => $caseA->id])
        ->assertSee('Therapist A Case')
        ->assertSee('Case report available');
});
