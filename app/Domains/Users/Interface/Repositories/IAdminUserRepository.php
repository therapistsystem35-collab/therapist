<?php

declare(strict_types=1);

namespace App\Domains\Users\Interface\Repositories;

use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IAdminUserRepository
{
    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginateAdmins(int $page = 1): LengthAwarePaginator;

    public function findAdminById(int $id): ?User;
}
