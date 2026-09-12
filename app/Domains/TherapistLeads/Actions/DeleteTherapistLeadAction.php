<?php

declare(strict_types=1);

namespace App\Domains\TherapistLeads\Actions;

use App\Domains\TherapistLeads\DTOs\DeleteTherapistLeadData;
use App\Domains\TherapistLeads\Repositories\Contracts\ITherapistLeadRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class DeleteTherapistLeadAction
{
    public function __construct(
        private readonly ITherapistLeadRepository $repository,
    ) {}

    public function execute(DeleteTherapistLeadData $data): void
    {
        if (! $this->repository->delete($data->leadId)) {
            throw new ModelNotFoundException('Therapist lead not found.');
        }
    }
}
