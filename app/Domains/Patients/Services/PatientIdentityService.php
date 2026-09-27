<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Interface\Services\IPatientIdentityService;
use App\Domains\Patients\Interface\Services\IPatientSearchService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientUniqueConstraint;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class PatientIdentityService implements IPatientIdentityService
{
    /** @var list<string> */
    public const SHARED_IDENTITY_FIELDS = [
        'first_name',
        'last_name',
        'middle_name',
        'date_of_birth',
        'gender',
        'phone',
        'email',
        'nationality',
        'blood_type',
        'address',
    ];

    public function __construct(
        private readonly IPatientSearchService $patientSearchService,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function updateSharedIdentity(
        int $userId,
        UpdateSharedPatientIdentityData $data,
        int $actorUserId,
        string $actorRole,
    ): User {
        $user = User::query()->findOrFail($userId);

        $candidateUpdates = $this->buildCandidateUpdates($data, $user, $actorRole);
        $changedFields = $this->resolveChangedFields($user, $candidateUpdates);

        if ($changedFields !== []) {
            $this->assertActorAuthorized(
                $user,
                $actorUserId,
                $actorRole,
                array_keys($changedFields),
            );
        }

        if ($changedFields === []) {
            return $user;
        }

        $this->assertPhoneUnique($userId, $changedFields);
        $this->assertEmailUnique($userId, $changedFields);

        return DB::transaction(function () use ($user, $changedFields, $actorUserId, $actorRole): User {
            $auditEntries = [];

            foreach ($changedFields as $field => $values) {
                $auditEntries[] = [
                    'field' => $field,
                    'old' => $values['old'],
                    'new' => $values['new'],
                ];
            }

            try {
                // Nested transaction → savepoint so a phone/email 23505 does not
                // abort the outer identity-update transaction before mapping.
                DB::transaction(function () use ($user, $changedFields): void {
                    $user->forceFill(array_map(
                        static fn (array $values): mixed => $values['new'],
                        $changedFields,
                    ))->save();
                });
            } catch (UniqueConstraintViolationException $exception) {
                if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_PHONE)) {
                    throw ValidationException::withMessages([
                        'phone' => PatientUniqueConstraint::phoneInUseByAnotherAccountMessage(),
                    ]);
                }

                if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_EMAIL)) {
                    throw ValidationException::withMessages([
                        'email' => PatientUniqueConstraint::emailInUseByAnotherAccountMessage(),
                    ]);
                }

                throw $exception;
            }

            foreach ($auditEntries as $entry) {
                $this->auditLogService->log(
                    'patient.identity_field_updated',
                    $user,
                    $actorUserId,
                    [
                        'field' => $entry['field'],
                        'value' => $this->serializeAuditValue($entry['old']),
                        'actor_role' => $actorRole,
                    ],
                    [
                        'field' => $entry['field'],
                        'value' => $this->serializeAuditValue($entry['new']),
                        'actor_role' => $actorRole,
                    ],
                );
            }

            return $user->fresh() ?? $user;
        });
    }

    public function isSharedIdentityFieldBlank(User $user, string $field): bool
    {
        if (! in_array($field, self::SHARED_IDENTITY_FIELDS, true)) {
            return false;
        }

        return $this->fieldIsBlank($user, $field);
    }

    public function canTherapistEditIdentityField(User $user, string $field): bool
    {
        if (! in_array($field, self::SHARED_IDENTITY_FIELDS, true)) {
            return false;
        }

        if ($this->fieldIsBlank($user, $field)) {
            return true;
        }

        if ($field === 'phone' && $this->isGuardianHandoffPhoneEditable($user)) {
            return true;
        }

        return false;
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

    public function therapistIdentityFieldLockNotice(User $user, string $field): ?string
    {
        if ($this->canTherapistEditIdentityField($user, $field)) {
            return null;
        }

        if (! $this->fieldIsBlank($user, $field)) {
            return 'Already set — only the patient or an admin can change this.';
        }

        return null;
    }

    /**
     * @param  list<string>  $fieldsBeingChanged
     */
    private function assertActorAuthorized(
        User $user,
        int $actorUserId,
        string $actorRole,
        array $fieldsBeingChanged,
    ): void {
        $role = UserRole::tryFrom($actorRole);

        abort_unless($role !== null, Response::HTTP_FORBIDDEN);

        $authorized = match ($role) {
            UserRole::Admin => true,
            UserRole::Patient => $this->patientActorAuthorized($user, $actorUserId),
            UserRole::Therapist => $this->therapistCanUpdateFields(
                $user,
                $actorUserId,
                $fieldsBeingChanged,
            ),
            default => false,
        };

        abort_unless($authorized, Response::HTTP_FORBIDDEN);
    }

    /**
     * Therapist may fill blank identity fields for a linked patient.
     *
     * @param  list<string>  $fieldsBeingChanged
     */
    private function therapistCanUpdateFields(
        User $user,
        int $actorUserId,
        array $fieldsBeingChanged,
    ): bool {
        if (! $this->therapistLinkedToUser($actorUserId, (int) $user->id)) {
            return false;
        }

        foreach ($fieldsBeingChanged as $field) {
            if (! in_array($field, self::SHARED_IDENTITY_FIELDS, true)) {
                return false;
            }

            if ($field === 'phone' && $this->isGuardianHandoffPhoneEditable($user)) {
                continue;
            }

            if (! $this->isSharedIdentityFieldBlank($user, $field)) {
                return false;
            }
        }

        return true;
    }

    private function fieldIsBlank(User $user, string $field): bool
    {
        $value = $user->{$field};

        if ($field === 'date_of_birth') {
            return $value === null;
        }

        return $value === null || $value === '';
    }

    private function patientActorAuthorized(User $user, int $actorUserId): bool
    {
        if ($actorUserId === (int) $user->id) {
            return true;
        }

        return $this->guardianActorLinkedToTargetUser($actorUserId, (int) $user->id);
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

    private function isGuardianHandoffPhoneEditable(User $user): bool
    {
        if ($user->hasClaimedAccount()) {
            return false;
        }

        return $this->userHasGuardianLink($user);
    }

    private function userHasGuardianLink(User $user): bool
    {
        return GuardianPatient::query()
            ->join('patients', 'guardian_patients.patient_id', '=', 'patients.id')
            ->whereNull('guardian_patients.revoked_at')
            ->where('patients.user_id', $user->id)
            ->exists();
    }

    private function therapistLinkedToUser(int $therapistUserId, int $targetUserId): bool
    {
        return Patient::query()
            ->where('user_id', $targetUserId)
            ->where('therapist_id', $therapistUserId)
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCandidateUpdates(
        UpdateSharedPatientIdentityData $data,
        User $user,
        string $actorRole,
    ): array {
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

    /**
     * @param  array<string, mixed>  $candidateUpdates
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function resolveChangedFields(User $user, array $candidateUpdates): array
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

    private function valuesEqual(mixed $oldValue, mixed $newValue): bool
    {
        $oldNormalized = $oldValue === null || $oldValue === '' ? null : $oldValue;
        $newNormalized = $newValue === null || $newValue === '' ? null : $newValue;

        return $oldNormalized === $newNormalized;
    }

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changedFields
     */
    private function assertPhoneUnique(int $userId, array $changedFields): void
    {
        if (! array_key_exists('phone', $changedFields)) {
            return;
        }

        $newPhone = $changedFields['phone']['new'];

        if ($newPhone === null || $newPhone === '') {
            return;
        }

        $conflict = $this->patientSearchService->userByNormalizedPhone((string) $newPhone);

        if ($conflict !== null && (int) $conflict->id !== $userId) {
            throw ValidationException::withMessages([
                'phone' => PatientUniqueConstraint::phoneInUseByAnotherAccountMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changedFields
     */
    private function assertEmailUnique(int $userId, array $changedFields): void
    {
        if (! array_key_exists('email', $changedFields)) {
            return;
        }

        $newEmail = $changedFields['email']['new'];

        if ($newEmail === null || $newEmail === '') {
            return;
        }

        $conflict = User::query()
            ->where('email', $newEmail)
            ->where('id', '!=', $userId)
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages([
                'email' => PatientUniqueConstraint::emailInUseByAnotherAccountMessage(),
            ]);
        }
    }

    private function serializeAuditValue(mixed $value): mixed
    {
        if ($value instanceof Carbon) {
            return $value->format('Y-m-d');
        }

        return $value;
    }
}
