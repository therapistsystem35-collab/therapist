<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Interface\Repositories;

use App\Domains\System_Loggings\Models\SystemError;
use Illuminate\Pagination\LengthAwarePaginator;

interface ISystemErrorRepository
{
    public function create(string $messageStackTrace, ?string $url, ?int $userId): SystemError;

    public function find(int $id): ?SystemError;

    public function paginate(int $page, int $perPage): LengthAwarePaginator;
}
