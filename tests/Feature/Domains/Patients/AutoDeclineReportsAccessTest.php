<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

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
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
        'pending_since' => $pendingSince ?? now()->subDays(8),
    ]);

    return ['patient' => $patient, 'patientUser' => $patientUser, 'profile' => $profile];
}

describe('AutoDeclineStalePendingReportsAccessJob', function (): void {
    it('auto-declines a pending row older than 7 days', function (): void {
        ['patient' => $patient] = makePendingPatient(now()->subDays(8)->toDateTimeString());

        (new AutoDeclineStalePendingReportsAccessJob)->handle(app(\App\Domains\PatientPortal\Actions\AutoDeclineStalePendingReportsAccessAction::class));

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Declined);
    });

    it('writes patient.reports_access_auto_declined audit event', function (): void {
        ['patient' => $patient] = makePendingPatient(now()->subDays(8)->toDateTimeString());

        (new AutoDeclineStalePendingReportsAccessJob)->handle(app(\App\Domains\PatientPortal\Actions\AutoDeclineStalePendingReportsAccessAction::class));

        expect(AuditLog::query()
            ->where('action', 'patient.reports_access_auto_declined')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('does NOT decline a pending row younger than 7 days', function (): void {
        ['patient' => $patient] = makePendingPatient(now()->subDays(3)->toDateTimeString());

        (new AutoDeclineStalePendingReportsAccessJob)->handle(app(\App\Domains\PatientPortal\Actions\AutoDeclineStalePendingReportsAccessAction::class));

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
    });
});

describe('Reports page — 7-day pending approval UI', function (): void {
    it('shows a countdown and approve/decline for fresh pending rows', function (): void {
        ['patientUser' => $patientUser] = makePendingPatient(now()->subDays(2)->toDateTimeString());
        $row = collect($this->actingAs($patientUser)->getJson('/api/patient/home')->assertOk()->json('data.relationships'))
            ->firstWhere('status', 'pending');

        expect($row['expired'])->toBeFalse()
            ->and($row['countdownValue'])->toBe(5)
            ->and($row['countdownUnit'])->toBe('day');
    });

    it('shows Expired and hides approve/decline after the 7-day window', function (): void {
        ['patientUser' => $patientUser] = makePendingPatient(now()->subDays(8)->toDateTimeString());
        $row = collect($this->actingAs($patientUser)->getJson('/api/patient/home')->assertOk()->json('data.relationships'))
            ->firstWhere('status', 'pending');

        expect($row['expired'])->toBeTrue()
            ->and($row['countdownValue'])->toBeNull()
            ->and($row['countdownUnit'])->toBeNull();
    });
});

describe('pending_since — set when reports_access_status becomes pending', function (): void {
    it('sets pending_since when a second therapist creates a patient for an activated user', function (): void {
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

        $firstPatient = app(PatientService::class)->createForTherapist($dto1, (int) $p1->user_id, (int) $patientUser->id);

        expect($firstPatient->pending_since)->toBeNull();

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

        $secondPatient = app(PatientService::class)->createForTherapist($dto2, (int) $p2->user_id, (int) $patientUser->id);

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

        $patient = app(PatientService::class)->createForTherapist($dto, (int) $p1->user_id);

        $patient->refresh();
        expect($patient->reports_access_status)->toBe(PatientReportsAccessStatus::Approved);
        expect($patient->pending_since)->toBeNull();
    });
});
