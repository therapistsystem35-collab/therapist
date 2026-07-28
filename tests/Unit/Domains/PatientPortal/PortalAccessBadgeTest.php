<?php

declare(strict_types=1);

use App\Domains\PatientPortal\Enums\PortalAccessBadge;
use App\Domains\PatientPortal\Services\PatientPortalActivationService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Users\Models\User;

describe('Portal access badge', function (): void {
    it('shows awaiting first login when guardian activation is complete but patient has not logged in', function (): void {
        $guardianUser = User::factory()->patient()->create([
            'phone' => '+96178111111',
            'account_claimed_at' => now(),
        ]);

        $patientUser = User::factory()->patient()->create([
            'phone' => null,
            'account_claimed_at' => null,
            'portal_enabled_at' => now(),
        ]);

        $patient = Patient::factory()->create(['user_id' => $patientUser->id]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardianUser->id,
            'patient_id' => $patient->id,
        ]);

        AccountActivationToken::query()->create([
            'user_id' => $guardianUser->id,
            'token_hash' => hash('sha256', 'guardian-token'),
            'expires_at' => now()->addHours(48),
        ]);

        $service = app(PatientPortalActivationService::class);

        expect($service->hasCompletedActivation($patientUser))->toBeTrue()
            ->and($service->resolvePortalAccessBadge($patientUser))->toBe(PortalAccessBadge::AwaitingFirstLogin);
    });

    it('shows active only after the patient user has logged in', function (): void {
        $patientUser = User::factory()->patient()->create([
            'phone' => '+96170111222',
            'account_claimed_at' => now(),
            'portal_enabled_at' => now(),
        ]);

        expect(app(PatientPortalActivationService::class)->resolvePortalAccessBadge($patientUser))
            ->toBe(PortalAccessBadge::Active);
    });

    it('shows awaiting first login when patient consumed activation token but has not logged in', function (): void {
        $patientUser = User::factory()->patient()->create([
            'phone' => '+96170111222',
            'account_claimed_at' => null,
            'portal_enabled_at' => now(),
        ]);

        AccountActivationToken::query()->create([
            'user_id' => $patientUser->id,
            'token_hash' => hash('sha256', 'patient-token'),
            'expires_at' => now()->addHours(48),
            'consumed_at' => now(),
        ]);

        expect(app(PatientPortalActivationService::class)->resolvePortalAccessBadge($patientUser))
            ->toBe(PortalAccessBadge::AwaitingFirstLogin);
    });
});
