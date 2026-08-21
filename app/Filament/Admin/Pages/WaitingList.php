<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\WaitingList\DTOs\WaitingListFilterData;
use App\Domains\WaitingList\Services\Contracts\IWaitingListService;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\WithPagination;
use UnitEnum;

final class WaitingList extends Page
{
    use WithPagination;

    private const int PER_PAGE = 15;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Waiting List';

    protected static ?string $title = 'Waiting List';

    protected static ?int $navigationSort = 33;

    protected string $view = 'filament.admin.pages.waiting-list';

    public string $search = '';

    private IWaitingListService $waitingListService;

    public function boot(IWaitingListService $waitingListService): void
    {
        $this->waitingListService = $waitingListService;
    }

    public function updatedSearch(string $value): void
    {
        $this->search = trim($value);
        $this->resetPage('waitingListPage');
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage('waitingListPage');
    }

    public function getTitle(): string|Htmlable
    {
        return 'Waiting List';
    }

    public function getHeading(): string|Htmlable
    {
        return '';
    }

    /**
     * @return array{entries: \Illuminate\Contracts\Pagination\LengthAwarePaginator}
     */
    protected function getViewData(): array
    {
        $filters = new WaitingListFilterData(
            search: $this->search !== '' ? $this->search : null,
        );

        return [
            'entries' => $this->waitingListService->paginateForAdmin(
                $filters,
                self::PER_PAGE,
                max(1, (int) $this->getPage('waitingListPage')),
            ),
        ];
    }
}
