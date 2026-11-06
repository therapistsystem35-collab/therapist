<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Core\Support\RequestMemo;
use App\Domains\Notifications\Events\Clinical\ReportsAccessRequested;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Events\PatientLinkedToExistingTherapist;
use App\Domains\Patients\Events\PatientTherapistCountIncreased;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Exceptions\PatientContactRequiredException;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Exceptions\PatientLimitExceededException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Patients\Repositories\PatientFileNoRepository;
use App\Domains\Patients\Repositories\PatientRelationshipGuardRepository;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Support\AdminPatientListCacheInvalidator;
use App\Domains\Patients\Support\PatientPinOrder;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Patients\Support\PatientProfileSectionAttributes;
use App\Domains\Patients\Support\PhysioPatientListCacheInvalidator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistProfileUsageGuard;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PatientService
{
    public function __construct(
        private readonly PatientRepository $patientRepository,
        private readonly PatientFileNoRepository $fileNoRepository,
        private readonly PhysioPatientListRepository $listRepository,
        private readonly PatientRelationshipGuardRepository $guardRepository,
        private readonly AuditLogService $auditLogService,
        private readonly GuardianService $guardianService,
        private readonly NotificationService $notificationService,
        private readonly TherapistProfileUsageGuard $profileUsageGuard,
        private readonly RevokeUserSessionsAction $revokeUserSessionsAction,
    ) {}

    /**
     * @param  bool  $restoreRemovedFile  false: a removed (soft deleted) file of the same person stays removed
     *                                    and a new file is opened next to it. Online booking passes false so a
     *                                    file is only ever restored through restoreForTherapist(), by choice.
     * @param  bool  $requireContact  false: a new person may be created with no phone and no guardian. Only
     *                                online booking passes false, for a number that cannot be put on a
     *                                patient (it belongs to a staff account). The therapist adds one later.
     */
    public function createForTherapist(
        CreatePatientData $data,
        ?int $therapistId = null,
        ?int $existingUserId = null,
        bool $restoreRemovedFile = true,
        bool $requireContact = true,
    ): Patient {
        // Contact validation only applies when creating a brand-new user row.
        // When linking to an existing user the patient already has stored contact
        // info — re-validating would incorrectly block phone-less linking DTOs.
        if ($existingUserId === null && $requireContact) {
            $this->assertPatientContactPresent($data);
        }

        PatientPracticeSettingGuard::assertAtLeastOne(
            $data->isClinicPatient,
            $data->isPrivatePatient,
        );

        // Transaction boundary for patient onboarding (users + patients).
        // Ownership is expressed directly via patients.therapist_id; the
        // patient_therapist_visits pivot is no longer written for new records.
        //
        // Two paths:
        //   1. $existingUserId === null → create a fresh users row + a patients
        //      row for this therapist.
        //   2. $existingUserId !== null → therapist picked an existing user from
        //      the search dropdown; reuse that users row untouched and only
        //      create a patients row. Identity fields on users are NEVER
        //      modified by the therapist here.
        $auditContext = null;
        $linkNotificationContext = null;
        $patientLimitContext = null;

        $patient = $this->runCreateTransactionWithDeadlockRetry(
            function () use ($data, $therapistId, $existingUserId, $restoreRemovedFile, &$auditContext, &$linkNotificationContext, &$patientLimitContext): Patient {
                $patientLimitContext = null;

                // Serialize file_no generation for the full create transaction.
                $this->fileNoRepository->acquireFileNoGenerationLock();

                $resolvedTherapistUserId = $therapistId ?? $data->therapistUserId;

                if ($resolvedTherapistUserId <= 0) {
                    throw new RuntimeException('Therapist user could not be resolved for patient creation.');
                }

                if ($existingUserId !== null) {
                    $patientUser = User::query()->findOrFail($existingUserId);
                } else {
                    $email = trim((string) ($data->email ?? ''));

                    $patientUser = $this->patientRepository->createPatientUser([
                        'first_name' => $data->firstName,
                        'middle_name' => $data->middleName,
                        'last_name' => $data->lastName,
                        'email' => $email !== '' ? $email : null,
                        'phone' => $this->nullableNonEmptyString($data->phone),
                        'date_of_birth' => ($dateOfBirth = trim($data->dateOfBirth)) !== '' ? $dateOfBirth : null,
                        'gender' => ($gender = trim($data->gender)) !== '' ? $gender : null,
                        'password' => Str::password(40),
                        'role' => UserRole::Patient,
                        'is_active' => true,
                    ]);
                }

                // Respect the (user_id, therapist_id) unique constraint (live
                // rows only) even if the UI somehow bypasses the "My patient"
                // routing. By default a previously-unlinked (soft-deleted) row
                // is found with withTrashed() and restored instead of opening a
                // second file. With $restoreRemovedFile false it stays removed
                // and only a live row is reused.
                $previousPatientCount = $this->listRepository->countForTherapist($resolvedTherapistUserId);

                $alreadyLinked = $restoreRemovedFile
                    ? $this->patientRepository->findOrRestoreTherapistLink((int) $patientUser->id, $resolvedTherapistUserId)
                    : $this->patientRepository->findLiveTherapistLink((int) $patientUser->id, $resolvedTherapistUserId);

                if ($alreadyLinked !== null) {
                    $currentPatientCount = $this->listRepository->countForTherapist($resolvedTherapistUserId);

                    if ($currentPatientCount > $previousPatientCount) {
                        $patientLimitContext = [
                            'therapist_user_id' => $resolvedTherapistUserId,
                            'previous_count' => $previousPatientCount,
                            'current_count' => $currentPatientCount,
                        ];
                    }

                    return $this->patientRepository->findWithUser((int) $alreadyLinked->id);
                }

                $this->profileUsageGuard->assertCanAddPatient($resolvedTherapistUserId);

                $fileNo = $this->fileNoRepository->generateFileNo();

                // Capture first-relationship flag before the new row is inserted.
                $isFirstRelationship = ! Patient::query()
                    ->where('user_id', (int) $patientUser->id)
                    ->exists();

                $patient = $this->patientRepository->createPatientRecord([
                    'user_id' => $patientUser->id,
                    'therapist_id' => $resolvedTherapistUserId,
                    'file_no' => $fileNo,
                    'mother_name' => null,
                    'profession' => null,
                    'educational_level' => null,
                    'marital_status' => null,
                    'nb_children' => null,
                    'reffered_by' => null,
                    'first_visit_date' => null,
                    'note' => null,
                    'is_clinic_patient' => $data->isClinicPatient,
                    'is_private_patient' => $data->isPrivatePatient,
                ]);

                // Concurrent create raced past the pre-check; repository returned
                // the winner's row (wasRecentlyCreated = false). Match the
                // already-linked early return — do not re-run post-insert work.
                if (! $patient->wasRecentlyCreated) {
                    return $this->patientRepository->findWithUser((int) $patient->id);
                }

                $patientLimitContext = [
                    'therapist_user_id' => $resolvedTherapistUserId,
                    'previous_count' => $previousPatientCount,
                    'current_count' => $this->listRepository->countForTherapist($resolvedTherapistUserId),
                ];

                $reportsStatus = $this->resolveInitialReportsAccessStatus($isFirstRelationship, $patientUser);

                if ($reportsStatus !== PatientReportsAccessStatus::NotApplicable) {
                    $patient->forceFill([
                        'reports_access_status' => $reportsStatus->value,
                        'pending_since' => $reportsStatus === PatientReportsAccessStatus::Pending ? now() : null,
                    ])->save();
                }

                if ($this->hasCompleteGuardianSet($data)) {
                    $this->linkGuardianForPatient($data, $patient);
                }

                $auditContext = [
                    'patient' => $patient,
                    'file_no' => $fileNo,
                    'therapist_profile_id' => $this->therapistProfileIdForUser($resolvedTherapistUserId),
                    'reports_status' => $reportsStatus,
                    'is_clinic_patient' => $data->isClinicPatient,
                    'is_private_patient' => $data->isPrivatePatient,
                ];

                if ($existingUserId !== null && ! $isFirstRelationship) {
                    $linkNotificationContext = [
                        'patient_user_id' => (int) $patientUser->id,
                        'therapist_user_id' => $resolvedTherapistUserId,
                    ];
                }

                return $this->patientRepository->findWithUser((int) $patient->id);
            },
        );

        if ($patientLimitContext !== null) {
            event(new PatientTherapistCountIncreased(
                therapistUserId: $patientLimitContext['therapist_user_id'],
                previousCount: $patientLimitContext['previous_count'],
                currentCount: $patientLimitContext['current_count'],
            ));
        }

        if ($auditContext !== null) {
            $this->auditLogService->log(
                'patient.created',
                $auditContext['patient'],
                null,
                [],
                [
                    'file_no' => $auditContext['file_no'],
                    'therapist_profile_id' => $auditContext['therapist_profile_id'],
                    'is_clinic_patient' => $auditContext['is_clinic_patient'],
                    'is_private_patient' => $auditContext['is_private_patient'],
                ],
            );

            if ($auditContext['reports_status'] === PatientReportsAccessStatus::Approved) {
                $this->auditLogService->log(
                    'patient.reports_access_auto_approved',
                    $auditContext['patient'],
                );
            }

            if ($auditContext['reports_status'] === PatientReportsAccessStatus::Pending) {
                $this->notifyReportsAccessRequested(
                    $auditContext['patient'],
                    (int) $patient->therapist_id,
                );
            }
        }

        if ($linkNotificationContext !== null) {
            event(new PatientLinkedToExistingTherapist(
                patientUserId: $linkNotificationContext['patient_user_id'],
                therapistUserId: $linkNotificationContext['therapist_user_id'],
            ));
        }

        // Cache invalidation lives AFTER the transaction commits — a
        // rollback must never wipe a still-correct cached value.
        //
        //   * Per-therapist active count cache (60s TTL) — the new row
        //     bumps this therapist's active count by one.
        //   * Per-therapist inactive count cache (60s TTL) — busted in
        //     lockstep with the active key so the two stat cards on
        //     the patients list page can never disagree after a
        //     mutation, even though a newly created row only changes
        //     the active number.
        //   * Admin dashboard patient stats/total count (60s TTL) — keep
        //     admin list metrics in sync after physio-side creates.
        Cache::forget(PatientCaseMetricsRepository::openCaseCountKey((int) $patient->therapist_id));
        Cache::forget(PatientCaseMetricsRepository::closedCaseCountKey((int) $patient->therapist_id));
        AdminPatientListCacheInvalidator::forget();
        PhysioPatientListCacheInvalidator::forgetForTherapist((int) $patient->therapist_id);

        return $patient;
    }

    /**
     * Brings back one removed (soft deleted) file of this therapist exactly as it was, when the therapist
     * chose to. A restored file counts toward the plan patient limit like a new one, so the limit is checked
     * first, under the same lock that serialises creates. Guardian links removed with the file stay removed.
     *
     * Null when the file is gone, belongs to another therapist, or the person already has a live file here.
     *
     * @throws PatientLimitExceededException
     */
    public function restoreForTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        $countContext = null;

        $patient = $this->runCreateTransactionWithDeadlockRetry(
            function () use ($patientId, $therapistUserId, &$countContext): ?Patient {
                $countContext = null;

                $this->fileNoRepository->acquireFileNoGenerationLock();

                $removed = $this->patientRepository->findRemovedForTherapist($patientId, $therapistUserId);

                if ($removed === null
                    || $this->patientRepository->findLiveTherapistLink((int) $removed->user_id, $therapistUserId) !== null) {
                    return null;
                }

                $previousPatientCount = $this->listRepository->countForTherapist($therapistUserId);
                $this->profileUsageGuard->assertCanAddPatient($therapistUserId);

                $removed->restore();

                $countContext = [
                    'previous_count' => $previousPatientCount,
                    'current_count' => $this->listRepository->countForTherapist($therapistUserId),
                ];

                return $this->patientRepository->findWithUser((int) $removed->id);
            },
        );

        if ($patient === null) {
            return null;
        }

        event(new PatientTherapistCountIncreased(
            therapistUserId: $therapistUserId,
            previousCount: $countContext['previous_count'],
            currentCount: $countContext['current_count'],
        ));

        $this->auditLogService->log('patient.restored', $patient, null, [], ['file_no' => $patient->file_no]);

        Cache::forget(PatientCaseMetricsRepository::openCaseCountKey($therapistUserId));
        Cache::forget(PatientCaseMetricsRepository::closedCaseCountKey($therapistUserId));
        AdminPatientListCacheInvalidator::forget();
        PhysioPatientListCacheInvalidator::forgetForTherapist($therapistUserId);

        return $patient;
    }

    public function updateProfileDetails(
        Patient $patient,
        UpdatePatientProfileDetailsData $data,
        bool $skipUserIdentity = false,
    ): Patient {
        PatientPracticeSettingGuard::assertAtLeastOne(
            $data->isClinicPatient,
            $data->isPrivatePatient,
        );

        $attributes = [
            'file_no' => $data->fileNo,
            'mother_name' => $data->motherName,
            'profession' => $data->profession,
            'educational_level' => $data->educationalLevel,
            'marital_status' => $data->maritalStatus,
            'nb_children' => $data->nbChildren,
            'reffered_by' => $data->refferedBy,
            'first_visit_date' => $data->firstVisitDate,
            'note' => $data->note,
            'clinical_note' => $data->clinicalNote,
            'family_tel' => $data->familyTel,
            'father_name' => $data->fatherName,
            'diagnosis' => $data->diagnosis,
            'referred_date' => $data->referredDate,
            'emergency_contact_name' => $data->emergencyContactName,
            'emergency_contact_relation' => $data->emergencyContactRelation,
            'workplace' => $data->workplace,
            'work_phone' => $data->workPhone,
            'insurance_provider' => $data->insuranceProvider,
            'insurance_holder_name' => $data->insuranceHolderName,
            'insurance_phone' => $data->insurancePhone,
            'pmh' => $data->pmh,
            'family_history' => $data->familyHistory,
            'general_health_status' => $data->generalHealthStatus,
            'activities_personal' => $data->activitiesPersonal,
            'activities_work' => $data->activitiesWork,
            'activities_devices' => $data->activitiesDevices,
            'is_clinic_patient' => $data->isClinicPatient,
            'is_private_patient' => $data->isPrivatePatient,
        ];

        $originalPractice = [
            'is_clinic_patient' => (bool) $patient->is_clinic_patient,
            'is_private_patient' => (bool) $patient->is_private_patient,
        ];

        $updated = $this->patientRepository->updateProfileDetails($patient, $attributes);
        $this->forgetFindForTherapistMemo((int) $updated->id, (int) $updated->therapist_id);

        $this->auditPracticeSettingChangeIfNeeded(
            $updated,
            $originalPractice,
            [
                'is_clinic_patient' => $data->isClinicPatient,
                'is_private_patient' => $data->isPrivatePatient,
            ],
        );

        $user = $updated->user;
        if ($skipUserIdentity || $user === null) {
            return $updated->fresh(['user']);
        }

        $userUpdates = [
            'first_name' => $data->firstName,
            'middle_name' => $data->middleName,
            'last_name' => $data->lastName,
        ];

        $phone = trim($data->phone);
        if ($phone !== '') {
            $userUpdates['phone'] = $phone;
        }

        $dateOfBirth = trim($data->dateOfBirth);
        if ($dateOfBirth !== '') {
            $userUpdates['date_of_birth'] = $dateOfBirth;
        }

        $gender = trim($data->gender);
        if ($gender !== '') {
            $userUpdates['gender'] = $gender;
        }

        // users.email guard — therapists may ADD an email when one is
        // missing, but they must never overwrite an existing email
        // (which may already be in use as a login credential in Phase 2).
        //
        // Rules enforced here, in order:
        //   1. The DTO must carry a non-blank email string.
        //   2. The current users.email must be null. Any non-null value
        //      is owned by the patient or admin flow; silently ignore.
        //   3. No other users row may already use that email
        //      (uniqueness). On violation, silently skip the write —
        //      this is the server-side defense in depth. The client
        //      validation layer surfaces this case as a form error
        //      before the request ever reaches the service.
        $candidateEmail = trim((string) ($data->email ?? ''));
        if (
            $candidateEmail !== ''
            && $user->email === null
            && ! $this->emailTakenByAnotherUser($candidateEmail, (int) $user->id)
        ) {
            $userUpdates['email'] = $candidateEmail;
        }

        $user->update($userUpdates);

        return $updated->fresh(['user']);
    }

    public function updateProfileAttributes(Patient $patient, array $attributes): Patient
    {
        $allowed = PatientProfileSectionAttributes::onlyAllowed($attributes);

        if ($allowed === []) {
            return $patient->fresh(['user']) ?? $patient;
        }

        $touchesPracticeSetting = array_key_exists('is_clinic_patient', $allowed)
            || array_key_exists('is_private_patient', $allowed);

        $originalPractice = [
            'is_clinic_patient' => (bool) $patient->is_clinic_patient,
            'is_private_patient' => (bool) $patient->is_private_patient,
        ];

        if ($touchesPracticeSetting) {
            $nextClinic = array_key_exists('is_clinic_patient', $allowed)
                ? (bool) $allowed['is_clinic_patient']
                : $originalPractice['is_clinic_patient'];
            $nextPrivate = array_key_exists('is_private_patient', $allowed)
                ? (bool) $allowed['is_private_patient']
                : $originalPractice['is_private_patient'];

            PatientPracticeSettingGuard::assertAtLeastOne($nextClinic, $nextPrivate);

            $allowed['is_clinic_patient'] = $nextClinic;
            $allowed['is_private_patient'] = $nextPrivate;
        }

        $updated = $this->patientRepository->updateProfileDetails($patient, $allowed);
        $this->forgetFindForTherapistMemo((int) $updated->id, (int) $updated->therapist_id);

        if ($touchesPracticeSetting) {
            $this->auditPracticeSettingChangeIfNeeded(
                $updated,
                $originalPractice,
                [
                    'is_clinic_patient' => (bool) $allowed['is_clinic_patient'],
                    'is_private_patient' => (bool) $allowed['is_private_patient'],
                ],
            );
        }

        return $updated->fresh(['user']);
    }

    public function updateSleepPattern(Patient $patient, ?string $sleepPattern): Patient
    {
        $normalized = $this->normalizeOptionalClinicalText($sleepPattern);

        $updated = $this->patientRepository->updateProfileDetails($patient, [
            'sleep_pattern' => $normalized,
        ]);
        $this->forgetFindForTherapistMemo((int) $updated->id, (int) $updated->therapist_id);

        $this->auditLogService->log(
            'patient.sleep_pattern.updated',
            $updated,
            auth()->id() !== null ? (int) auth()->id() : null,
        );

        return $updated->fresh(['user']) ?? $updated;
    }

    private function normalizeOptionalClinicalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array{is_clinic_patient: bool, is_private_patient: bool}  $original
     * @param  array{is_clinic_patient: bool, is_private_patient: bool}  $next
     */
    private function auditPracticeSettingChangeIfNeeded(
        Patient $patient,
        array $original,
        array $next,
    ): void {
        if (
            $original['is_clinic_patient'] === $next['is_clinic_patient']
            && $original['is_private_patient'] === $next['is_private_patient']
        ) {
            return;
        }

        $this->auditLogService->log(
            'patient.practice_setting.changed',
            $patient,
            auth()->id() !== null ? (int) auth()->id() : null,
            $original,
            $next,
        );
    }

    /**
     * Uniqueness check used by the email-add guard above. Lives in the
     * Service layer (not in the controller) so the rule cannot be
     * bypassed by anything calling the service directly.
     */
    private function emailTakenByAnotherUser(string $email, int $excludeUserId): bool
    {
        return DB::table('users')
            ->where('email', $email)
            ->where('id', '!=', $excludeUserId)
            ->exists();
    }

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        $memoKey = "patient.findForTherapist.{$patientId}.{$therapistUserId}";

        return RequestMemo::remember(
            $memoKey,
            fn (): ?Patient => $this->patientRepository->findForTherapist($patientId, $therapistUserId),
        );
    }

    public function forgetFindForTherapistMemo(int $patientId, int $therapistUserId): void
    {
        RequestMemo::forget("patient.findForTherapist.{$patientId}.{$therapistUserId}");
    }

    public function nextUpcomingAppointment(Patient $patient): ?AppointmentSchedule
    {
        return $this->patientRepository->nextUpcomingAppointment($patient);
    }

    public function healthProfileRecordCount(Patient $patient): int
    {
        return $this->patientRepository->healthProfileRecordCount($patient);
    }

    /** False while clinical data or a claimed portal account keeps the patient on the therapist's list. */
    public function canUnlinkFromTherapist(int $patientId): bool
    {
        try {
            $this->guardRepository->assertUnlinkAllowed($patientId);
        } catch (PatientHasClinicalDataException|PatientHasClaimedAccountException) {
            return false;
        }

        return true;
    }

    public function deactivatePatient(int $patientId, int $therapistUserId): void
    {
        $patient = $this->patientRepository->findByOwningTherapist($patientId, $therapistUserId);
        abort_unless($patient !== null, 403);

        // Relationship flag (admin/physio relationship enablement).
        $patient->forceFill(['is_active' => false])->save();
        $this->forgetFindForTherapistMemo((int) $patient->id, (int) $patient->therapist_id);

        if ((bool) $patient->is_pinned) {
            PatientPinOrder::clearAndRecompact($patient->fresh() ?? $patient);
        }

        // Account flag — drives login, panel middleware, and admin Account status.
        // Mirrors TherapistService::toggleTherapistStatus().
        $patient->load('user');
        $user = $patient->user;
        $wasActive = $user !== null && (bool) $user->is_active;
        $user?->update(['is_active' => false]);

        $revokedSessionCount = 0;
        if ($wasActive && $user !== null) {
            $revokedSessionCount = $this->revokeUserSessionsAction->execute(
                $user->fresh(),
                rotateRememberToken: true,
            );
        }

        $this->auditLogService->log(
            'patient.deactivated',
            $patient,
            auth()->id() !== null ? (int) auth()->id() : null,
            [],
            ['revoked_session_count' => $revokedSessionCount],
        );

        PhysioPatientListCacheInvalidator::forgetForTherapist($therapistUserId);
    }

    public function reactivatePatient(int $patientId, int $therapistUserId): void
    {
        $patient = $this->patientRepository->findByOwningTherapist($patientId, $therapistUserId);
        abort_unless($patient !== null, 403);

        $patient->forceFill(['is_active' => true])->save();
        $this->forgetFindForTherapistMemo((int) $patient->id, (int) $patient->therapist_id);

        $patient->load('user');
        $patient->user?->update(['is_active' => true]);

        $this->auditLogService->log('patient.reactivated', $patient);

        PhysioPatientListCacheInvalidator::forgetForTherapist($therapistUserId);
    }

    public function hasClinicalData(int $patientId): bool
    {
        return $this->guardRepository->hasClinicalData($patientId);
    }

    public function describeRelationshipClinicalData(int $patientId): \App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts
    {
        return $this->guardRepository->describeRelationshipClinicalData($patientId);
    }

    private function therapistProfileIdForUser(int $therapistUserId): int
    {
        return (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function runCreateTransactionWithDeadlockRetry(callable $callback): mixed
    {
        $attempts = 0;
        $maxAttempts = 3;

        while (true) {
            $attempts++;

            try {
                return DB::transaction($callback);
            } catch (QueryException $e) {
                if ($attempts >= $maxAttempts || ! $this->isRetryableConcurrencyFailure($e)) {
                    throw $e;
                }
            }
        }
    }

    private function isRetryableConcurrencyFailure(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? '');

        return $sqlState === '40P01' || $sqlState === '40001';
    }

    private function assertPatientContactPresent(CreatePatientData $data): void
    {
        if ($this->hasPatientPhone($data->phone) || $this->hasCompleteGuardianSet($data)) {
            return;
        }

        throw new PatientContactRequiredException;
    }

    private function hasPatientPhone(?string $phone): bool
    {
        return trim((string) ($phone ?? '')) !== '';
    }

    private function hasCompleteGuardianSet(CreatePatientData $data): bool
    {
        return $this->guardianFieldFilled($data->guardianFirstName)
            && $this->guardianFieldFilled($data->guardianLastName)
            && $this->guardianFieldFilled($data->guardianPhone)
            && $this->guardianFieldFilled($data->guardianRelationship);
    }

    private function guardianFieldFilled(?string $value): bool
    {
        return trim((string) ($value ?? '')) !== '';
    }

    private function nullableNonEmptyString(?string $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }

    private function resolveInitialReportsAccessStatus(bool $isFirstRelationship, User $patientUser): PatientReportsAccessStatus
    {
        if ($isFirstRelationship) {
            return PatientReportsAccessStatus::Approved;
        }

        if ($patientUser->hasClaimedAccount()) {
            return PatientReportsAccessStatus::Pending;
        }

        return PatientReportsAccessStatus::NotApplicable;
    }

    private function linkGuardianForPatient(CreatePatientData $data, Patient $patient): void
    {
        $resolution = $this->guardianService->resolveOrCreateGuardian(
            trim((string) $data->guardianFirstName),
            trim((string) $data->guardianLastName),
            trim((string) $data->guardianPhone),
        );

        $link = $this->guardianService->linkGuardianToPatient(
            $resolution->userId,
            (int) $patient->id,
            trim((string) $data->guardianRelationship),
        );

        if ($link->wasRecentlyCreated) {
            $this->auditLogService->log(
                'patient.guardian_linked',
                $patient,
                null,
                [],
                [
                    'patient_id' => (int) $patient->id,
                    'guardian_user_id' => $resolution->userId,
                    'relationship' => trim((string) $data->guardianRelationship),
                    'guardian_was_existing' => $resolution->wasExisting,
                ],
            );
        }
    }

    private function resolveActivationPhoneForCreation(CreatePatientData $data): ?string
    {
        $phone = trim((string) ($data->phone ?? ''));

        if ($phone !== '') {
            return $phone;
        }

        if ($this->hasCompleteGuardianSet($data)) {
            return trim((string) $data->guardianPhone);
        }

        return null;
    }

    private function notifyReportsAccessRequested(Patient $patient, int $therapistUserId): void
    {
        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $patient->loadMissing('user');

        $this->notificationService->notify(new ReportsAccessRequested(
            therapistUserId: $therapistUserId,
            fromUserId: $fromUserId,
            patientName: $patient?->fullName() ?? '',
        ));
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
