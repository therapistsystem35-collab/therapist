<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Storage;

use App\Filament\Concerns\NotifiesWithFilament;
use App\Core\Support\EncryptedId;
use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Interface\Services\IStorageService;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;
use Livewire\WithPagination;
use UnitEnum;

class StoragePage extends Page
{
    use NotifiesWithFilament;
    use WithPagination;

    protected static ?string $slug = 'storage';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Storage';

    protected static ?string $title = 'Storage';

    protected static ?int $navigationSort = 31;

    protected string $view = 'filament.admin.pages.storage';

    public string $search = '';

    public int $perPage = 15;

    public bool $showQuotaModal = false;

    public string $quotaModalTherapistId = '';

    public string $quotaModalTherapistName = '';

    public int $quotaModalCurrentMb = 0;

    public string $quotaInput = '';

    public string $quotaError = '';

    protected IStorageService $storageService;

    public function boot(IStorageService $storageService): void
    {
        $this->storageService = $storageService;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function openQuotaModal(
        string $encryptedTherapistId,
        string $therapistName,
        int $currentMb,
    ): void {
        $this->quotaModalTherapistId = $encryptedTherapistId;
        $this->quotaModalTherapistName = $therapistName;
        $this->quotaModalCurrentMb = $currentMb;
        $this->quotaInput = (string) $currentMb;
        $this->quotaError = '';
        $this->showQuotaModal = true;
    }

    public function closeQuotaModal(): void
    {
        $this->showQuotaModal = false;
        $this->quotaModalTherapistId = '';
        $this->quotaModalTherapistName = '';
        $this->quotaModalCurrentMb = 0;
        $this->quotaInput = '';
        $this->quotaError = '';
    }

    public function therapistFileCount(int $therapistProfileId): int
    {
        return $this->storageService->getFileCount($therapistProfileId);
    }

    public function saveQuota(?string $quotaInput = null): void
    {
        if ($quotaInput !== null) {
            $this->quotaInput = $quotaInput;
        }

        $therapistProfileId = EncryptedId::decode($this->quotaModalTherapistId);

        try {
            $this->storageService->updateQuota(
                new UpdateStorageQuotaData(
                    therapistProfileId: $therapistProfileId,
                    quotaMb: (int) $this->quotaInput,
                ),
            );

            $this->closeQuotaModal();
            $this->notifySuccess('Storage quota updated.');
        } catch (InvalidArgumentException $exception) {
            $this->quotaError = $exception->getMessage();
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'systemStats' => $this->storageService->getSystemStats(),
            'therapists' => $this->storageService->listTherapistsWithUsage(
                search: $this->search,
                perPage: $this->perPage,
            ),
        ];
    }
}
