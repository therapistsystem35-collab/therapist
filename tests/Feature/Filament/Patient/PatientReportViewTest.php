<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function viewTestTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function viewTestPatient(TherapistProfile $profile, array $overrides = []): array
{
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ], $overrides));

    return ['user' => $patientUser, 'patient' => $patient];
}

describe('case report view route', function (): void {
    it('returns inline PDF with Content-Disposition: inline for an approved closed case', function (): void {
        ['profile' => $profile] = viewTestTherapist();
        ['user' => $patientUser, 'patient' => $patient] = viewTestPatient($profile);

        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'report_generated_at' => now()->subDay(),
        ]);

        $this->actingAs($patientUser)
            ->get(route('filament.patient.report.case.view', EncryptedId::encode($case->id)))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="case-report-'.$case->id.'-'.now()->format('Y-m-d').'.pdf"');
    });

    it('writes patient.case_report_viewed audit log on view', function (): void {
        ['profile' => $profile] = viewTestTherapist();
        ['user' => $patientUser, 'patient' => $patient] = viewTestPatient($profile);

        $case = Injury::factory()->forPatient($patient)->closed()->create([
            'report_generated_at' => now()->subDay(),
        ]);

        $this->actingAs($patientUser)
            ->get(route('filament.patient.report.case.view', EncryptedId::encode($case->id)))
            ->assertOk();

        expect(AuditLog::query()
            ->where('action', 'patient.case_report_viewed')
            ->where('entity_id', $case->id)
            ->where('user_id', $patientUser->id)
            ->exists())->toBeTrue();
    });

    it('returns 403 for a case owned by another patient', function (): void {
        ['profile' => $profile] = viewTestTherapist();
        ['patient' => $ownerPatient] = viewTestPatient($profile);
        ['user' => $otherUser] = viewTestPatient($profile);

        $case = Injury::factory()->forPatient($ownerPatient)->closed()->create([
            'report_generated_at' => now(),
        ]);

        $this->actingAs($otherUser)
            ->get(route('filament.patient.report.case.view', EncryptedId::encode($case->id)))
            ->assertForbidden();
    });

    it('returns 403 for a pending relationship', function (): void {
        ['profile' => $profile] = viewTestTherapist();

        $pendingUser = User::factory()->patient()->create(['is_active' => true]);
        $pendingPatient = Patient::factory()->create([
            'user_id' => $pendingUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        $case = Injury::factory()->forPatient($pendingPatient)->closed()->create([
            'report_generated_at' => now(),
        ]);

        $this->actingAs($pendingUser)
            ->get(route('filament.patient.report.case.view', EncryptedId::encode($case->id)))
            ->assertForbidden();
    });

    it('returns 403 for an active (non-closed) case', function (): void {
        ['profile' => $profile] = viewTestTherapist();
        ['user' => $patientUser, 'patient' => $patient] = viewTestPatient($profile);

        $case = Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
            'report_generated_at' => null,
        ]);

        $this->actingAs($patientUser)
            ->get(route('filament.patient.report.case.view', EncryptedId::encode($case->id)))
            ->assertForbidden();
    });

    it('redirects to login for unauthenticated users', function (): void {
        $this->get('/patient-dashboard/view/case/99999')
            ->assertRedirect('/login');
    });
});

describe('session report view route', function (): void {
    it('returns inline PDF with Content-Disposition: inline for an approved session', function (): void {
        ['profile' => $profile] = viewTestTherapist();
        ['user' => $patientUser, 'patient' => $patient] = viewTestPatient($profile);

        $case = Injury::factory()->forPatient($patient)->create();
        $session = WorkoutSession::factory()->create(['injury_id' => $case->id]);

        $this->actingAs($patientUser)
            ->get(route('filament.patient.report.session.view', EncryptedId::encode($session->id)))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="session-report-'.$session->id.'-'.now()->format('Y-m-d').'.pdf"');
    });

    it('writes patient.session_report_viewed audit log on view', function (): void {
        ['profile' => $profile] = viewTestTherapist();
        ['user' => $patientUser, 'patient' => $patient] = viewTestPatient($profile);

        $case = Injury::factory()->forPatient($patient)->create();
        $session = WorkoutSession::factory()->create(['injury_id' => $case->id]);

        $this->actingAs($patientUser)
            ->get(route('filament.patient.report.session.view', EncryptedId::encode($session->id)))
            ->assertOk();

        expect(AuditLog::query()
            ->where('action', 'patient.session_report_viewed')
            ->where('entity_id', $session->id)
            ->where('user_id', $patientUser->id)
            ->exists())->toBeTrue();
    });

    it('returns 403 for a session owned by another patient', function (): void {
        ['profile' => $profile] = viewTestTherapist();
        ['patient' => $ownerPatient] = viewTestPatient($profile);
        ['user' => $otherUser] = viewTestPatient($profile);

        $case = Injury::factory()->forPatient($ownerPatient)->create();
        $session = WorkoutSession::factory()->create(['injury_id' => $case->id]);

        $this->actingAs($otherUser)
            ->get(route('filament.patient.report.session.view', EncryptedId::encode($session->id)))
            ->assertForbidden();
    });

    it('returns 403 for a pending relationship', function (): void {
        ['profile' => $profile] = viewTestTherapist();

        $pendingUser = User::factory()->patient()->create(['is_active' => true]);
        $pendingPatient = Patient::factory()->create([
            'user_id' => $pendingUser->id,
            'therapist_id' => $profile->user_id,
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        ]);

        $case = Injury::factory()->forPatient($pendingPatient)->create();
        $session = WorkoutSession::factory()->create(['injury_id' => $case->id]);

        $this->actingAs($pendingUser)
            ->get(route('filament.patient.report.session.view', EncryptedId::encode($session->id)))
            ->assertForbidden();
    });

    it('redirects to login for unauthenticated users', function (): void {
        $this->get('/patient-dashboard/view/session/99999')
            ->assertRedirect('/login');
    });
});
