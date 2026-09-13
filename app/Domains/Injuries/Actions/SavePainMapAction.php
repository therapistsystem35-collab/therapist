<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\Services\PainMapService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\System_Loggings\Services\AuditLogService;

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
            'injury.pain_map_saved',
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
