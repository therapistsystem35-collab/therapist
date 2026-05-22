<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PatientService implements IPatientService
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
    ) {}

    public function createForTherapist(CreatePatientData $data): Patient
    {
        // Transaction boundary for patient onboarding (users + patients).
        // Ownership is now expressed directly via patients.therapist_id; the
        // patient_therapist_visits pivot is no longer written for new records.
        return DB::transaction(function () use ($data): Patient {
            $email = trim((string) ($data->email ?? ''));
            $userEmail = $email !== ''
                ? $email
                : $this->makeUniquePlaceholderEmail($data->firstName, $data->lastName);

            $patientUser = $this->patientRepository->createPatientUser([
                'first_name' => $data->firstName,
                'middle_name' => $data->middleName,
                'last_name' => $data->lastName,
                'email' => $userEmail,
                'phone' => $data->phone,
                'date_of_birth' => $data->dateOfBirth,
                'gender' => $data->gender,
                'password' => Str::password(40),
                'role' => UserRole::Patient,
                'is_active' => true,
                'account_activated' => false,
            ]);

            $fileNo = $this->generateFileNo();

            $patient = $this->patientRepository->createPatientRecord([
                'user_id' => $patientUser->id,
                'therapist_id' => $this->resolveTherapistProfileId($data->therapistUserId),
                'file_no' => $fileNo,
                'mother_name' => null,
                'nationality' => null,
                'address' => null,
                'profession' => null,
                'educational_level' => null,
                'marital_status' => null,
                'nb_children' => null,
                'reffered_by' => null,
                'first_visit_date' => null,
                'note' => null,
            ]);

            return $this->patientRepository->findWithUser((int) $patient->id);
        });
    }

    public function updateProfileDetails(Patient $patient, UpdatePatientProfileDetailsData $data): Patient
    {
        $attributes = [
            'file_no' => $data->fileNo,
            'mother_name' => $data->motherName,
            'nationality' => $data->nationality,
            'address' => $data->address,
            'profession' => $data->profession,
            'educational_level' => $data->educationalLevel,
            'marital_status' => $data->maritalStatus,
            'nb_children' => $data->nbChildren,
            'reffered_by' => $data->refferedBy,
            'first_visit_date' => $data->firstVisitDate,
            'note' => $data->note,
            'family_tel' => $data->familyTel,
            'father_name' => $data->fatherName,
            'diagnosis' => $data->diagnosis,
            'referred_date' => $data->referredDate,
        ];

        $updated = $this->patientRepository->updateProfileDetails($patient, $attributes);

        $user = $updated->user;
        if ($user !== null) {
            $userUpdates = [
                'first_name' => $data->firstName,
                'middle_name' => $data->middleName,
                'last_name' => $data->lastName,
            ];

            $email = trim((string) ($data->email ?? ''));
            if ($email !== '') {
                $userUpdates['email'] = $email;
            }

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

            $user->update($userUpdates);
        }

        return $updated->fresh(['user']);
    }

    public function listForTherapist(int $therapistUserId, ?string $search): Collection
    {
        return $this->patientRepository->listForTherapist($therapistUserId, $search);
    }

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        return $this->patientRepository->findForTherapist($patientId, $therapistUserId);
    }

    private function resolveTherapistProfileId(int $therapistUserId): int
    {
        return (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');
    }

    private function makeUniquePlaceholderEmail(string $firstName, string $lastName): string
    {
        $base = Str::lower(Str::slug($firstName, '').'.'.Str::slug($lastName, '').'.');

        do {
            $email = $base.Str::lower(Str::random(10)).'@patients.internal';
        } while ($this->patientRepository->patientUserEmailExists($email));

        return $email;
    }

    private function generateFileNo(): string
    {
        $baseQuery = fn () => DB::table('patients')->where('file_no', 'like', 'P-%');

        $latest = match (DB::connection()->getDriverName()) {
            'pgsql' => $baseQuery()
                ->orderByRaw('CAST(SUBSTRING(file_no FROM 3) AS INTEGER) DESC')
                ->value('file_no'),
            default => $baseQuery()
                ->orderByRaw('CAST(SUBSTR(file_no, 3) AS INTEGER) DESC')
                ->value('file_no'),
        };

        if (blank($latest)) {
            return 'P-0001';
        }

        $number = (int) substr((string) $latest, 2);
        $next = $number + 1;

        return 'P-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
