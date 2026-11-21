<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadBulkUpdateData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadAudit;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadBulkGuard;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Sets the status and/or follow-up date on the selected leads. Leads whose status changes get
 * last_contacted_at stamped, the same rule as the edit form. Returns how many selected leads exist.
 */
final class BulkUpdateTherapistLeadsAction
{
    public const string MESSAGE_NOTHING_TO_CHANGE = 'Choose a status or a follow-up date to apply.';

    public function __construct(
        private readonly ITherapistLeadRepository $repository,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @throws InvalidTherapistLeadDataException
     */
    public function execute(TherapistLeadBulkUpdateData $data): int
    {
        TherapistLeadBulkGuard::check($data->leadIds);

        if ($data->status === null && ! $data->changeFollowUp) {
            throw new InvalidTherapistLeadDataException(self::MESSAGE_NOTHING_TO_CHANGE);
        }

        $followUpDate = $data->changeFollowUp ? TherapistLeadDate::parseOrFail($data->followUpDate) : null;

        return DB::transaction(function () use ($data, $followUpDate): int {
            $ids = $this->repository->existingIds($data->leadIds);

            if ($ids === []) {
                return 0;
            }

            $statusChanged = $data->status !== null
                ? $this->repository->bulkUpdateStatus($ids, $data->status, CarbonImmutable::now())
                : 0;

            if ($data->changeFollowUp) {
                $this->repository->bulkUpdateFollowUpDate($ids, $followUpDate);
            }

            $newValues = ['ids' => $ids, 'count' => count($ids)];

            if ($data->status !== null) {
                $newValues['status'] = $data->status->value;
                $newValues['status_changed_count'] = $statusChanged;
            }

            if ($data->changeFollowUp) {
                $newValues['follow_up_date'] = $followUpDate;
            }

            $this->auditLogService->log(
                TherapistLeadAudit::BULK_UPDATED,
                null,
                $data->actorId,
                [],
                $newValues,
                TherapistLeadAudit::ENTITY_TYPE,
                null,
            );

            return count($ids);
        });
    }
}
