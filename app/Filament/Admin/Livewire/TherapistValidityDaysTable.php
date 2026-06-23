<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Subscriptions\Interface\Repositories\IAddValidityDayRepository;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Support\ValidityDayRowFormatter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

final class TherapistValidityDaysTable extends Component
{
    use WithPagination;

    public ?int $therapistUserId = null;

    public int $validityPerPage = 10;

    private IAddValidityDayRepository $validityDayRepository;

    public function boot(IAddValidityDayRepository $validityDayRepository): void
    {
        $this->validityDayRepository = $validityDayRepository;
    }

    #[On('therapist-subscriptions-changed')]
    public function refreshValidityDays(): void
    {
        $this->resetPage('validityPage');
    }

    public function updatedValidityPerPage(): void
    {
        $this->resetPage('validityPage');
    }

    public function render(): View
    {
        if ($this->therapistUserId === null || $this->therapistUserId <= 0) {
            return view('filament.admin.livewire.therapist-validity-days-table', [
                'validityPaginator' => null,
                'validityRows' => [],
                'validityTotal' => 0,
            ]);
        }

        $perPage = in_array($this->validityPerPage, [10, 25, 50], true)
            ? $this->validityPerPage
            : 10;

        $paginator = $this->validityDayRepository->paginateForTherapist(
            $this->therapistUserId,
            $perPage,
            $this->getPage('validityPage'),
        );

        $validityRows = $paginator->getCollection()
            ->map(static fn (AddValidityDay $record): array => ValidityDayRowFormatter::formatRow($record))
            ->values()
            ->all();

        return view('filament.admin.livewire.therapist-validity-days-table', [
            'validityPaginator' => $paginator,
            'validityRows' => $validityRows,
            'validityTotal' => $this->validityDayRepository->countForTherapist($this->therapistUserId),
        ]);
    }
}
