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
     * Online panel accounts (admins + therapists) for the admin dashboard sheet.
     *
     * @param  list<int|string>  $ids
     * @return list<array{id: int, name: string, role: string, is_you: bool}>
     */
    public function listOnlineAccountsByIds(array $ids, ?int $viewerId = null): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0,
        )));

        if ($normalized === []) {
            return [];
        }

        $viewer = $viewerId !== null && $viewerId > 0 ? $viewerId : null;

        $rows = User::query()
            ->whereIn('role', [UserRole::Admin, UserRole::Therapist])
            ->whereIn('id', $normalized)
            ->select(['id', 'first_name', 'middle_name', 'last_name', 'role'])
            ->orderByRaw('CASE WHEN role = ? THEN 0 ELSE 1 END', [UserRole::Admin->value])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(static function (User $user) use ($viewer): array {
                return [
                    'id' => (int) $user->id,
                    'name' => $user->fullName() ?? '',
                    'role' => $user->role->value,
                    'is_you' => $viewer !== null && (int) $user->id === $viewer,
                ];
            })
            ->filter(static fn (array $row): bool => $row['name'] !== '')
            ->values();

        // Viewer first, then remaining admins, then therapists (already role-ordered).
        return $rows
            ->sortBy(static fn (array $row): array => [
                $row['is_you'] ? 0 : 1,
                $row['role'] === UserRole::Admin->value ? 0 : 1,
                $row['name'],
            ])
            ->values()
            ->all();
    }
}
