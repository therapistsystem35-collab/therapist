<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Interface\Services\IPatientIdentityService;
use App\Domains\Patients\Interface\Services\IPatientSearchService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class PatientIdentityService implements IPatientIdentityService
{
    private const PHONE_GRACE_HOURS = 2;

    /** @var list<string> */
    private const SHARED_IDENTITY_FIELDS = [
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

    /** @var list<string> */
    private const THERAPIST_POST_CREATION_LOCKED_FIELDS = [
        'first_name',
        'last_name',
        'middle_name',
        'date_of_birth',
        'gender',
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
        ?int $therapistPatientRecordId = null,
    ): User {
        $user = User::query()->findOrFail($userId);

        $candidateUpdates = $this->buildCandidateUpdates($data, $user, $actorRole);

        if ($candidateUpdates !== []) {
            $this->assertActorAuthorized(
                $user,
                $actorUserId,
                $actorRole,
                $candidateUpdates,
                $therapistPatientRecordId,
            );
        }

        $changedFields = $this->resolveChangedFields($user, $candidateUpdates);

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

            $user->forceFill(array_map(
                static fn (array $values): mixed => $values['new'],
                $changedFields,
            ))->save();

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

    public function isWithinTherapistPhoneGraceWindow(Patient $patient): bool
    {
        $createdAt = $patient->created_at;

        if ($createdAt === null) {
            return false;
        }

        return now()->lte($createdAt->copy()->addHours(self::PHONE_GRACE_HOURS));
    }

    /**
     * @param  array<string, mixed>  $candidateUpdates
     */
    private function assertActorAuthorized(
        User $user,
        int $actorUserId,
        string $actorRole,
        array $candidateUpdates,
        ?int $therapistPatientRecordId,
    ): void {
        $role = UserRole::tryFrom($actorRole);

        abort_unless($role !== null, Response::HTTP_FORBIDDEN);

        $authorized = match ($role) {
            UserRole::Admin => true,
            UserRole::Patient => $this->patientActorAuthorized($user, $actorUserId),
            UserRole::Therapist => $this->therapistCanUpdateFields(
                $user,
                $actorUserId,
                $candidateUpdates,
                $therapistPatientRecordId,
            ),
            default => false,
        };

        abort_unless($authorized, Response::HTTP_FORBIDDEN);
    }

    /**
     * @param  array<string, mixed>  $candidateUpdates
     */
    private function therapistCanUpdateFields(
        User $user,
        int $actorUserId,
        array $candidateUpdates,
        ?int $therapistPatientRecordId,
    ): bool {
        if (! $this->therapistLinkedToUser($actorUserId, (int) $user->id)) {
            return false;
        }

        foreach (array_keys($candidateUpdates) as $field) {
            if ($field === 'phone') {
                if ($therapistPatientRecordId === null) {
                    return false;
                }

                $patient = Patient::query()->find($therapistPatientRecordId);

                if ($patient === null || (int) $patient->user_id !== (int) $user->id) {
                    return false;
                }

                if (! $this->therapistOwnsPatientRecord($actorUserId, $patient)) {
                    return false;
                }

                if (! $this->isWithinTherapistPhoneGraceWindow($patient)) {
                    return false;
                }

                continue;
            }

            if (in_array($field, self::THERAPIST_POST_CREATION_LOCKED_FIELDS, true)) {
                return false;
            }
        }

        return true;
    }

    private function therapistOwnsPatientRecord(int $therapistUserId, Patient $patient): bool
    {
        $therapistProfileId = (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');

        return $therapistProfileId > 0 && (int) $patient->therapist_id === $therapistProfileId;
    }

    private function patientActorAuthorized(User $user, int $actorUserId): bool
    {
        if ($actorUserId === (int) $user->id) {
            return true;
        }

        return GuardianPatient::query()
            ->join('patients', 'guardian_patients.patient_id', '=', 'patients.id')
            ->where('guardian_patients.guardian_user_id', $actorUserId)
            ->where('patients.user_id', $user->id)
            ->exists();
    }

    private function therapistLinkedToUser(int $therapistUserId, int $targetUserId): bool
    {
        $therapistProfileId = (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');

        if ($therapistProfileId === 0) {
            return false;
        }

        return Patient::query()
            ->where('user_id', $targetUserId)
            ->where('therapist_id', $therapistProfileId)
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
                'phone' => 'Phone already in use by another account.',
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
                'email' => 'Email already in use by another account.',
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
