<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadDate;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Inline follow-up date change from the lead list. A blank date clears it. Does not touch
 * status or last_contacted_at, the same as editing only the date in the form.
 */
final class UpdateTherapistLeadFollowUpAction
{
    public function __construct(
        private readonly ITherapistLeadRepository $repository,
    ) {}

    /**
     * @param  string|null  $followUpDate  Y-m-d, or null/blank to clear
     *
     * @throws ModelNotFoundException
     * @throws InvalidTherapistLeadDataException
     */
    public function execute(int $leadId, ?string $followUpDate): TherapistLead
    {
        $date = TherapistLeadDate::parseOrFail($followUpDate);
        $lead = $this->repository->find($leadId);

        if ($lead === null) {
            throw new ModelNotFoundException('Therapist lead not found.');
        }

        return $this->repository->updateFollowUpDate($lead, $date);
    }
}
