<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Repositories;

use App\Domains\System_Loggings\Interface\Repositories\ISystemErrorRepository;
use App\Domains\System_Loggings\Models\SystemError;
use Illuminate\Pagination\LengthAwarePaginator;

final class SystemErrorRepository implements ISystemErrorRepository
{
    public function create(string $messageStackTrace, ?string $url, ?int $userId): SystemError
    {
        return SystemError::query()->create([
            'message_stack_trace' => $messageStackTrace,
            'url' => $url,
            'user_id' => $userId,
        ]);
    }

    public function find(int $id): ?SystemError
    {
        return SystemError::query()
            ->with(['user:id,first_name,middle_name,last_name,email,role'])
            ->find($id);
    }

    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        $perPage = max(1, min($perPage, 100));
        $page = max(1, $page);

        return SystemError::query()
            ->with(['user:id,first_name,middle_name,last_name,email,role'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, pageName: 'systemErrorsPage', page: $page)
            ->withQueryString();
    }
}
