<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Repositories;

use App\Domains\System_Loggings\Interface\Repositories\ISystemErrorRepository;
use App\Domains\System_Loggings\Models\SystemError;

final class SystemErrorRepository implements ISystemErrorRepository
{
    public function create(array $data): SystemError
    {
        return SystemError::query()->create($data);
    }
}
