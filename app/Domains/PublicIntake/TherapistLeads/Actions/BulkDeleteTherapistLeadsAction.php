<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadBulkActionData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadAudit;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadBulkGuard;
use Illuminate\Support\Facades\DB;

/**
 * Hard-deletes the selected leads. Returns how many were deleted.
 */
final class BulkDeleteTherapistLeadsAction
{
    public function __construct(
        private readonly ITherapistLeadRepository $repository,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @throws InvalidTherapistLeadDataException
     */
    public function execute(TherapistLeadBulkActionData $data): int
    {
        TherapistLeadBulkGuard::check($data->leadIds);

        return DB::transaction(function () use ($data): int {
            $ids = $this->repository->existingIds($data->leadIds);

            if ($ids === []) {
                return 0;
            }

            $deleted = $this->repository->deleteMany($ids);

            $this->auditLogService->log(
                TherapistLeadAudit::BULK_DELETED,
                null,
                $data->actorId,
                [],
                ['ids' => $ids, 'count' => $deleted],
                TherapistLeadAudit::ENTITY_TYPE,
                null,
            );

            return $deleted;
        });
    }
}
