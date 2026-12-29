<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;

final class CloseCaseAction
{
    public function __construct(
        private readonly InjuryService $injuryService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Closes the case. When $endDate is null, today's date in the app zone is used
     * (same default as the old closeCase helper).
     */
    public function execute(Injury $injury, ?string $endDate = null): Injury
    {
        $closed = $this->injuryService->closeCase($injury, $endDate);

        $this->auditLogService->log(
            AuditAction::InjuryClosed,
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
