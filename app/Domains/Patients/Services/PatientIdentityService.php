<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Patient\PatientIdentityAccess;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Enums\PatientIdentityEditBasis;
use App\Domains\Patients\Enums\PatientIdentityLockReason;
use App\Domains\Patients\Repositories\PatientIdentityAccessRepository;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Therapists\Repositories\TherapistIdentityPermissionRepository;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class PatientIdentityService
{
    /** @var list<string> */
    public const IDENTITY_FIELDS = [
        'first_name',
        'last_name',
        'middle_name',
        'date_of_birth',
        'gender',
        'nationality',
    ];

    /** @var list<string> */
    public const CONTACT_FIELDS = [
        'phone',
        'email',
        'blood_type',
        'address',
    ];

    /** @var list<string> */
    public const SHARED_IDENTITY_FIELDS = [...self::IDENTITY_FIELDS, ...self::CONTACT_FIELDS];

    public function __construct(
        private readonly PatientIdentityAccessRepository $accessRepository,
        private readonly TherapistIdentityPermissionRepository $therapistPermissionRepository,
        private readonly PatientContactUniquenessService $uniquenessService,
        private readonly PatientIdentityAuditService $identityAuditService,
    ) {}

    public function updateSharedIdentity(
        int $userId,
        UpdateSharedPatientIdentityData $data,
        int $actorUserId,
        string $actorRole,
    ): User {
        $user = User::query()->findOrFail($userId);

        $changedFields = $this->changedFields($user, $this->buildCandidateUpdates($data));

        if ($changedFields === []) {
            return $user;
        }

        $access = $this->accessFor($user, $actorUserId, $actorRole);

        foreach (array_keys($changedFields) as $field) {
            abort_unless(
                $access->canEdit($field),
                Response::HTTP_FORBIDDEN,
                $access->lockNotice() ?? PatientIdentityLockReason::Locked->notice(),
            );
        }

        $this->uniquenessService->assertAvailable(
            $userId,
            $changedFields['phone']['new'] ?? null,
            $changedFields['email']['new'] ?? null,
        );

        return DB::transaction(function () use ($user, $changedFields, $access, $actorUserId, $actorRole): User {
            $this->uniquenessService->guardWrite(function () use ($user, $changedFields): void {
                $user->forceFill(array_map(
                    static fn (array $values): mixed => $values['new'],
                    $changedFields,
                ))->save();
            });

            $basisByChangedField = [];
            foreach (array_keys($changedFields) as $field) {
                $basisByChangedField[$field] = $access->basisFor($field);
            }

            $this->identityAuditService->logFieldChanges($user, $basisByChangedField, $actorUserId, $actorRole);

            return $user->fresh() ?? $user;
        });
    }

    /**
     * Single source for which fields $actor may change on $target: the Physio form,
     * its validation and 403 pre-check, and the write re-check all read this.
     */
    public function editableFieldsFor(User $target, User $actor): PatientIdentityAccess
    {
        $role = $actor->role instanceof UserRole ? $actor->role->value : (string) $actor->role;

        return $this->accessFor($target, (int) $actor->id, $role);
    }

    /**
     * Fields whose normalized value differs from what is stored. Shared with the admin edit.
     *
     * @param  array<string, mixed>  $candidateUpdates
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function changedFields(User $user, array $candidateUpdates): array
    {
        $changed = [];

        foreach ($candidateUpdates as $field => $newValue) {
            if (! in_array($field, self::SHARED_IDENTITY_FIELDS, true)) {
                continue;
            }

            $oldValue = $user->{$field};

            if ($field === 'date_of_birth') {
                $oldComparable = $oldValue instanceof Carbon
                    ? $oldValue->format('Y-m-d')
                    : ($oldValue !== null ? (string) $oldValue : null);
                $newComparable = $newValue !== null && $newValue !== ''
                    ? (string) $newValue
                    : null;

                if ($oldComparable === $newComparable) {
                    continue;
                }

                $changed[$field] = ['old' => $oldComparable, 'new' => $newComparable];

                continue;
            }

            if ($this->valuesEqual($oldValue, $newValue)) {
                continue;
            }

            $changed[$field] = ['old' => $oldValue, 'new' => $newValue];
        }

        return $changed;
    }

    public function requiresGuardianHandoffConfirmation(User $user, string $submittedPhone): bool
    {
        if ($user->hasClaimedAccount()) {
            return false;
        }

        if (! $this->fieldIsBlank($user, 'phone')) {
            return false;
        }

        if (trim($submittedPhone) === '') {
            return false;
        }

        return $this->userHasGuardianLink($user);
    }

    public function requiresGuardianPhoneTransferConfirmation(
        User $targetUser,
        int $actorUserId,
        ?string $oldPhone,
        ?string $newPhone,
    ): bool {
        if ($targetUser->hasClaimedAccount()) {
            return false;
        }

        if ($actorUserId === (int) $targetUser->id) {
            return false;
        }

        if (! $this->guardianActorLinkedToTargetUser($actorUserId, (int) $targetUser->id)) {
            return false;
        }

        $oldNormalized = trim((string) ($oldPhone ?? ''));
        $newNormalized = trim((string) ($newPhone ?? ''));

        if ($newNormalized === '') {
            return false;
        }

        if ($oldNormalized === '') {
            return true;
        }

        return $oldNormalized !== $newNormalized;
    }

    public function shouldSendHandoffActivation(User $user): bool
    {
        if ($user->hasClaimedAccount()) {
            return false;
        }

        return $this->userHasGuardianLink($user);
    }

    private function accessFor(User $target, int $actorUserId, string $actorRole): PatientIdentityAccess
    {
        return match (UserRole::tryFrom($actorRole)) {
            UserRole::Admin => $this->allFields(PatientIdentityEditBasis::Admin),
            UserRole::Patient => $this->patientAccess($target, $actorUserId),
            UserRole::Therapist => $this->therapistAccess($target, $actorUserId),
            default => PatientIdentityAccess::none(),
        };
    }

    private function patientAccess(User $target, int $actorUserId): PatientIdentityAccess
    {
        if ($actorUserId === (int) $target->id) {
            return $this->allFields(PatientIdentityEditBasis::Patient);
        }

        if ($this->guardianActorLinkedToTargetUser($actorUserId, (int) $target->id)) {
            return $this->allFields(PatientIdentityEditBasis::Guardian);
        }

        return PatientIdentityAccess::none();
    }

    /**
     * Switch ON + only therapist following the user: every field. Otherwise blank fields only.
     */
    private function therapistAccess(User $target, int $therapistUserId): PatientIdentityAccess
    {
        if (! $this->accessRepository->therapistFollowsUser($therapistUserId, (int) $target->id)) {
            return PatientIdentityAccess::none();
        }

        $unlocked = $this->therapistPermissionRepository->canTherapistUserEditPatientIdentity($therapistUserId);
        $shared = $unlocked
            && $this->accessRepository->userFollowedByAnotherTherapist((int) $target->id, $therapistUserId);

        $basisByField = [];
        $hasLockedField = false;

        foreach (self::SHARED_IDENTITY_FIELDS as $field) {
            if ($this->fieldIsBlank($target, $field)) {
                $basisByField[$field] = PatientIdentityEditBasis::BlankFill;
            } elseif ($unlocked && ! $shared) {
                $basisByField[$field] = PatientIdentityEditBasis::TherapistUnlocked;
            } else {
                $hasLockedField = true;
            }
        }

        $lockReason = match (true) {
            ! $hasLockedField => PatientIdentityLockReason::None,
            $shared => PatientIdentityLockReason::Shared,
            default => PatientIdentityLockReason::Locked,
        };

        return new PatientIdentityAccess($basisByField, $lockReason);
    }

    private function allFields(PatientIdentityEditBasis $basis): PatientIdentityAccess
    {
        return new PatientIdentityAccess(
            array_fill_keys(self::SHARED_IDENTITY_FIELDS, $basis),
            PatientIdentityLockReason::None,
        );
    }

    private function fieldIsBlank(User $user, string $field): bool
    {
        $value = $user->{$field};

        if ($field === 'date_of_birth') {
            return $value === null;
        }

        return $value === null || $value === '';
    }

    private function guardianActorLinkedToTargetUser(int $actorUserId, int $targetUserId): bool
    {
        return GuardianPatient::query()
            ->join('patients', 'guardian_patients.patient_id', '=', 'patients.id')
            ->whereNull('guardian_patients.revoked_at')
            ->where('guardian_patients.guardian_user_id', $actorUserId)
            ->where('patients.user_id', $targetUserId)
            ->exists();
    }

    private function userHasGuardianLink(User $user): bool
    {
        return GuardianPatient::query()
            ->join('patients', 'guardian_patients.patient_id', '=', 'patients.id')
            ->whereNull('guardian_patients.revoked_at')
            ->where('patients.user_id', $user->id)
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCandidateUpdates(UpdateSharedPatientIdentityData $data): array
    {
        $updates = [];

        if ($data->firstName !== null) {
            $updates['first_name'] = trim($data->firstName);
        }

        if ($data->lastName !== null) {
            $updates['last_name'] = trim($data->lastName);
        }

        if ($data->middleName !== null) {
            $trimmed = trim($data->middleName);

            $updates['middle_name'] = $trimmed !== '' ? $trimmed : null;
        }

        if ($data->dateOfBirth !== null) {
            $updates['date_of_birth'] = trim($data->dateOfBirth);
        }

        if ($data->gender !== null) {
            $updates['gender'] = strtolower(trim($data->gender));
        }

        if ($data->phone !== null) {
            $trimmed = trim($data->phone);

            $updates['phone'] = $trimmed !== '' ? $trimmed : null;
        }

        if ($data->email !== null) {
            $updates['email'] = $this->normalizeNullableEmail($data->email);
        }

        if ($data->nationality !== null) {
            $trimmed = trim($data->nationality);

            $updates['nationality'] = $trimmed !== '' ? $trimmed : null;
        }

        if ($data->bloodType !== null) {
            $trimmed = trim($data->bloodType);

            $updates['blood_type'] = $trimmed !== '' ? $trimmed : null;
        }

        if ($data->address !== null) {
            $trimmed = trim($data->address);

            $updates['address'] = $trimmed !== '' ? $trimmed : null;
        }

        return array_intersect_key(
            $updates,
            array_flip(self::SHARED_IDENTITY_FIELDS),
        );
    }

    private function normalizeNullableEmail(string $email): ?string
    {
        $normalized = trim($email);

        return $normalized !== '' ? $normalized : null;
    }

    private function valuesEqual(mixed $oldValue, mixed $newValue): bool
    {
        $oldNormalized = $oldValue === null || $oldValue === '' ? null : $oldValue;
        $newNormalized = $newValue === null || $newValue === '' ? null : $newValue;

        return $oldNormalized === $newNormalized;
    }
}
