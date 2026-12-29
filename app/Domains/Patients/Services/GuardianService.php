<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Patients\DTO\GuardianResolutionData;
use App\Domains\Patients\Exceptions\GuardianPhoneRefusedException;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\PhoneE164Normalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GuardianService
{
    public function __construct(
        private readonly PatientSearchService $patientSearchService,
        private readonly PatientRepository $patientRepository,
        private readonly PhoneE164Normalizer $phoneNormalizer,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * A therapist adds a guardian to their own patient: the guardian account is found by phone (or made), then
     * linked once. A new link is audited; linking the same guardian again changes nothing. The patient's own
     * number is refused.
     *
     * @throws GuardianPhoneRefusedException
     */
    public function addGuardianToPatient(
        Patient $patient,
        string $firstName,
        string $lastName,
        string $phone,
        string $relationship,
        bool $confirmed,
        int $actorUserId,
    ): GuardianPatient {
        return DB::transaction(function () use ($patient, $firstName, $lastName, $phone, $relationship, $confirmed, $actorUserId): GuardianPatient {
            $resolution = $this->resolveOrCreateGuardian(trim($firstName), trim($lastName), trim($phone), $confirmed);

            if ($resolution->userId === (int) $patient->user_id) {
                throw GuardianPhoneRefusedException::self();
            }

            $link = $this->linkGuardianToPatient($resolution->userId, (int) $patient->id, $relationship);

            if ($link->wasRecentlyCreated) {
                $this->audit->log(AuditAction::PatientGuardianLinked, $patient, $actorUserId, [], [
                    'patient_id' => (int) $patient->id,
                    'guardian_user_id' => $resolution->userId,
                    'relationship' => $relationship,
                    'guardian_was_existing' => $resolution->wasExisting,
                ]);
            }

            return $link;
        });
    }

    /**
     * A therapist removes a guardian from their own patient: the link is revoked, not deleted, so the history
     * stays, and the removal is audited.
     */
    public function removeGuardianFromPatient(GuardianPatient $link, Patient $patient, int $actorUserId): void
    {
        DB::transaction(function () use ($link, $patient, $actorUserId): void {
            $link->markRevoked($actorUserId, 'removed_by_therapist');
            $this->audit->log(AuditAction::PatientGuardianRelationshipRemoved, $patient, $actorUserId, [
                'guardian_user_id' => (int) $link->guardian_user_id,
                'patient_id' => (int) $patient->id,
                'relationship' => $link->relationship,
            ], []);
        });
    }

    public function resolveOrCreateGuardian(
        string $firstName,
        string $lastName,
        string $phone,
        bool $confirmed = false,
    ): GuardianResolutionData {
        $existing = $this->patientSearchService->userByNormalizedPhone($phone);

        if ($existing !== null) {
            // A number somebody already uses is never linked silently: a mistyped digit would give a
            // stranger access to the patient.
            if ($existing->role !== UserRole::Patient) {
                throw GuardianPhoneRefusedException::notAllowed();
            }

            if (! $confirmed && ! $this->sameName($existing, $firstName, $lastName)) {
                throw GuardianPhoneRefusedException::otherPerson();
            }

            return new GuardianResolutionData(
                userId: (int) $existing->id,
                wasExisting: true,
                existingFullName: $existing?->fullName() ?? '',
            );
        }

        $trimmedPhone = trim($phone);
        $normalizedPhone = $this->phoneNormalizer->format($trimmedPhone) ?? $trimmedPhone;

        $guardianUser = $this->patientRepository->createPatientUser([
            'first_name' => trim($firstName),
            'middle_name' => null,
            'last_name' => trim($lastName),
            'email' => null,
            'phone' => $normalizedPhone,
            'date_of_birth' => null,
            'gender' => null,
            'password' => Str::password(40),
            'role' => UserRole::Patient,
            'is_active' => true,
        ]);

        return new GuardianResolutionData(
            userId: (int) $guardianUser->id,
            wasExisting: false,
            existingFullName: null,
        );
    }

    private function sameName(User $user, string $firstName, string $lastName): bool
    {
        $fold = static fn (string $value): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));

        return $fold($user->first_name.' '.$user->last_name) === $fold($firstName.' '.$lastName);
    }

    public function linkGuardianToPatient(
        int $guardianUserId,
        int $patientId,
        string $relationship,
    ): GuardianPatient {
        $existing = GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $guardianUserId)
            ->where('patient_id', $patientId)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return GuardianPatient::query()->create([
            'guardian_user_id' => $guardianUserId,
            'patient_id' => $patientId,
            'relationship' => $relationship,
        ]);
    }
}
