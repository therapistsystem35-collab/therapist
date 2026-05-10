<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Interface\Repositories;

use App\Domains\System_Loggings\Models\SystemError;

interface ISystemErrorRepository
{
    /**
     * @param  array{message_stack_trace: string, url: ?string, user_id: ?int}  $data
     */
    public function create(array $data): SystemError;
}
