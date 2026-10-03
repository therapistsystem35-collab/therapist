<?php

declare(strict_types=1);

namespace App\Domains\Users\Repositories;

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class AdminUserRepository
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

    /**
     * @param  list<int|string>  $ids
     * @return list<string>
     */
    public function listTherapistNamesByIds(array $ids): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0,
        )));

        if ($normalized === []) {
            return [];
        }

        return User::query()
            ->where('role', UserRole::Therapist)
            ->whereIn('id', $normalized)
            ->select(['id', 'first_name', 'middle_name', 'last_name'])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(static fn (User $user): string => $user->fullName() ?? '')
            ->filter(static fn (string $name): bool => $name !== '')
            ->values()
            ->all();
    }
}
