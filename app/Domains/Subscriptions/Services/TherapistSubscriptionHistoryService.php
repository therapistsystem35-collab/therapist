<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Interface\Repositories\IAddValidityDayRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionHistoryService;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Support\SubscriptionTableRowFormatter;
use App\Domains\Subscriptions\Support\ValidityDayRowFormatter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Carbon;

final class TherapistSubscriptionHistoryService implements ITherapistSubscriptionHistoryService
{
    public const RECORD_TYPE_ALL = 'all';

    public const RECORD_TYPE_SUBSCRIPTIONS = 'subscriptions';

    public const RECORD_TYPE_VALIDITY_DAYS = 'validity_days';

    public function __construct(
        private readonly ISubscriptionRepository $subscriptionRepository,
        private readonly IAddValidityDayRepository $addValidityDayRepository,
    ) {}

    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator
    {
        $recordType = (string) ($filters['record_type'] ?? self::RECORD_TYPE_ALL);
        $order = (string) ($filters['order'] ?? 'newest');
        $listFilters = [
            'order' => $order,
            'date' => (string) ($filters['date'] ?? 'all'),
            'search' => (string) ($filters['search'] ?? ''),
            'status' => (string) ($filters['status'] ?? 'all'),
        ];

        $rows = collect();

        if ($this->includesSubscriptions($recordType)) {
            $subscriptions = $this->subscriptionRepository->listForTherapist($therapistUserId, $listFilters);

            $rows = $rows->merge(
                $subscriptions->map(
                    static fn (Subscription $subscription): array => SubscriptionTableRowFormatter::formatHistoryRow($subscription),
                ),
            );
        }

        if ($this->includesValidityDays($recordType)) {
            $validityDays = $this->addValidityDayRepository->listForTherapist($therapistUserId, $listFilters);

            $rows = $rows->merge(
                $validityDays->map(
                    static fn (AddValidityDay $record): array => ValidityDayRowFormatter::formatHistoryRow($record),
                ),
            );
        }

        $sorted = $order === 'oldest'
            ? $rows->sortBy('sort_at')->values()
            : $rows->sortByDesc('sort_at')->values();

        $total = $sorted->count();
        $items = $sorted
            ->slice(max(0, ($page - 1) * $perPage), $perPage)
            ->values();

        return new Paginator(
            $items,
            $total,
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()],
        );
    }

    public function countForTherapist(int $therapistUserId): int
    {
        return $this->subscriptionRepository->countForTherapist($therapistUserId)
            + $this->addValidityDayRepository->countForTherapist($therapistUserId);
    }

    public function listCreatedDatesForTherapist(int $therapistUserId): array
    {
        $subscriptionDates = collect($this->subscriptionRepository->listCreatedDatesForTherapist($therapistUserId))
            ->pluck('value');
        $validityDates = collect($this->addValidityDayRepository->listCreatedDatesForTherapist($therapistUserId))
            ->pluck('value');

        return $subscriptionDates
            ->merge($validityDates)
            ->unique()
            ->sortDesc()
            ->values()
            ->map(static fn (mixed $date): array => [
                'value' => (string) $date,
                'label' => Carbon::parse((string) $date)->format('M j, Y'),
            ])
            ->all();
    }

    private function includesSubscriptions(string $recordType): bool
    {
        return $recordType === self::RECORD_TYPE_ALL
            || $recordType === self::RECORD_TYPE_SUBSCRIPTIONS;
    }

    private function includesValidityDays(string $recordType): bool
    {
        return $recordType === self::RECORD_TYPE_ALL
            || $recordType === self::RECORD_TYPE_VALIDITY_DAYS;
    }
}
