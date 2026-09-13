<?php

declare(strict_types=1);

namespace App\Core\Audit\Repositories;

use App\Core\Audit\Models\SystemError;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;

final class SystemErrorRepository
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

    public function delete(SystemError $error): void
    {
        $error->delete();
    }

    public function deleteAll(): int
    {
        return (int) SystemError::query()->delete();
    }

    public function deleteOlderThan(CarbonInterface $cutoff): int
    {
        return (int) SystemError::query()
            ->where('created_at', '<', $cutoff)
            ->delete();
    }

    public function paginate(int $page, int $perPage, ?string $search = null): LengthAwarePaginator
    {
        $perPage = max(1, min($perPage, 100));
        $page = max(1, $page);
        $search = $search !== null ? trim($search) : '';

        $query = SystemError::query()
            ->with(['user:id,first_name,middle_name,last_name,email,role'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($search !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
            $query->where(function ($builder) use ($like): void {
                $builder
                    ->where('message_stack_trace', 'ilike', $like)
                    ->orWhere('url', 'ilike', $like);
            });
        }

        return $query
            ->paginate(perPage: $perPage, pageName: 'systemErrorsPage', page: $page)
            ->withQueryString();
    }
}
