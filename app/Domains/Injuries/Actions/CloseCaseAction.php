<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\System_Loggings\Services\AuditLogService;

class CloseCaseAction
{
    public function __construct(
        private readonly InjuryService $injuryService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(Injury $injury): Injury
    {
        $closed = $this->injuryService->closeCase($injury);

        $this->auditLogService->log(
            'injury.closed',
            $closed,
            auth()->id() !== null ? (int) auth()->id() : null,
            [],
            [
                'user_id' => (int) $closed->user_id,
                'therapist_id' => (int) $closed->therapist_id,
            ],
        );

        return $closed;
    }
}
