<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\DTO\RemoveQuotaLimitData;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Interface\Repositories\IQuotaLimitRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Interface\Services\ITherapistQuotaLimitService;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use DomainException;
use Illuminate\Support\Facades\DB;

final class TherapistQuotaLimitService implements ITherapistQuotaLimitService
{
    private const int BYTES_PER_MB = 1024 * 1024;

    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IQuotaLimitRepository $quotaLimitRepository,
        private readonly IPatientRepository $patientRepository,
        private readonly IFileUsageRepository $fileUsageRepository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function addLimit(AddQuotaLimitData $data): QuotaLimit
    {
        $profile = $this->therapistRepository->findById($data->therapistProfileId);

        if ((int) $profile->user_id !== $data->therapistUserId) {
            throw new DomainException('Therapist account mismatch.');
        }

        return DB::transaction(function () use ($data, $profile): QuotaLimit {
            $recordData = [
                'therapist_id' => $data->therapistUserId,
                'number' => $data->nb,
                'type' => $data->type->value,
                'note' => $data->note,
            ];

            $oldValues = [];
            $newValues = [];
            $profileUpdates = [];

            if ($data->type === QuotaLimitType::Patients) {
                $oldMax = (int) ($profile->max_patients ?? 0);
                $newMax = $oldMax + $data->nb;
                $profileUpdates['max_patients'] = $newMax;
                $oldValues['max_patients'] = $oldMax;
                $newValues['max_patients'] = $newMax;
            } else {
                $oldMax = (int) ($profile->max_storage ?? 0);
                $newMax = $oldMax + $data->nb;
                $profileUpdates['max_storage'] = $newMax;
                $oldValues['max_storage'] = $oldMax;
                $newValues['max_storage'] = $newMax;
            }

            $record = $this->quotaLimitRepository->create($recordData);

            $this->therapistRepository->update($profile, $profileUpdates);

            $this->auditLogService->log(
                'therapist.quota_limit_added',
                $profile,
                null,
                $oldValues,
                array_merge($newValues, [
                    'quota_limit_id' => (int) $record->id,
                    'type' => $data->type->value,
                    'nb' => $data->nb,
                ]),
            );

            return $record;
        });
    }

    public function removeLimit(RemoveQuotaLimitData $data): QuotaLimit
    {
        $profile = $this->therapistRepository->findById($data->therapistProfileId);

        if ((int) $profile->user_id !== $data->therapistUserId) {
            throw new DomainException('Therapist account mismatch.');
        }

        $record = $this->quotaLimitRepository->findOwnedByTherapist(
            $data->quotaLimitId,
            $data->therapistUserId,
        );

        if ($record === null) {
            throw new DomainException('Quota increase not found for this therapist.');
        }

        $type = QuotaLimitType::tryFrom((string) $record->type);

        if ($type === null) {
            throw new DomainException('Invalid quota type on this record.');
        }

        $amount = (int) $record->number;

        return DB::transaction(function () use ($data, $profile, $record, $type, $amount): QuotaLimit {
            $oldValues = [];
            $newValues = [];
            $profileUpdates = [];

            if ($type === QuotaLimitType::Patients) {
                $oldMax = $profile->max_patients !== null ? (int) $profile->max_patients : null;

                if ($oldMax === null) {
                    throw new DomainException('This therapist has no patient limit to adjust.');
                }

                if (TherapistUsageFormatter::isUnlimited($oldMax)) {
                    throw new DomainException(
                        'Cannot remove a patient quota increase while the therapist has an unlimited patient limit.',
                    );
                }

                $proposedMax = max(0, $oldMax - $amount);
                $currentPatients = $this->patientRepository->countForTherapist($data->therapistUserId);

                if ($currentPatients > $proposedMax) {
                    throw new DomainException(sprintf(
                        'Cannot remove this +%d patient increase. The therapist already has %d patients, and the limit would drop to %d. Free patient slots first or keep this extra.',
                        $amount,
                        $currentPatients,
                        $proposedMax,
                    ));
                }

                $profileUpdates['max_patients'] = $proposedMax;
                $oldValues['max_patients'] = $oldMax;
                $newValues['max_patients'] = $proposedMax;
            } else {
                $oldMax = $profile->max_storage !== null ? (int) $profile->max_storage : null;

                if ($oldMax === null) {
                    throw new DomainException('This therapist has no storage limit to adjust.');
                }

                if (TherapistUsageFormatter::isUnlimited($oldMax)) {
                    throw new DomainException(
                        'Cannot remove a storage quota increase while the therapist has unlimited storage.',
                    );
                }

                $proposedMax = max(0, $oldMax - $amount);
                $usedBytes = $this->fileUsageRepository->sumBytesForTherapist($data->therapistUserId);
                $usedMb = (int) ceil($usedBytes / self::BYTES_PER_MB);

                if ($usedMb > $proposedMax) {
                    throw new DomainException(sprintf(
                        'Cannot remove this +%d MB storage increase. The therapist already uses %d MB, and the limit would drop to %d MB. Free storage first or keep this extra.',
                        $amount,
                        $usedMb,
                        $proposedMax,
                    ));
                }

                $profileUpdates['max_storage'] = $proposedMax;
                $oldValues['max_storage'] = $oldMax;
                $newValues['max_storage'] = $proposedMax;
            }

            $this->quotaLimitRepository->delete($record);
            $this->therapistRepository->update($profile, $profileUpdates);

            $this->auditLogService->log(
                'therapist.quota_limit_removed',
                $profile,
                null,
                $oldValues,
                array_merge($newValues, [
                    'quota_limit_id' => (int) $record->id,
                    'type' => $type->value,
                    'nb' => $amount,
                ]),
            );

            return $record;
        });
    }
}
