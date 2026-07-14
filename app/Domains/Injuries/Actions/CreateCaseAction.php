<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

class CreateCaseAction
{
    public function __construct(
        private readonly IInjuryService $injuryService,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(CreateCaseData $data): Injury
    {
        $injury = $this->injuryService->createForPatient($data);

        $this->auditLogService->log(
            'injury.opened',
            $injury,
            auth()->id() !== null ? (int) auth()->id() : null,
            [],
            [
                'user_id' => (int) $injury->user_id,
                'therapist_id' => (int) $injury->therapist_id,
            ],
        );

        return $injury;
    }
}
