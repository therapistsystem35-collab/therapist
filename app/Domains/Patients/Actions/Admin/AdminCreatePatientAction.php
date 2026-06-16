<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Admin;

use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Patients\Services\AdminPatientService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminCreatePatientAction
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(AdminCreatePatientData $data): User
    {
        $auditContext = null;

        $patientUser = DB::transaction(function () use ($data, &$auditContext): User {
            if ($data->existingUserId !== null) {
                $patientUser = User::query()->findOrFail($data->existingUserId);
            } else {
                $email = trim((string) ($data->email ?? ''));

                $patientUser = $this->patientRepository->createPatientUser([
                    'first_name' => $data->firstName,
                    'middle_name' => $data->middleName,
                    'last_name' => $data->lastName,
                    'email' => $email !== '' ? $email : null,
                    'phone' => $data->phone,
                    'date_of_birth' => $data->dateOfBirth,
                    'gender' => strtolower($data->gender),
                    'password' => Str::password(40),
                    'role' => UserRole::Patient,
                    'is_active' => true,
                    'account_activated' => false,
                ]);
            }

            $therapistProfileId = (int) ($data->therapistProfileId ?? 0);

            if ($therapistProfileId <= 0) {
                return $patientUser;
            }

            $alreadyLinked = Patient::withoutGlobalScopes()
                ->where('user_id', (int) $patientUser->id)
                ->where('therapist_id', $therapistProfileId)
                ->first();

            if ($alreadyLinked !== null) {
                return $patientUser;
            }

            $fileNo = $this->generateFileNo();

            $patient = $this->patientRepository->createPatientRecord([
                'user_id' => $patientUser->id,
                'therapist_id' => $therapistProfileId,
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

            DB::table('patient_therapist_visits')->insert([
                'patient_id' => $patient->id,
                'therapist_id' => $therapistProfileId,
                'first_visited_at' => now(),
                'last_visited_at' => now(),
                'visits_count' => 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            Cache::forget(PatientRepository::activePatientCountKey($therapistProfileId));
            Cache::forget(PatientRepository::inactivePatientCountKey($therapistProfileId));
            Cache::forget(PatientRepository::PATIENT_USER_LIST_KEY);
            cache()->forget(AdminPatientService::STATS_CACHE_KEY);
            cache()->forget(AdminPatientService::TOTAL_COUNT_CACHE_KEY);

            $auditContext = [
                'patient' => $patient,
                'file_no' => $fileNo,
                'therapist_profile_id' => $therapistProfileId,
            ];

            return $patientUser;
        });

        if ($auditContext !== null) {
            $this->auditLogService->log(
                'patient.created',
                $auditContext['patient'],
                null,
                [],
                [
                    'file_no' => $auditContext['file_no'],
                    'therapist_profile_id' => $auditContext['therapist_profile_id'],
                ],
            );
        }

        return $patientUser;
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
