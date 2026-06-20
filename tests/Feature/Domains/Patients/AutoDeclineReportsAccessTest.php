<?php

declare(strict_types=1);

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\Reports;
use Livewire\Livewire;

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

function makeDeclineTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function makePendingPatient(?string $pendingSince = null): array
{
    ['profile' => $profile] = makeDeclineTherapist();
    $patientUser = User::factory()->patient()->create(['account_claimed_at' => now()]);
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        'pending_since' => $pendingSince ?? now()->subHours(25),
    ]);

    return ['patient' => $patient, 'patientUser' => $patientUser, 'profile' => $profile];
}

// ─────────────────────────────────────────────────────────────────────────────
// AutoDeclineStalePendingReportsAccessJob
// ─────────────────────────────────────────────────────────────────────────────

describe('AutoDeclineStalePendingReportsAccessJob', function (): void {
    it('auto-declines a pending row older than 24 hours', function (): void {
        ['patient' => $patient] = makePendingPatient(now()->subHours(25)->toDateTimeString());

        (new AutoDeclineStalePendingReportsAccessJob)->handle();

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Declined);
    });

    it('writes patient.reports_access_auto_declined audit event', function (): void {
        ['patient' => $patient] = makePendingPatient(now()->subHours(25)->toDateTimeString());

        (new AutoDeclineStalePendingReportsAccessJob)->handle();

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_auto_declined')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('does NOT decline a pending row younger than 24 hours', function (): void {
        ['patient' => $patient] = makePendingPatient(now()->subHours(10)->toDateTimeString());

        (new AutoDeclineStalePendingReportsAccessJob)->handle();

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
    });

    it('does NOT touch approved rows', function (): void {
        ['profile' => $profile] = makeDeclineTherapist();
        $patientUser = User::factory()->patient()->create();
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
            'pending_since' => now()->subHours(48),
        ]);

        (new AutoDeclineStalePendingReportsAccessJob)->handle();

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
    });

    it('does NOT touch already declined rows', function (): void {
        ['profile' => $profile] = makeDeclineTherapist();
        $patientUser = User::factory()->patient()->create();
        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => $profile->id,
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
            'pending_since' => now()->subHours(48),
        ]);

        (new AutoDeclineStalePendingReportsAccessJob)->handle();

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_auto_declined')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeFalse();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// pending_since — set on creation
// ─────────────────────────────────────────────────────────────────────────────

describe('pending_since — set when reports_access_status becomes pending', function (): void {
    it('sets pending_since when a second therapist creates a patient for an activated user', function (): void {
        // First therapist creates the patient (first relationship → approved, no pending_since).
        ['user' => $t1User, 'profile' => $p1] = makeDeclineTherapist();
        $patientUser = User::factory()->patient()->create([
            'account_claimed_at' => now(),
        ]);

        $dto1 = new CreatePatientData(
            therapistUserId: (int) $t1User->id,
            firstName: 'Test',
            middleName: null,
            lastName: 'Pending',
            dateOfBirth: '1990-01-01',
            gender: 'male',
            phone: null,
        );

        $firstPatient = app(IPatientService::class)->createForTherapist($dto1, (int) $p1->id, (int) $patientUser->id);

        expect($firstPatient->pending_since)->toBeNull();

        // Second therapist creates a relationship → pending status → pending_since set.
        ['user' => $t2User, 'profile' => $p2] = makeDeclineTherapist();

        $dto2 = new CreatePatientData(
            therapistUserId: (int) $t2User->id,
            firstName: 'Test',
            middleName: null,
            lastName: 'Pending',
            dateOfBirth: '1990-01-01',
            gender: 'male',
            phone: null,
        );

        $secondPatient = app(IPatientService::class)->createForTherapist($dto2, (int) $p2->id, (int) $patientUser->id);

        $secondPatient->refresh();
        expect($secondPatient->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
        expect($secondPatient->pending_since)->not->toBeNull();
    });

    it('pending_since is null for the first-therapist relationship (approved status)', function (): void {
        ['user' => $t1User, 'profile' => $p1] = makeDeclineTherapist();
        $patientUser = User::factory()->patient()->create(['account_claimed_at' => null]);

        $dto = new CreatePatientData(
            therapistUserId: (int) $t1User->id,
            firstName: 'Test',
            middleName: null,
            lastName: 'First',
            dateOfBirth: '1990-01-01',
            gender: 'male',
            phone: '+96170000001',
        );

        $patient = app(IPatientService::class)->createForTherapist($dto, (int) $p1->id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
        expect($patient->pending_since)->toBeNull();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Reports page — countdown display
// ─────────────────────────────────────────────────────────────────────────────

describe('Reports page — countdown timer', function (): void {
    it('shows hours-remaining countdown for a fresh pending card', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePendingPatient(now()->subHours(2)->toDateTimeString());
        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('remaining to approve');
    });

    it('shows "Expired" and hides approve/decline buttons when pending_since > 24 hours ago', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePendingPatient(now()->subHours(25)->toDateTimeString());
        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Expired')
            ->assertDontSee('Approve')
            ->assertDontSee('Decline');
    });

    it('shows approve and decline buttons when time has not expired', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = makePendingPatient(now()->subHours(2)->toDateTimeString());
        $this->actingAs($patientUser);

        Livewire::test(Reports::class)
            ->assertSee('Approve')
            ->assertSee('Decline')
            ->assertDontSee('Expired');
    });
});
