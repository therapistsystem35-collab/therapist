<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Support\SubscriptionTableRowFormatter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

final class TherapistSubscriptionHistoryTable extends Component
{
    use WithPagination;

    private const int PER_PAGE = 10;

    public ?int $therapistUserId = null;

    public string $subscriptionSearch = '';

    public string $subscriptionStatusFilter = 'all';

    private ISubscriptionRepository $subscriptionRepository;

    public function boot(ISubscriptionRepository $subscriptionRepository): void
    {
        $this->subscriptionRepository = $subscriptionRepository;
    }

    #[On('therapist-subscriptions-changed')]
    public function refreshSubscriptions(): void
    {
        $this->resetPage();
    }

    public function updatedSubscriptionSearch(): void
    {
        $this->subscriptionSearch = trim($this->subscriptionSearch);
        $this->resetPage();
    }

    public function updatedSubscriptionStatusFilter(): void
    {
        if ($this->subscriptionStatusFilter === '') {
            $this->subscriptionStatusFilter = 'all';
        }
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->subscriptionSearch = '';
        $this->subscriptionStatusFilter = 'all';
        $this->resetPage();
    }

    public function render(): View
    {
        if ($this->therapistUserId === null || $this->therapistUserId <= 0) {
            return view('filament.admin.livewire.therapist-subscription-history-table', [
                'subscriptionsPaginator' => null,
                'subscriptionRows' => [],
                'subscriptionTotalForTherapist' => 0,
            ]);
        }

        $paginator = $this->subscriptionRepository->paginateForTherapist(
            $this->therapistUserId,
            [
                'search' => $this->subscriptionSearch,
                'status' => $this->subscriptionStatusFilter,
            ],
            self::PER_PAGE,
            $this->getPage(),
        );

        if ($paginator->isEmpty() && $paginator->total() > 0 && $this->getPage() > 1) {
            $this->resetPage();
            $paginator = $this->subscriptionRepository->paginateForTherapist(
                $this->therapistUserId,
                [
                    'search' => $this->subscriptionSearch,
                    'status' => $this->subscriptionStatusFilter,
                ],
                self::PER_PAGE,
                $this->getPage(),
            );
        }

        $subscriptionRows = $paginator->getCollection()
            ->map(static fn (Subscription $subscription): array => SubscriptionTableRowFormatter::formatRow($subscription))
            ->values()
            ->all();

        return view('filament.admin.livewire.therapist-subscription-history-table', [
            'subscriptionsPaginator' => $paginator,
            'subscriptionRows' => $subscriptionRows,
            'subscriptionTotalForTherapist' => $this->subscriptionRepository->countForTherapist($this->therapistUserId),
        ]);
    }
}
