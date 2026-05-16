<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\Interface\Services\ITherapistService;

class DeleteTherapistAction
{
    public function __construct(
        private readonly CheckTherapistDeletableAction $checkDeletableAction,
        private readonly ITherapistService $therapistService,
    ) {}

    public function execute(int $therapistId): void
    {
        $deletability = $this->checkDeletableAction->execute($therapistId);

        if (! $deletability->canDelete) {
            throw new \DomainException($deletability->message());
        }

        $this->therapistService->deleteTherapist($therapistId);
    }
}
