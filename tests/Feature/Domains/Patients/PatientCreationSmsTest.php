<?php

declare(strict_types=1);

use App\Domains\Automation\Interface\Services\INotificationDispatcher;
use App\Domains\Patients\Actions\Admin\AdminCreatePatientAction;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

function makeSmsTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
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

describe('PatientService::createForTherapist — no auto activation SMS (B2)', function (): void {
    it('leaves an unusable password and does not set is_temporary_password on new patient user', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeSmsTherapist();
        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationSms');

        $dto = makeNewPatientDto((int) $therapistUser->id);
        $patient = app(IPatientService::class)->createForTherapist($dto, (int) $profile->id);

        $user = $patient->user;
        $user->refresh();

        expect((bool) $user->is_temporary_password)->toBeFalse();
        expect(strlen((string) $user->password))->toBeGreaterThan(30);
        expect(Hash::check('wrong-password', (string) $user->password))->toBeFalse();
    });

    it('does not send activation SMS at creation time', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeSmsTherapist();

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationSms');

        $dto = makeNewPatientDto((int) $therapistUser->id);
        app(IPatientService::class)->createForTherapist($dto, (int) $profile->id);
    });

    it('does NOT send SMS or change password when linking an existing user', function (): void {
        ['user' => $therapistUser, 'profile' => $profile] = makeSmsTherapist();

        $existingUser = User::factory()->patient()->create([
            'password' => bcrypt('original-password'),
            'is_temporary_password' => false,
        ]);
        $originalPassword = $existingUser->password;

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationSms');

        $dto = makeNewPatientDto((int) $therapistUser->id);
        app(IPatientService::class)->createForTherapist($dto, (int) $profile->id, (int) $existingUser->id);

        $existingUser->refresh();
        expect($existingUser->password)->toBe($originalPassword);
        expect((bool) $existingUser->is_temporary_password)->toBeFalse();
    });
});

describe('AdminCreatePatientAction — no auto activation SMS (B2)', function (): void {
    it('leaves an unusable password and does not set is_temporary_password for a new admin-created patient', function (): void {
        ['profile' => $profile] = makeSmsTherapist();
        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationSms');

        $dto = makeNewAdminPatientDto((int) $profile->id);
        $patientUser = app(AdminCreatePatientAction::class)->execute($dto);
        $patientUser->refresh();

        expect((bool) $patientUser->is_temporary_password)->toBeFalse();
        expect(strlen((string) $patientUser->password))->toBeGreaterThan(30);
    });

    it('does not send activation SMS at creation time', function (): void {
        ['profile' => $profile] = makeSmsTherapist();

        $this->mock(INotificationDispatcher::class)->shouldNotReceive('sendActivationSms');

        $dto = makeNewAdminPatientDto((int) $profile->id);
        app(AdminCreatePatientAction::class)->execute($dto);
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
