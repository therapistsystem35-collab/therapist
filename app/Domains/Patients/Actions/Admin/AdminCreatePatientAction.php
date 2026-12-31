<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Admin;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Jobs\SendLoginReadyWhatsAppJob;
use App\Core\Support\BlankToNull;
use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Events\PatientLinkedToExistingTherapist;
use App\Domains\Patients\Events\PatientTherapistCountIncreased;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Patients\Repositories\PatientFileNoRepository;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Services\PatientCreationSteps;
use App\Domains\Patients\Support\AdminPatientListCacheInvalidator;
use App\Domains\Patients\Support\PatientPracticeSettingGuard;
use App\Domains\Patients\Support\PhysioPatientListCacheInvalidator;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistProfileUsageGuard;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameCasing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class AdminCreatePatientAction
{
    public function __construct(
        private readonly PatientCreationSteps $steps,
        private readonly PatientRepository $patientRepository,
        private readonly PatientFileNoRepository $fileNoRepository,
        private readonly PhysioPatientListRepository $listRepository,
        private readonly AuditLogService $auditLogService,
        private readonly TherapistProfileUsageGuard $profileUsageGuard,
    ) {}

    public function execute(AdminCreatePatientData $data): User
    {
        $this->steps->validatePhones($data);
        // Contact validation only applies when creating a brand-new user row.
        // When re-linking an existing user via existingUserId the contact info
        // is already stored on the users row — the DTO phone may legitimately
        // be null and should not block the operation.
        if ($data->existingUserId === null) {
            $this->steps->assertContactPresent($data);
        }

        PatientPracticeSettingGuard::assertAtLeastOne(
            $data->isClinicPatient,
            $data->isPrivatePatient,
        );

        $data = new AdminCreatePatientData(
            phone: $data->phone,
            firstName: NameCasing::format($data->firstName) ?? $data->firstName,
            lastName: NameCasing::format($data->lastName) ?? $data->lastName,
            middleName: NameCasing::format($data->middleName),
            dateOfBirth: $data->dateOfBirth,
            gender: $data->gender,
            email: $data->email,
            therapistProfileId: $data->therapistProfileId,
            existingUserId: $data->existingUserId,
            guardianFirstName: NameCasing::format($data->guardianFirstName),
            guardianLastName: NameCasing::format($data->guardianLastName),
            guardianPhone: $data->guardianPhone,
            guardianRelationship: $data->guardianRelationship,
            password: $data->password,
            guardianConfirmed: $data->guardianConfirmed,
            isClinicPatient: $data->isClinicPatient,
            isPrivatePatient: $data->isPrivatePatient,
        );

        $auditContext = null;
        $linkNotificationContext = null;
        $patientLimitContext = null;

        $patientUser = $this->steps->runCreateTransaction(
            function () use ($data, &$auditContext, &$linkNotificationContext, &$patientLimitContext): User {
                $patientLimitContext = null;

                // Serialize file_no generation for the full create transaction.
                $this->fileNoRepository->acquireFileNoGenerationLock();

                if ($data->existingUserId !== null) {
                    $patientUser = User::query()->findOrFail($data->existingUserId);
                } else {
                    $email = trim((string) ($data->email ?? ''));

                    $patientUser = $this->patientRepository->createPatientUser([
                        'first_name' => $data->firstName,
                        'middle_name' => $data->middleName,
                        'last_name' => $data->lastName,
                        'email' => $email !== '' ? $email : null,
                        'phone' => BlankToNull::string($data->phone),
                        'date_of_birth' => $data->dateOfBirth,
                        'gender' => strtolower($data->gender),
                        'password' => Str::password(40),
                        'role' => UserRole::Patient,
                        'is_active' => true,
                    ]);
                }

                $therapistProfileId = (int) ($data->therapistProfileId ?? 0);

                if ($therapistProfileId <= 0) {
                    throw new RuntimeException('A therapist must be assigned before creating a patient.');
                }

                $therapistUserId = (int) TherapistProfile::query()
                    ->whereKey($therapistProfileId)
                    ->value('user_id');

                if ($therapistUserId <= 0) {
                    throw new RuntimeException('Therapist profile could not be resolved to a user account.');
                }

                $previousPatientCount = $this->listRepository->countForTherapist($therapistUserId);

                $alreadyLinked = $this->patientRepository->findOrRestoreTherapistLink(
                    (int) $patientUser->id,
                    $therapistUserId,
                );

                if ($alreadyLinked !== null) {
                    $currentPatientCount = $this->listRepository->countForTherapist($therapistUserId);

                    if ($currentPatientCount > $previousPatientCount) {
                        $patientLimitContext = [
                            'therapist_user_id' => $therapistUserId,
                            'previous_count' => $previousPatientCount,
                            'current_count' => $currentPatientCount,
                        ];
                    }

                    return $patientUser;
                }

                $this->profileUsageGuard->assertCanAddPatient(
                    $therapistUserId,
                    TherapistProfileUsageGuard::AUDIENCE_ADMIN,
                );

                $fileNo = $this->fileNoRepository->generateFileNo();

                // Capture first-relationship flag before the new row is inserted.
                $isFirstRelationship = ! Patient::query()
                    ->where('user_id', (int) $patientUser->id)
                    ->exists();

                $patient = $this->patientRepository->createPatientRecord([
                    'user_id' => $patientUser->id,
                    'therapist_id' => $therapistUserId,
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
                // the winner's row. Match the already-linked early return.
                if (! $patient->wasRecentlyCreated) {
                    return $patientUser;
                }

                $patientLimitContext = [
                    'therapist_user_id' => $therapistUserId,
                    'previous_count' => $previousPatientCount,
                    'current_count' => $this->listRepository->countForTherapist($therapistUserId),
                ];

                $reportsStatus = PatientReportsAccessStatus::initialFor($isFirstRelationship, $patientUser);

                if ($reportsStatus !== PatientReportsAccessStatus::NotApplicable) {
                    $patient->forceFill([
                        'reports_access_status' => $reportsStatus->value,
                        'pending_since' => $reportsStatus === PatientReportsAccessStatus::Pending ? now() : null,
                    ])->save();
                }

                if ($this->steps->hasCompleteGuardianSet($data)) {
                    $this->steps->linkGuardian($data, $patient);
                }

                DB::table('patient_therapist_visits')->insert([
                    'patient_id' => $patient->id,
                    'therapist_id' => $therapistUserId,
                    'first_visited_at' => now(),
                    'last_visited_at' => now(),
                    'visits_count' => 1,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                Cache::forget(PatientCaseMetricsRepository::openCaseCountKey($therapistUserId));
                Cache::forget(PatientCaseMetricsRepository::closedCaseCountKey($therapistUserId));
                AdminPatientListCacheInvalidator::forget();
                PhysioPatientListCacheInvalidator::forgetForTherapist($therapistUserId);

                $auditContext = [
                    'patient' => $patient,
                    'file_no' => $fileNo,
                    'therapist_profile_id' => $therapistProfileId,
                    'reports_status' => $reportsStatus,
                    'is_clinic_patient' => $data->isClinicPatient,
                    'is_private_patient' => $data->isPrivatePatient,
                ];

                if ($data->existingUserId !== null && ! $isFirstRelationship) {
                    $linkNotificationContext = [
                        'patient_user_id' => (int) $patientUser->id,
                        'therapist_user_id' => $therapistUserId,
                    ];
                }

                return $patientUser;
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
            /** @var Patient $createdPatient */
            $createdPatient = $auditContext['patient'];

            $this->auditLogService->log(
                AuditAction::PatientCreated,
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
                    AuditAction::PatientReportsAccessAutoApproved,
                    $auditContext['patient'],
                );
            }

            $this->steps->notifyPatientCreated($auditContext['patient'], (int) $createdPatient->therapist_id);

            if ($auditContext['reports_status'] === PatientReportsAccessStatus::Pending) {
                $this->steps->notifyReportsAccessRequested(
                    $auditContext['patient'],
                    (int) $createdPatient->therapist_id,
                );
            }
        }

        if ($linkNotificationContext !== null) {
            event(new PatientLinkedToExistingTherapist(
                patientUserId: $linkNotificationContext['patient_user_id'],
                therapistUserId: $linkNotificationContext['therapist_user_id'],
            ));
        }

        if ($data->existingUserId === null && $auditContext !== null) {
            $adminPassword = trim((string) ($data->password ?? ''));

            if ($adminPassword !== '') {
                $patientUser->update([
                    'password' => Hash::make($adminPassword),
                    'portal_enabled_at' => now(),
                ]);

                $this->auditLogService->log(
                    AuditAction::PatientCreatedWithAdminPassword,
                    $patientUser,
                    null,
                    [],
                    ['user_id' => (int) $patientUser->id],
                );

                SendLoginReadyWhatsAppJob::dispatch((int) $patientUser->id)->afterCommit();
            }
        }

        return $patientUser;
    }
}
