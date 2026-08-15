<?php

declare(strict_types=1);

namespace App\Domains\Users\Repositories;

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Interface\Repositories\IAdminUserRepository;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class AdminUserRepository implements IAdminUserRepository
{
    private const int PER_PAGE = 10;

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginateAdmins(int $page = 1): LengthAwarePaginator
    {
        return User::query()
            ->where('role', UserRole::Admin)
            ->orderByDesc('created_at')
            ->paginate(perPage: self::PER_PAGE, page: $page);
    }

    public function findAdminById(int $id): ?User
    {
        return User::query()
            ->where('role', UserRole::Admin)
            ->whereKey($id)
            ->first();
    }
}
