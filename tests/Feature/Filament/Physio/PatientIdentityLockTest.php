<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Actions\Patient\CreatePatientAction;
use App\Domains\Patients\Actions\Patient\SavePatientPortalIdentityWithHandoffAction;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffData;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Enums\PortalIdentitySaveMode;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

function identityLockTherapist(bool $canEditPatientIdentity = false): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id])
        ->forceFill(['can_edit_patient_identity' => $canEditPatientIdentity])
        ->save();

    return $therapist;
}

/** @param array<string, mixed> $overrides */
function identityLockPatient(User $therapist, array $overrides = []): Patient
{
    $user = User::factory()->patient()->create(array_merge([
        'first_name' => 'Rami',
        'middle_name' => 'K',
        'last_name' => 'Haddad',
        'date_of_birth' => '1990-04-02',
        'gender' => 'male',
        'phone' => '+961'.fake()->unique()->numerify('7######'),
        'email' => fake()->unique()->safeEmail(),
        'nationality' => 'Lebanese',
        'blood_type' => 'A+',
        'address' => 'Beirut',
    ], $overrides));

    return Patient::factory()->create([
        'user_id' => $user->id,
        'therapist_id' => $therapist->id,
        'insurance_provider' => 'NSSF',
    ])->load('user');
}

function identityLockOverview(User $therapist, Patient $patient): Testable
{
    test()->actingAs($therapist);

    return Livewire::test(SubjectiveOverviewSection::class, [
        'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
    ]);
}

/** @return list<array<string, mixed>> */
function identityLockAuditRows(Patient $patient): array
{
    return AuditLog::query()
        ->where('action', 'patient.identity_field_updated')
        ->where('entity_id', $patient->user_id)
        ->orderBy('id')
        ->get()
        ->map(fn (AuditLog $log): array => ['old' => $log->old_values, 'new' => $log->new_values])
        ->all();
}

describe('switch off', function (): void {
    it('rejects a crafted change to a locked field and saves nothing from the same request', function (): void {
        $therapist = identityLockTherapist();
        $patient = identityLockPatient($therapist);

        identityLockOverview($therapist, $patient)
            ->assertSee('Identity is locked. Ask admin to change it.')
            ->set('profileForm_first_name', 'Changed')
            ->set('profileForm_insurance_provider', 'Allianz')
            ->call('saveOverviewDetails')
            ->assertForbidden();

        expect($patient->user->fresh()->first_name)->toBe('Rami')
            ->and($patient->fresh()->insurance_provider)->toBe('NSSF')
            ->and(identityLockAuditRows($patient))->toBe([]);
    });

    it('lets the therapist fill a blank field and audits basis blank_fill without values', function (): void {
        $therapist = identityLockTherapist();
        $patient = identityLockPatient($therapist, ['blood_type' => null]);

        identityLockOverview($therapist, $patient)
            ->set('form_blood_type', 'B+')
            ->call('saveOverviewDetails')
            ->assertHasNoErrors();

        expect($patient->user->fresh()->blood_type)->toBe('B+')
            ->and(identityLockAuditRows($patient))->toBe([[
                'old' => null,
                'new' => ['field' => 'blood_type', 'actor_role' => 'therapist', 'basis' => 'blank_fill'],
            ]]);
    });

    it('still saves non-identity fields when identity is locked and untouched', function (): void {
        $therapist = identityLockTherapist();
        $patient = identityLockPatient($therapist, ['gender' => 'Male', 'nationality' => 'lebanese']);

        identityLockOverview($therapist, $patient)
            ->set('profileForm_insurance_provider', 'Allianz')
            ->call('saveOverviewDetails')
            ->assertHasNoErrors();

        expect($patient->fresh()->insurance_provider)->toBe('Allianz');
    });

    it('rolls back the whole save when the filled phone belongs to another account', function (): void {
        $therapist = identityLockTherapist();
        $holder = User::factory()->patient()->create(['phone' => '+96171999888']);
        $patient = identityLockPatient($therapist, ['phone' => null]);

        identityLockOverview($therapist, $patient)
            ->set('profileForm_phone', (string) $holder->phone)
            ->set('profileForm_insurance_provider', 'Allianz')
            ->call('saveOverviewDetails')
            ->assertHasErrors(['profileForm.phone']);

        expect($patient->user->fresh()->phone)->toBeNull()
            ->and($patient->fresh()->insurance_provider)->toBe('NSSF');
    });
});

describe('switch on', function (): void {
    it('lets the only therapist change filled identity and contact fields', function (): void {
        $therapist = identityLockTherapist(canEditPatientIdentity: true);
        $patient = identityLockPatient($therapist);

        identityLockOverview($therapist, $patient)
            ->assertDontSee('Identity is locked')
            ->assertSeeHtml('wire:model="profileForm_first_name"')
            ->set('profileForm_first_name', 'Rayan')
            ->set('profileForm_date_of_birth', '1985-02-03')
            ->set('profileForm_address', 'Tripoli')
            ->call('saveOverviewDetails')
            ->assertHasNoErrors();

        $user = $patient->user->fresh();
        $rows = identityLockAuditRows($patient);

        expect($user->first_name)->toBe('Rayan')
            ->and($user->date_of_birth->format('Y-m-d'))->toBe('1985-02-03')
            ->and($user->address)->toBe('Tripoli')
            ->and(array_column(array_column($rows, 'new'), 'basis'))->each->toBe('therapist_unlocked')
            ->and(json_encode($rows))->not->toContain('Rayan')->not->toContain('Tripoli')->not->toContain('Rami');
    });

    it('returns validation errors, not a 500, for a future birth date or an unknown gender', function (): void {
        $therapist = identityLockTherapist(canEditPatientIdentity: true);
        $patient = identityLockPatient($therapist);

        identityLockOverview($therapist, $patient)
            ->set('profileForm_date_of_birth', now()->addDay()->toDateString())
            ->set('profileForm_gender', 'xyz')
            ->call('saveOverviewDetails')
            ->assertHasErrors(['profileForm.date_of_birth', 'profileForm.gender']);

        expect($patient->user->fresh()->gender)->toBe('male');
    });

    it('keeps a shared patient fill-blank only and shows the shared notice', function (): void {
        $therapist = identityLockTherapist(canEditPatientIdentity: true);
        $patient = identityLockPatient($therapist);
        Patient::factory()->create(['user_id' => $patient->user_id, 'therapist_id' => identityLockTherapist()->id]);

        identityLockOverview($therapist, $patient)
            ->assertSee('This patient is also followed by another practitioner. Ask admin to change identity.')
            ->set('profileForm_last_name', 'Changed')
            ->call('saveOverviewDetails')
            ->assertForbidden();

        expect($patient->user->fresh()->last_name)->toBe('Haddad');
    });
});

it('leaves an existing user untouched when a therapist links them, whatever the switch', function (bool $switch): void {
    $therapist = identityLockTherapist(canEditPatientIdentity: $switch);
    $existing = identityLockPatient(identityLockTherapist())->user;

    app(CreatePatientAction::class)->execute(
        therapistCreatePatientData((int) $therapist->id, ['firstName' => 'Other', 'lastName' => 'Name']),
        (int) $therapist->id,
        (int) $existing->id,
    );

    $fresh = $existing->fresh();

    expect($fresh->first_name)->toBe('Rami')
        ->and($fresh->last_name)->toBe('Haddad')
        ->and(AuditLog::query()->where('action', 'patient.identity_field_updated')->exists())->toBeFalse();
})->with([false, true]);

it('writes patient attributes and identity in one transaction at the action level', function (string $failure): void {
    $therapist = identityLockTherapist();
    $holder = User::factory()->patient()->create(['phone' => '+96171999877']);
    $patient = identityLockPatient($therapist, ['phone' => null]);

    $identity = $failure === '422'
        ? new UpdateSharedPatientIdentityData(phone: (string) $holder->phone)
        : new UpdateSharedPatientIdentityData(firstName: 'Changed');

    expect(fn () => app(SavePatientPortalIdentityWithHandoffAction::class)->execute(
        new SavePatientPortalIdentityWithHandoffData(
            patientId: (int) $patient->id,
            userId: (int) $patient->user_id,
            actorUserId: (int) $therapist->id,
            actorRole: 'therapist',
            mode: PortalIdentitySaveMode::Overview,
            skipHandoffConfirm: true,
            identity: $identity,
            overviewProfileAttributes: ['insurance_provider' => 'Allianz'],
        ),
    ))->toThrow($failure === '422' ? ValidationException::class : HttpException::class);

    expect($patient->fresh()->insurance_provider)->toBe('NSSF')
        ->and($patient->user->fresh()->first_name)->toBe('Rami');
})->with(['422', '403']);
