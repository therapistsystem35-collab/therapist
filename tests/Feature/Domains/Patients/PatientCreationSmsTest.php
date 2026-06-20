<?php

declare(strict_types=1);

use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

function makeSmsTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function makeSmsAdmin(): User
{
    return User::factory()->admin()->create();
}

function makeNewPatientDto(int $therapistUserId, ?string $phone = '+96171000001'): CreatePatientData
{
    return new CreatePatientData(
        therapistUserId: $therapistUserId,
        firstName: 'Test',
        middleName: null,
        lastName: 'Patient',
        dateOfBirth: '1990-01-01',
        gender: 'male',
        phone: $phone,
        email: null,
    );
}

function makeNewAdminPatientDto(int $therapistProfileId, ?int $existingUserId = null): AdminCreatePatientData
{
    return new AdminCreatePatientData(
        phone: '+96171000099',
        firstName: 'Admin',
        lastName: 'Patient',
        middleName: null,
        dateOfBirth: '1985-06-15',
        gender: 'female',
        email: null,
        therapistProfileId: $therapistProfileId,
        existingUserId: $existingUserId,
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// PatientService::createForTherapist — SMS on new-user path
// ─────────────────────────────────────────────────────────────────────────────

describe('PatientService::createForTherapist — activation SMS', function (): void {
    it('sets a hashed password and is_temporary_password on the new patient user', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeSmsTherapist();
        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        $dto = makeNewPatientDto((int) $therapistUser->id);
        $patient = app(IPatientService::class)->createForTherapist($dto, (int) $profile->id);

        $user = $patient->user;
        $user->refresh();

        expect((bool) $user->is_temporary_password)->toBeTrue();
        // Password must be a bcrypt/argon hash, not a plain-text string.
        expect(strlen((string) $user->password))->toBeGreaterThan(30);
        expect(Hash::needsRehash((string) $user->password))->toBeFalse();
    });

    it('calls sendActivationSms exactly once for a new-user patient', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeSmsTherapist();

        $this->mock(INotificationDispatcher::class)
            ->shouldReceive('sendActivationSms')
            ->once();

        $dto = makeNewPatientDto((int) $therapistUser->id);
        app(IPatientService::class)->createForTherapist($dto, (int) $profile->id);
    });

    it('writes patient.portal_sms_sent audit event for new-user patient', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeSmsTherapist();
        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        $dto = makeNewPatientDto((int) $therapistUser->id);
        $patient = app(IPatientService::class)->createForTherapist($dto, (int) $profile->id);

        expect(AuditLog::query()
            ->where('action', 'patient.portal_sms_sent')
            ->where('entity_id', $patient->id)
            ->exists()
        )->toBeTrue();
    });

    it('does NOT send SMS or change password when linking an existing user', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeSmsTherapist();

        $existingUser = User::factory()->patient()->create([
            'password' => bcrypt('original-password'),
            'is_temporary_password' => false,
        ]);
        $originalPassword = $existingUser->password;

        // SMS must never be called on the existing-user path.
        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationSms');

        $dto = makeNewPatientDto((int) $therapistUser->id);
        app(IPatientService::class)->createForTherapist($dto, (int) $profile->id, (int) $existingUser->id);

        $existingUser->refresh();
        expect($existingUser->password)->toBe($originalPassword);
        expect((bool) $existingUser->is_temporary_password)->toBeFalse();

        expect(AuditLog::query()
            ->where('action', 'patient.portal_sms_sent')
            ->exists()
        )->toBeFalse();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// AdminCreatePatientAction — SMS on new-user path
// ─────────────────────────────────────────────────────────────────────────────

describe('AdminCreatePatientAction — activation SMS', function (): void {
    it('sets a hashed password and is_temporary_password for a new admin-created patient', function (): void {
        ['profile' => $profile] = makeSmsTherapist();
        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        $dto = makeNewAdminPatientDto((int) $profile->id);
        $patientUser = app(AdminCreatePatientAction::class)->execute($dto);
        $patientUser->refresh();

        expect((bool) $patientUser->is_temporary_password)->toBeTrue();
        expect(strlen((string) $patientUser->password))->toBeGreaterThan(30);
    });

    it('calls sendActivationSms once for a new admin-created patient', function (): void {
        ['profile' => $profile] = makeSmsTherapist();

        $this->mock(INotificationDispatcher::class)
            ->shouldReceive('sendActivationSms')
            ->once();

        $dto = makeNewAdminPatientDto((int) $profile->id);
        app(AdminCreatePatientAction::class)->execute($dto);
    });

    it('writes patient.portal_sms_sent audit event for a new admin-created patient', function (): void {
        ['profile' => $profile] = makeSmsTherapist();
        $this->mock(INotificationDispatcher::class)->shouldReceive('sendActivationSms')->once();

        $dto = makeNewAdminPatientDto((int) $profile->id);
        app(AdminCreatePatientAction::class)->execute($dto);

        $patient = Patient::query()
            ->where('therapist_id', $profile->id)
            ->latest()
            ->first();

        expect(AuditLog::query()
            ->where('action', 'patient.portal_sms_sent')
            ->where('entity_id', $patient?->id)
            ->exists()
        )->toBeTrue();
    });

    it('does NOT send SMS or change password when re-linking an existing user', function (): void {
        ['profile' => $profile] = makeSmsTherapist();

        $existingUser = User::factory()->patient()->create([
            'password' => bcrypt('keep-this'),
            'is_temporary_password' => false,
        ]);
        $originalPassword = $existingUser->password;

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationSms');

        $dto = makeNewAdminPatientDto((int) $profile->id, (int) $existingUser->id);
        app(AdminCreatePatientAction::class)->execute($dto);

        $existingUser->refresh();
        expect($existingUser->password)->toBe($originalPassword);
        expect((bool) $existingUser->is_temporary_password)->toBeFalse();
    });
});
