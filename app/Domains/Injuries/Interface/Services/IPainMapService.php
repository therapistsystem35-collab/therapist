<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Interface\Services;

use App\Domains\Injuries\DTO\SavePainMapData;
use App\Domains\Injuries\Models\Injury;

interface IPainMapService
{
    public function save(SavePainMapData $data): Injury;
}
