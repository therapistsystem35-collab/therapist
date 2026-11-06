<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientUniqueConstraint;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use App\Domains\Users\Support\UserCredentialGuard;
use App\Domains\Users\Support\UserPhoneComparableQuery;
use App\Domains\Users\Support\UserPhoneNormalized;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class PatientRepository
{
    public function __construct(
        private readonly UserService $userService,
    ) {}

    public function findByOwningTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        return Patient::query()
            ->whereKey($patientId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        return Patient::query()
            ->with('user')
            ->whereKey($patientId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function listActiveGuardianLinksForPatient(int $patientId): SupportCollection
    {
        if ($patientId <= 0) {
            return collect();
        }

        return GuardianPatient::query()
            ->active()
            ->where('patient_id', $patientId)
            ->with('guardianUser')
            ->orderBy('created_at')
            ->get();
    }

    public function firstActiveGuardianLinkForPatient(int $patientId): ?GuardianPatient
    {
        if ($patientId <= 0) {
            return null;
        }

        return GuardianPatient::query()
            ->active()
            ->where('patient_id', $patientId)
            ->with('guardianUser')
            ->orderBy('created_at')
            ->first();
    }

    public function therapistLinkExists(
        int $userId,
        int $therapistUserId,
        bool $withoutGlobalScopes = false,
    ): bool {
        $query = $withoutGlobalScopes
            ? Patient::withoutGlobalScopes()
            : Patient::query();

        return $query
            ->where('user_id', $userId)
            ->where('therapist_id', $therapistUserId)
            ->exists();
    }

    public function therapistOwnsPatient(int $patientId, int $therapistUserId): bool
    {
        if ($patientId <= 0 || $therapistUserId <= 0) {
            return false;
        }

        return Patient::query()
            ->whereKey($patientId)
            ->where('therapist_id', $therapistUserId)
            ->exists();
    }

    public function findOrRestoreTherapistLink(int $userId, int $therapistUserId): ?Patient
    {
        // A live file wins over a removed one: since online booking can open a new file next to a removed
        // one, a person may have several rows here, only one of them live (patients_user_therapist_unique).
        $patient = Patient::withTrashed()
            ->where('user_id', $userId)
            ->where('therapist_id', $therapistUserId)
            ->orderByRaw('deleted_at is null desc')
            ->orderByDesc('id')
            ->first();

        if ($patient === null) {
            return null;
        }

        if ($patient->trashed()) {
            $patient->restore();
        }

        return $patient;
    }

    public function findLiveTherapistLink(int $userId, int $therapistUserId): ?Patient
    {
        return Patient::query()
            ->where('user_id', $userId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findRemovedForTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        return Patient::onlyTrashed()
            ->whereKey($patientId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function createPatientUser(array $attributes): User
    {
        $phone = trim((string) ($attributes['phone'] ?? ''));
        $phone = $phone !== '' ? $phone : null;
        $attributes['phone'] = $phone;

        $email = trim((string) ($attributes['email'] ?? ''));
        $email = $email !== '' ? $email : null;
        $attributes['email'] = $email;

        $existing = null;

        if ($phone !== null) {
            $comparable = UserPhoneNormalized::fromRawPhone($phone);

            if ($comparable !== null) {
                $existing = User::query()->where('phone_normalized', $comparable)->first();

                if ($existing === null) {
                    // Temporary migration-to-backfill fallback; remove after production is fully backfilled.
                    $existing = UserPhoneComparableQuery::firstNullComparableMatch(
                        User::query(),
                        $comparable,
                    );
                }
            }

            if ($existing === null) {
                $existing = User::query()->where('phone', $phone)->first();
            }
        }

        if ($existing !== null) {
            return $existing;
        }

        if ($phone !== null && UserCredentialGuard::phoneIsReserved($phone)) {
            throw new RuntimeException(PatientUniqueConstraint::phoneAlreadyRegisteredMessage());
        }

        if ($email !== null && UserCredentialGuard::emailIsReserved($email)) {
            throw new RuntimeException(PatientUniqueConstraint::emailAlreadyRegisteredMessage());
        }

        $attributes['password'] = Hash::make((string) $attributes['password']);
        unset($attributes['role']);

        try {
            return DB::transaction(function () use ($attributes): User {
                $user = User::create($attributes);
                $this->userService->assignRole($user, UserRole::Patient);

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_PHONE) && $phone !== null) {
                $winner = User::query()->where('phone', $phone)->first();

                if ($winner !== null) {
                    return $winner;
                }

                throw new RuntimeException(PatientUniqueConstraint::phoneAlreadyRegisteredMessage());
            }

            if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_EMAIL)) {
                throw new RuntimeException(PatientUniqueConstraint::emailAlreadyRegisteredMessage());
            }

            throw $exception;
        }
    }

    public function createPatientRecord(array $attributes): Patient
    {
        try {
            // Nested transaction → savepoint when already inside createForTherapist's
            // DB::transaction(). Postgres aborts the whole txn on 23505 unless the
            // failed INSERT is isolated to a savepoint we can roll back.
            return DB::transaction(fn (): Patient => Patient::create($attributes));
        } catch (UniqueConstraintViolationException $exception) {
            if (! PatientUniqueConstraint::is($exception, PatientUniqueConstraint::PATIENTS_USER_THERAPIST)) {
                throw $exception;
            }

            $existing = $this->findOrRestoreTherapistLink(
                (int) $attributes['user_id'],
                (int) $attributes['therapist_id'],
            );

            if ($existing === null) {
                throw $exception;
            }

            return $existing;
        }
    }

    public function findWithUser(int $patientId): Patient
    {
        return Patient::query()
            ->with('user')
            ->whereKey($patientId)
            ->firstOrFail();
    }

    /** The earliest visit from today on that is not cancelled. */
    public function nextUpcomingAppointment(Patient $patient): ?AppointmentSchedule
    {
        return $patient->appointments()
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->whereDate('date', '>=', now()->toDateString())
            ->orderBy('date')
            ->orderBy('time')
            ->first();
    }

    /** Medical history, rehab, surgery and document rows of the health profile. */
    public function healthProfileRecordCount(Patient $patient): int
    {
        return $patient->medicalHistory()->count()
            + $patient->previousRehabilation()->count()
            + $patient->surgicalHistory()->count()
            + $patient->documents()->count();
    }

    public function updateProfileDetails(Patient $patient, array $attributes): Patient
    {
        $patient->update($attributes);

        return $patient->fresh(['user']);
    }
}
