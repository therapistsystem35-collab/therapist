<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Support\SubscriptionTableRowFormatter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

final class SubscriptionHistoryTable extends Component
{
    use WithPagination;

    public string $subscriptionOrderFilter = 'newest';

    public string $subscriptionDateFilter = 'all';

    public int $subscriptionPerPage = 10;

    private ISubscriptionRepository $subscriptionRepository;

    public function boot(ISubscriptionRepository $subscriptionRepository): void
    {
        $this->subscriptionRepository = $subscriptionRepository;
    }

    public function updatedSubscriptionOrderFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSubscriptionDateFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSubscriptionPerPage(): void
    {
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
                'subscriptionTotalForTherapist' => 0,
                'availableDates' => [],
            ]);
        }

        $perPage = in_array($this->subscriptionPerPage, [10, 25, 50], true)
            ? $this->subscriptionPerPage
            : 10;

        $order = $this->subscriptionOrderFilter === 'oldest' ? 'oldest' : 'newest';

        $paginator = $this->subscriptionRepository->paginateForTherapist(
            (int) $therapistUserId,
            [
                'order' => $order,
                'date' => $this->subscriptionDateFilter,
            ],
            $perPage,
            $this->getPage(),
        );

        $subscriptionRows = $paginator->getCollection()
            ->map(static fn (Subscription $subscription): array => SubscriptionTableRowFormatter::formatRow($subscription))
            ->values()
            ->all();

        return view('filament.physio.livewire.subscription-history-table', [
            'subscriptionsPaginator' => $paginator,
            'subscriptionRows' => $subscriptionRows,
            'subscriptionTotalForTherapist' => $this->subscriptionRepository->countForTherapist((int) $therapistUserId),
            'availableDates' => $this->subscriptionRepository->listCreatedDatesForTherapist((int) $therapistUserId),
        ]);
    }
}
