<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Interface\Repositories\IQuotaLimitRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Interface\Services\ITherapistQuotaLimitService;
use App\Domains\Therapists\Models\QuotaLimit;
use DomainException;
use Illuminate\Support\Facades\DB;

final class TherapistQuotaLimitService implements ITherapistQuotaLimitService
{
    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IQuotaLimitRepository $quotaLimitRepository,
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
}
