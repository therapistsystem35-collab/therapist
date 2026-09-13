<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Domains\PublicIntake\TherapistLeads\Repositories\TherapistLeadRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class DeleteTherapistLeadAction
{
    public function __construct(
        private readonly TherapistLeadRepository $repository,
    ) {}

    public function execute(int $leadId): void
    {
        if (! $this->repository->delete($leadId)) {
            throw new ModelNotFoundException('Therapist lead not found.');
        }
    }
}
