<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Repositories;

use App\Domains\System_Loggings\Interface\Repositories\ISystemErrorRepository;
use App\Domains\System_Loggings\Models\SystemError;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

final class SystemErrorRepository implements ISystemErrorRepository
{
    public function create(array $data): SystemError
    {
        return SystemError::query()->create($data);
    }

    public function countAll(): int
    {
        return SystemError::query()->count();
    }

    public function countCreatedSince(Carbon $moment): int
    {
        return SystemError::query()
            ->where('created_at', '>=', $moment)
            ->count();
    }

    public function countWithUserSince(Carbon $moment): int
    {
        return SystemError::query()
            ->where('created_at', '>=', $moment)
            ->whereNotNull('user_id')
            ->count();
    }

    public function countWithoutUserSince(Carbon $moment): int
    {
        return SystemError::query()
            ->where('created_at', '>=', $moment)
            ->whereNull('user_id')
            ->count();
    }

    public function paginateForAdmin(int $page, int $perPage, int $maxPages): LengthAwarePaginator
    {
        $perPage = max(1, $perPage);
        $maxPages = max(1, $maxPages);
        $cap = $perPage * $maxPages;

        $query = SystemError::query()->with(['user:id,first_name,middle_name,last_name,email']);
        $query->orderByDesc($query->qualifyColumn('created_at'))
            ->orderByDesc($query->qualifyColumn('id'));

        $fullCount = (clone $query)->count();
        $total = min($fullCount, $cap);

        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $lastPage));

        /** @var \Illuminate\Database\Eloquent\Collection<int, SystemError> $items */
        $items = (clone $query)
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'page',
            ],
        );
    }

    public function deleteById(int $id): bool
    {
        return SystemError::query()->whereKey($id)->delete() > 0;
    }

    public function deleteManyByIds(array $ids): int
    {
        $clean = array_values(array_unique(array_filter(array_map(
            static fn ($id): int => (int) $id,
            $ids,
        ), static fn (int $id): bool => $id > 0)));

        if ($clean === []) {
            return 0;
        }

        return (int) SystemError::query()->whereIn('id', $clean)->delete();
    }
}
