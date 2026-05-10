<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Interface\Repositories;

use App\Domains\System_Loggings\Models\SystemError;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

interface ISystemErrorRepository
{
    /**
     * @param  array{message_stack_trace: string, url: ?string, user_id: ?int}  $data
     */
    public function create(array $data): SystemError;

    public function countAll(): int;

    public function countCreatedSince(Carbon $moment): int;

    public function countWithUserSince(Carbon $moment): int;

    public function countWithoutUserSince(Carbon $moment): int;

    /**
     * Newest first. Total is capped at `$perPage * $maxPages` so deep pagination cannot scan huge tables.
     *
     * @return LengthAwarePaginator<int, SystemError>
     */
    public function paginateForAdmin(int $page, int $perPage, int $maxPages): LengthAwarePaginator;

    public function deleteById(int $id): bool;

    /**
     * @param  list<int>  $ids
     * @return int Number of rows actually deleted.
     */
    public function deleteManyByIds(array $ids): int;
}
