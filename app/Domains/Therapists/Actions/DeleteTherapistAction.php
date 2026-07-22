<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\Interface\Services\ITherapistService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class DeleteTherapistAction
{
    public function __construct(
        private readonly ITherapistService $therapistService,
    ) {}

    public function execute(int $therapistId): void
    {
        try {
            $this->therapistService->deleteTherapist($therapistId);
        } catch (ModelNotFoundException) {
            throw new \DomainException('This therapist could not be found or has already been deleted.');
        }
    }
}
