<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;

class CreateCaseAction
{
    public function __construct(
        private readonly IInjuryService $injuryService,
    ) {}

    public function execute(CreateCaseData $data): Injury
    {
        return $this->injuryService->createForPatient($data);
    }
}
