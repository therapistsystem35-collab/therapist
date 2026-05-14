<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;

class UpdateCaseAction
{
    public function __construct(
        private readonly IInjuryService $injuryService,
    ) {}

    public function execute(Injury $injury, UpdateCaseData $data): Injury
    {
        return $this->injuryService->updateCase($injury, $data);
    }
}
