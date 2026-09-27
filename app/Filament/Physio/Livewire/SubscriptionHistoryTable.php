<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Subscriptions\Interface\Services\ITherapistSubscriptionHistoryService;
use App\Domains\Subscriptions\Services\TherapistSubscriptionHistoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

final class SubscriptionHistoryTable extends Component
{
    use WithPagination;

    private const int PER_PAGE = 10;

    public string $subscriptionOrderFilter = 'newest';

    public string $subscriptionDateFilter = 'all';

    public string $subscriptionRecordTypeFilter = TherapistSubscriptionHistoryService::RECORD_TYPE_ALL;

    private ITherapistSubscriptionHistoryService $historyService;

    public function boot(ITherapistSubscriptionHistoryService $historyService): void
    {
        $this->historyService = $historyService;
    }

    public function updatedSubscriptionOrderFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSubscriptionDateFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSubscriptionRecordTypeFilter(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->subscriptionOrderFilter = 'newest';
        $this->subscriptionDateFilter = 'all';
        $this->subscriptionRecordTypeFilter = TherapistSubscriptionHistoryService::RECORD_TYPE_ALL;
        $this->resetPage();
    }

    #[On('therapist-subscriptions-changed')]
    public function refreshSubscriptions(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $therapistUserId = Auth::id();

        if ($therapistUserId === null) {
            return view('filament.physio.livewire.subscription-history-table', [
                'subscriptionsPaginator' => null,
                'subscriptionRows' => [],
                'historyTotalForTherapist' => 0,
                'availableDates' => [],
            ]);
        }

        $order = $this->subscriptionOrderFilter === 'oldest' ? 'oldest' : 'newest';
        $recordType = in_array($this->subscriptionRecordTypeFilter, [
            TherapistSubscriptionHistoryService::RECORD_TYPE_ALL,
            TherapistSubscriptionHistoryService::RECORD_TYPE_SUBSCRIPTIONS,
            TherapistSubscriptionHistoryService::RECORD_TYPE_VALIDITY_DAYS,
        ], true)
            ? $this->subscriptionRecordTypeFilter
            : TherapistSubscriptionHistoryService::RECORD_TYPE_ALL;

        $filters = [
            'order' => $order,
            'date' => $this->subscriptionDateFilter,
            'record_type' => $recordType,
        ];

        $paginator = $this->historyService->paginateForTherapist(
            (int) $therapistUserId,
            $filters,
            self::PER_PAGE,
            $this->getPage(),
        );

        if ($paginator->isEmpty() && $paginator->total() > 0 && $this->getPage() > 1) {
            $this->resetPage();
            $paginator = $this->historyService->paginateForTherapist(
                (int) $therapistUserId,
                $filters,
                self::PER_PAGE,
                $this->getPage(),
            );
        }

        return view('filament.physio.livewire.subscription-history-table', [
            'subscriptionsPaginator' => $paginator,
            'subscriptionRows' => $paginator->items(),
            'historyTotalForTherapist' => $this->historyService->countForTherapist((int) $therapistUserId),
            'availableDates' => $this->historyService->listCreatedDatesForTherapist((int) $therapistUserId),
        ]);
    }
}
