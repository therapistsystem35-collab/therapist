<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadAudit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Hard-deletes one lead and records it in System Activity with the values it had.
 */
final class DeleteTherapistLeadAction
{
    public function __construct(
        private readonly ITherapistLeadRepository $repository,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @throws ModelNotFoundException
     */
    public function execute(int $leadId, ?int $actorId): void
    {
        $lead = $this->repository->find($leadId);

        if ($lead === null) {
            throw new ModelNotFoundException('Therapist lead not found.');
        }

        $oldValues = [
            'name' => $lead->name,
            'phone' => $lead->phone,
            'instagram_handle' => $lead->instagram_handle,
            'email' => $lead->email,
            'status' => $lead->status->value,
        ];

        DB::transaction(function () use ($leadId, $actorId, $oldValues): void {
            if (! $this->repository->delete($leadId)) {
                throw new ModelNotFoundException('Therapist lead not found.');
            }

            $this->auditLogService->log(
                TherapistLeadAudit::DELETED,
                null,
                $actorId,
                $oldValues,
                [],
                TherapistLeadAudit::ENTITY_TYPE,
                $leadId,
            );
        });
    }
}
