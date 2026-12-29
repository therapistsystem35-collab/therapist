<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\PainMapService;

class SavePainMapAction
{
    public function __construct(
        private readonly PainMapService $painMapService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(SavePainMapData $data): Injury
    {
        $injury = $this->painMapService->save($data);

        $this->auditLogService->log(
            AuditAction::InjuryPainMapSaved,
            $injury,
            $data->therapistUserId,
            [],
            [
                'point_count' => $injury->painPoints->count(),
            ],
        );

        return $injury;
    }
}
