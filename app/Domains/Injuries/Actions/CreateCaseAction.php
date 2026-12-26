<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Injuries\DTO\CreateCaseData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;

class CreateCaseAction
{
    public function __construct(
        private readonly InjuryService $injuryService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(CreateCaseData $data): Injury
    {
        $injury = $this->injuryService->createForPatient($data);

        $this->auditLogService->log(
            AuditAction::InjuryOpened,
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
