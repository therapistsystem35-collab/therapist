<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Rehabilitation;

use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\Interface\Services\IRehabilitationService;
use App\Domains\Patients\Models\PreviousRehabilation;

class CreateRehabilitationAction
{
    public function __construct(
        private readonly IRehabilitationService $rehabilitationService,
    ) {}

    public function execute(CreateRehabilitationData $data): PreviousRehabilation
    {
        return $this->rehabilitationService->create($data);
    }
}
