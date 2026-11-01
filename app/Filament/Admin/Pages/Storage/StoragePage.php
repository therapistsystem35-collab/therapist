<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Storage;

use App\Core\Support\EncryptedId;
use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use InvalidArgumentException;
use UnitEnum;

class StoragePage extends Page
{
    use NotifiesWithFilament;

    protected static ?string $slug = 'storage';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-circle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Storage';

    protected static ?string $title = 'Storage';

    protected static ?int $navigationSort = 31;

    protected string $view = 'filament.admin.pages.storage';

    public string $search = '';

    public bool $showQuotaModal = false;

    public string $quotaModalTherapistId = '';

    public string $quotaModalTherapistName = '';

    public int $quotaModalCurrentMb = 0;

    public string $quotaInput = '';

    public string $quotaError = '';

    protected StorageService $storageService;

    protected TherapistRepository $therapistRepository;

    public function boot(
        StorageService $storageService,
        TherapistRepository $therapistRepository,
    ): void {
        $this->storageService = $storageService;
        $this->therapistRepository = $therapistRepository;
    }

    public function mount(): void
    {
        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/storage', navigate: false);
        }
    }

    public function updatedSearch(string $value): void
    {
        $this->search = trim($value);
    }

    public function clearFilters(): void
    {
        $this->search = '';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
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

        $profile = $this->therapistRepository->find($therapistProfileId);

        if ($profile === null) {
            $this->quotaError = 'Therapist not found.';

            return;
        }

        $this->authorize('viewAny', FileUsage::class);
        $this->authorize('update', $profile);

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
            ),
        ];
    }
}
