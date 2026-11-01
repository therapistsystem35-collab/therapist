<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\RemoveGuardianRelationshipAction;
use App\Domains\Patients\Actions\TransferGuardianPortalAccessAction;
use App\Domains\Patients\DTO\RemoveGuardianRelationshipData;
use App\Domains\Patients\DTO\TransferGuardianPortalAccessData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function phaseETransfer(User $guardian, Patient $patient, string $phone = '+96171234567'): void
{
    $link = GuardianPatient::query()
        ->where('guardian_user_id', $guardian->id)
        ->where('patient_id', $patient->id)
        ->whereNull('revoked_at')
        ->sole();

    test()->actingAs($guardian);
    app(TransferGuardianPortalAccessAction::class)->execute(new TransferGuardianPortalAccessData(
        guardianPatientId: (int) $link->id,
        actorUserId: (int) $guardian->id,
        patientPhone: $phone,
    ));
}

function phaseEPhysioTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['therapistUser' => $user, 'profile' => $profile];
}

function phaseECaptureMessage(): \stdClass
{
    $state = new \stdClass;
    $state->url = null;
    $state->count = 0;

    test()->instance(IMessageChannel::class, new class($state) implements IMessageChannel
    {
        public function __construct(private \stdClass $state) {}

        public function send(MessageData $data): void
        {
            $this->state->count++;
            if (preg_match('#(https?://[^\s]+/activate/[A-Za-z0-9]+)#', $data->body, $matches) === 1) {
                $this->state->url = $matches[1];
            }
        }
    });

    return $state;
}

function phaseECreateGuardianManagedChild(): array
{
    ['therapistUser' => $therapistUser, 'profile' => $profile] = phaseEPhysioTherapist();

    $patient = app(PatientService::class)->createForTherapist(
        therapistCreatePatientData((int) $therapistUser->id, guardianPatientData((int) $therapistUser->id, [
            'phone' => null,
            'guardianFirstName' => 'Rana',
            'guardianLastName' => 'Haddad',
            'guardianPhone' => '+96178111111',
        ])),
        (int) $therapistUser->id,
    );

    $guardianLink = GuardianPatient::query()->where('patient_id', $patient->id)->sole();
    $guardianUser = User::query()->findOrFail($guardianLink->guardian_user_id);

    return [
        'patient' => $patient->fresh(['user']),
        'guardianUser' => $guardianUser,
        'guardianLink' => $guardianLink,
        'therapistUser' => $therapistUser,
    ];
}

function phaseEHandoffPhoneViaSubjectiveInfo(User $therapistUser, $patient, string $phone, bool $confirm = true): void
{
    $component = Livewire::actingAs($therapistUser)
        ->test(SubjectiveOverviewSection::class, [
            'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
        ])
        ->set('profileForm_phone', $phone)
        ->call('savePortalIdentity');

    if ($confirm) {
        $component->call('confirmGuardianHandoffSave');
    }

    auth()->logout();
}

describe('Phase E — therapist phone handoff confirmation', function (): void {
    it('allows saving other portal identity fields without a patient phone when guardian-managed', function (): void {
        ['patient' => $patient, 'therapistUser' => $therapistUser] = phaseECreateGuardianManagedChild();

        Livewire::actingAs($therapistUser)
            ->test(SubjectiveOverviewSection::class, [
                'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
            ])
            ->set('profileForm_middle_name', 'Karim')
            ->call('savePortalIdentity')
            ->assertHasNoErrors();

        expect($patient->user?->fresh()->middle_name)->toBe('Karim')
            ->and($patient->user?->phone)->toBeNull();
    });

    it('requires confirmation before saving a blank phone on a guardian-managed child', function (): void {
        ['patient' => $patient, 'therapistUser' => $therapistUser] = phaseECreateGuardianManagedChild();

        Livewire::actingAs($therapistUser)
            ->test(SubjectiveOverviewSection::class, [
                'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
            ])
            ->set('profileForm_phone', '+96171234567')
            ->call('savePortalIdentity')
            ->assertSet('showGuardianHandoffConfirmModal', true);

        expect($patient->user?->fresh()->phone)->toBeNull()
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeTrue();
    });

    it('does nothing on cancel — no phone saved, no WhatsApp message, guardian relationship intact', function (): void {
        $messageCapture = phaseECaptureMessage();
        ['patient' => $patient, 'therapistUser' => $therapistUser] = phaseECreateGuardianManagedChild();

        Livewire::actingAs($therapistUser)
            ->test(SubjectiveOverviewSection::class, [
                'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
            ])
            ->set('profileForm_phone', '+96171234567')
            ->call('savePortalIdentity')
            ->assertSet('showGuardianHandoffConfirmModal', true)
            ->call('cancelGuardianHandoffSave')
            ->assertSet('showGuardianHandoffConfirmModal', false);

        expect($patient->user?->fresh()->phone)->toBeNull()
            ->and($messageCapture->count)->toBe(0)
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeTrue();
    });

    it('on confirm saves phone, sends WhatsApp message, and keeps guardian relationship intact', function (): void {
        $messageCapture = phaseECaptureMessage();
        ['patient' => $patient, 'therapistUser' => $therapistUser, 'guardianLink' => $guardianLink] = phaseECreateGuardianManagedChild();

        phaseEHandoffPhoneViaSubjectiveInfo($therapistUser, $patient, '+96171234567');

        $patient->user?->refresh();

        expect($patient->user?->phone)->toBe('+96171234567')
            ->and($messageCapture->url)->not->toBeNull()
            ->and($messageCapture->url)->toContain('/activate/')
            ->and(GuardianPatient::query()->whereKey($guardianLink->id)->exists())->toBeTrue()
            ->and(AccountActivationToken::query()->where('user_id', $patient->user_id)->exists())->toBeTrue();
    });

    it('allows therapist to re-edit phone before the child claims — no time lock', function (): void {
        $messageCapture = phaseECaptureMessage();
        ['patient' => $patient, 'therapistUser' => $therapistUser] = phaseECreateGuardianManagedChild();

        phaseEHandoffPhoneViaSubjectiveInfo($therapistUser, $patient, '+96171234567');

        Carbon::setTestNow(now()->addDays(3));

        $messagesBeforeReEdit = $messageCapture->count;

        Livewire::actingAs($therapistUser)
            ->test(SubjectiveOverviewSection::class, [
                'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
            ])
            ->set('profileForm_phone', '+96179876543')
            ->call('savePortalIdentity')
            ->assertSet('showGuardianHandoffConfirmModal', false)
            ->assertHasNoErrors();

        expect($patient->user?->fresh()->phone)->toBe('+96179876543')
            ->and($messageCapture->count)->toBe($messagesBeforeReEdit + 1);

        Carbon::setTestNow();
    });
});

describe('Phase E — guardian removal on child claim', function (): void {
    it('revokes guardian_patients, audits, and drops child from guardian visiblePatients on first login', function (): void {
        $messageCapture = phaseECaptureMessage();
        ['patient' => $patient, 'guardianUser' => $guardianUser, 'guardianLink' => $guardianLink, 'therapistUser' => $therapistUser] = phaseECreateGuardianManagedChild();

        phaseEHandoffPhoneViaSubjectiveInfo($therapistUser, $patient, '+96171234567');

        $token = (string) str($messageCapture->url)->afterLast('/activate/');

        test()->post('/activate/'.$token, withTurnstile([
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
        ]))->assertRedirect('/login');

        $childUser = $patient->user?->fresh();
        expect($childUser?->phone)->toBe('+96171234567');

        test()->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'SecurePass1!',
        ]))->assertRedirect('/patient-dashboard');

        $guardianLink->refresh();

        expect($guardianLink->revoked_at)->not->toBeNull()
            ->and($guardianLink->revocation_reason)->toBe('account_claimed')
            ->and(AuditLog::query()
                ->where('action', 'patient.guardian_access_ended_on_claim')
                ->where('entity_id', $childUser?->id)
                ->exists()
            )->toBeTrue();

        $visibleIds = app(PatientPortalService::class)
            ->listVisiblePatientsForViewer((int) $guardianUser->id)
            ->pluck('id')
            ->all();

        expect($visibleIds)->not->toContain($patient->id);
    });

    it('locks phone for therapist after the child has claimed', function (): void {
        $messageCapture = phaseECaptureMessage();
        ['patient' => $patient, 'therapistUser' => $therapistUser] = phaseECreateGuardianManagedChild();

        phaseEHandoffPhoneViaSubjectiveInfo($therapistUser, $patient, '+96171234567');

        $token = (string) str($messageCapture->url)->afterLast('/activate/');
        test()->post('/activate/'.$token, withTurnstile([
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
        ]));
        test()->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'SecurePass1!',
        ]));

        $patient->user?->refresh();
        expect($patient->user?->account_claimed_at)->not->toBeNull()
            ->and(app(PatientIdentityService::class)->canTherapistEditIdentityField($patient->user, 'phone'))->toBeFalse();

        Livewire::actingAs($therapistUser)
            ->test(SubjectiveOverviewSection::class, [
                'encryptedPatientId' => EncryptedId::encode((int) $patient->id),
            ])
            ->assertDontSeeHtml('wire:model="profileForm_phone"');
    });
});

describe('Phase E — standalone guardian removal', function (): void {
    it('allows a guardian to transfer portal access with a confirmed patient phone', function (): void {
        $messageCapture = phaseECaptureMessage();
        ['patient' => $patient, 'guardianUser' => $guardianUser, 'guardianLink' => $guardianLink] = phaseECreateGuardianManagedChild();

        phaseETransfer($guardianUser, $patient);

        $patient->user?->refresh();

        $guardianLink->refresh();

        expect($guardianLink->revoked_at)->not->toBeNull()
            ->and($guardianLink->revocation_reason)->toBe('phone_transfer')
            ->and($patient->user?->phone)->toBe('+96171234567')
            ->and($messageCapture->url)->not->toBeNull()
            ->and($messageCapture->url)->toContain('/activate/')
            ->and(AccountActivationToken::query()->where('user_id', $patient->user_id)->exists())->toBeTrue()
            ->and(AuditLog::query()
                ->where('action', 'patient.guardian_portal_access_transferred')
                ->where('entity_id', $patient->id)
                ->exists()
            )->toBeTrue();
    });

    it('opens the transfer modal when save changes includes a new patient phone', function (): void {
        ['patient' => $patient, 'guardianUser' => $guardianUser] = phaseECreateGuardianManagedChild();

        $child = $patient->user;
        test()->actingAs($guardianUser)
            ->putJson('/api/patient/profile/'.rawurlencode(EncryptedId::encode((int) $patient->id)), [
                'firstName' => (string) $child?->first_name,
                'lastName' => (string) $child?->last_name,
                'middleName' => (string) ($child?->middle_name ?? ''),
                'dateOfBirth' => $child?->date_of_birth?->format('Y-m-d') ?? '',
                'gender' => (string) $child?->gender,
                'phone' => '+96171234567',
                'email' => (string) ($child?->email ?? ''),
                'nationality' => $child?->nationality,
                'bloodType' => (string) ($child?->blood_type ?? ''),
                'address' => (string) ($child?->address ?? ''),
            ])
            ->assertOk()
            ->assertJsonPath('status', 'needs_phone_transfer');

        expect($patient->user?->fresh()->phone)->toBeNull()
            ->and(GuardianPatient::query()->where('patient_id', $patient->id)->exists())->toBeTrue();
    });

    it('completes transfer when save changes modal is confirmed', function (): void {
        phaseECaptureMessage();
        ['patient' => $patient, 'guardianUser' => $guardianUser, 'guardianLink' => $guardianLink] = phaseECreateGuardianManagedChild();

        phaseETransfer($guardianUser, $patient);

        $guardianLink->refresh();

        expect($guardianLink->revoked_at)->not->toBeNull()
            ->and($guardianLink->revocation_reason)->toBe('phone_transfer')
            ->and($patient->user?->fresh()->phone)->toBe('+96171234567');
    });

    it('blocks guardian end access until a complete patient phone is entered', function (): void {
        ['patient' => $patient, 'guardianUser' => $guardianUser] = phaseECreateGuardianManagedChild();

        test()->actingAs($guardianUser)
            ->postJson('/api/patient/profile/'.rawurlencode(EncryptedId::encode((int) $patient->id)).'/transfer-access', [
                'phone' => '+961',
            ])
            ->assertForbidden();
    });

    it('does nothing on cancel — no phone saved, guardian relationship intact', function (): void {
        ['patient' => $patient, 'guardianUser' => $guardianUser, 'guardianLink' => $guardianLink] = phaseECreateGuardianManagedChild();

        $child = $patient->user;
        test()->actingAs($guardianUser)
            ->putJson('/api/patient/profile/'.rawurlencode(EncryptedId::encode((int) $patient->id)), [
                'firstName' => (string) $child?->first_name,
                'lastName' => (string) $child?->last_name,
                'middleName' => (string) ($child?->middle_name ?? ''),
                'dateOfBirth' => $child?->date_of_birth?->format('Y-m-d') ?? '',
                'gender' => (string) $child?->gender,
                'phone' => '+96171234567',
                'email' => (string) ($child?->email ?? ''),
                'nationality' => $child?->nationality,
                'bloodType' => (string) ($child?->blood_type ?? ''),
                'address' => (string) ($child?->address ?? ''),
            ])
            ->assertJsonPath('status', 'needs_phone_transfer');

        expect(GuardianPatient::query()->whereKey($guardianLink->id)->exists())->toBeTrue()
            ->and($patient->user?->fresh()->phone)->toBeNull();
    });

    it('drops the child from guardian visiblePatients after access transfer', function (): void {
        phaseECaptureMessage();
        ['patient' => $patient, 'guardianUser' => $guardianUser] = phaseECreateGuardianManagedChild();

        phaseETransfer($guardianUser, $patient);

        $visibleIds = app(PatientPortalService::class)
            ->listVisiblePatientsForViewer((int) $guardianUser->id)
            ->pluck('id')
            ->all();

        expect($visibleIds)->not->toContain($patient->id);
    });

    it('allows admin to remove any guardian relationship', function (): void {
        ['patient' => $patient, 'guardianLink' => $guardianLink] = phaseECreateGuardianManagedChild();
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->withQueryParams(['patient' => EncryptedId::encode((int) $patient->id)])
            ->test(PatientDetail::class)
            ->call('openRemoveGuardianModal', (int) $guardianLink->id)
            ->call('confirmRemoveGuardianRelationship');

        expect(GuardianPatient::query()->whereKey($guardianLink->id)->exists())->toBeFalse()
            ->and(AuditLog::query()
                ->where('action', 'patient.guardian_relationship_removed')
                ->where('entity_id', $patient->id)
                ->exists()
            )->toBeTrue();
    });

    it('forbids a guardian from removing another guardian relationship', function (): void {
        ['patient' => $patient, 'guardianLink' => $guardianLink] = phaseECreateGuardianManagedChild();

        $otherGuardian = User::factory()->patient()->create([
            'phone' => '+96179990000',
            'password' => Hash::make('password'),
        ]);

        expect(fn () => app(RemoveGuardianRelationshipAction::class)->execute(new RemoveGuardianRelationshipData(
            guardianPatientId: (int) $guardianLink->id,
            actorUserId: (int) $otherGuardian->id,
        )))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        expect(GuardianPatient::query()->whereKey($guardianLink->id)->exists())->toBeTrue();
    });
});
