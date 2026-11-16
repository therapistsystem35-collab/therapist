<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Inline status change from the lead list. Same stamping rule as the edit form: a status change
 * stamps last_contacted_at; picking the current status changes nothing.
 */
final class UpdateTherapistLeadStatusAction
{
    public function __construct(
        private readonly ITherapistLeadRepository $repository,
    ) {}

    /**
     * @throws ModelNotFoundException
     */
    public function execute(int $leadId, TherapistLeadStatus $status): TherapistLead
    {
        $lead = $this->repository->find($leadId);

        if ($lead === null) {
            throw new ModelNotFoundException('Therapist lead not found.');
        }

        if ($lead->status === $status) {
            return $lead;
        }

        return $this->repository->updateStatus($lead, $status, CarbonImmutable::now());
    }
}
