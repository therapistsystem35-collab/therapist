<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Therapists\Interface\Repositories\IQuotaLimitRepository;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Support\QuotaLimitRowFormatter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

final class TherapistQuotaLimitsTable extends Component
{
    use WithPagination;

    public ?int $therapistUserId = null;

    public int $quotaLimitPerPage = 10;

    private IQuotaLimitRepository $quotaLimitRepository;

    public function boot(IQuotaLimitRepository $quotaLimitRepository): void
    {
        $this->quotaLimitRepository = $quotaLimitRepository;
    }

    #[On('therapist-quota-limits-changed')]
    public function refreshQuotaLimits(): void
    {
        $this->resetPage('quotaLimitPage');
    }

    public function updatedQuotaLimitPerPage(): void
    {
        $this->resetPage('quotaLimitPage');
    }

    public function render(): View
    {
        if ($this->therapistUserId === null || $this->therapistUserId <= 0) {
            return view('filament.admin.livewire.therapist-quota-limits-table', [
                'quotaLimitPaginator' => null,
                'quotaLimitRows' => [],
            ]);
        }

        $perPage = in_array($this->quotaLimitPerPage, [10, 25, 50], true)
            ? $this->quotaLimitPerPage
            : 10;

        $paginator = $this->quotaLimitRepository->paginateForTherapist(
            $this->therapistUserId,
            $perPage,
            $this->getPage('quotaLimitPage'),
        );

        $quotaLimitRows = $paginator->getCollection()
            ->map(static fn (QuotaLimit $record): array => QuotaLimitRowFormatter::formatRow($record))
            ->values()
            ->all();

        return view('filament.admin.livewire.therapist-quota-limits-table', [
            'quotaLimitPaginator' => $paginator,
            'quotaLimitRows' => $quotaLimitRows,
        ]);
    }
}
