<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Interface\Repositories\IAddValidityDayRepository;
use App\Domains\Subscriptions\Models\AddValidityDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AddValidityDayRepository implements IAddValidityDayRepository
{
    public function paginateForTherapist(int $therapistUserId, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return $this->queryForTherapist($therapistUserId, ['order' => 'newest', 'date' => 'all'])
            ->paginate($perPage, ['*'], 'validityPage', $page);
    }

    public function listForTherapist(int $therapistUserId, array $filters): Collection
    {
        return $this->queryForTherapist($therapistUserId, $filters)->get();
    }

    public function countForTherapist(int $therapistUserId): int
    {
        return AddValidityDay::query()
            ->where('therapist_id', $therapistUserId)
            ->count();
    }

    public function listCreatedDatesForTherapist(int $therapistUserId): array
    {
        $dates = AddValidityDay::query()
            ->where('therapist_id', $therapistUserId)
            ->selectRaw('DATE(created_at) as validity_date')
            ->distinct()
            ->orderByDesc('validity_date')
            ->pluck('validity_date');

        return $dates
            ->map(static fn (mixed $date): array => [
                'value' => (string) $date,
                'label' => Carbon::parse((string) $date)->format('M j, Y'),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array{order?: string|null, date?: string|null}  $filters
     * @return Builder<AddValidityDay>
     */
    private function queryForTherapist(int $therapistUserId, array $filters): Builder
    {
        $query = AddValidityDay::query()
            ->where('therapist_id', $therapistUserId);

        $order = (string) ($filters['order'] ?? 'newest');

        if ($order === 'oldest') {
            $query->orderBy('id');
        } else {
            $query->orderByDesc('id');
        }

        $date = (string) ($filters['date'] ?? 'all');

        if ($date !== 'all' && $date !== '') {
            $query->whereDate('created_at', $date);
        }

        return $query;
    }

    public function create(array $data): AddValidityDay
    {
        return AddValidityDay::query()->create($data);
    }
}
