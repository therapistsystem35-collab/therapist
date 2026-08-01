<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\Interface\Services\IPainMapService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

class SavePainMapAction
{
    public function __construct(
        private readonly IPainMapService $painMapService,
        private readonly IAuditLogService $auditLogService,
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
