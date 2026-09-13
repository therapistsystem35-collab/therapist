<?php

declare(strict_types=1);

namespace App\Filament\Admin\Livewire;

use App\Domains\Storage\Services\StorageService;
use App\Domains\Therapists\Actions\AddQuotaLimitAction;
use App\Domains\Therapists\Actions\RemoveQuotaLimitAction;
use App\Domains\Therapists\Repositories\QuotaLimitRepository;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Filament\Admin\Concerns\ManagesAdminTherapistQuota;
use App\Filament\Concerns\NotifiesWithFilament;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AdminTherapistQuotaLimitsTab extends Component
{
    use ManagesAdminTherapistQuota;
    use NotifiesWithFilament;

    public ?int $therapistId = null;

    public ?int $therapistUserId = null;

    public string $therapistName = '';

    public int $totalPatients = 0;

    public ?int $maxPatients = null;

    public ?int $planMaxPatients = null;

    public bool $planMaxPatientsUnlimited = false;

    public int $extraPatients = 0;

    public string $patientLimitBreakdown = '—';

    protected StorageService $storageService;

    protected AddQuotaLimitAction $addQuotaLimitAction;

    protected RemoveQuotaLimitAction $removeQuotaLimitAction;

    protected QuotaLimitRepository $quotaLimitRepository;

    protected TherapistRepository $therapistRepository;

    public function boot(
        StorageService $storageService,
        AddQuotaLimitAction $addQuotaLimitAction,
        RemoveQuotaLimitAction $removeQuotaLimitAction,
        QuotaLimitRepository $quotaLimitRepository,
        TherapistRepository $therapistRepository,
    ): void {
        $this->storageService = $storageService;
        $this->addQuotaLimitAction = $addQuotaLimitAction;
        $this->removeQuotaLimitAction = $removeQuotaLimitAction;
        $this->quotaLimitRepository = $quotaLimitRepository;
        $this->therapistRepository = $therapistRepository;
    }

    public function mount(int $therapistId): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $this->therapistId = $therapistId;
        $this->loadTherapist($therapistId);
    }

    #[On('therapist-updated')]
    public function handleTherapistUpdated(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->loadTherapist($this->therapistId);
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        $this->validateAdminTherapistQuotaRealtime($propertyName);
    }

    public function render(): View
    {
        return view('filament.admin.livewire.admin-therapist-quota-limits-tab', [
            'adjustStorageQuotaEnabled' => self::ADJUST_STORAGE_QUOTA_ENABLED,
        ]);
    }

    protected function loadTherapist(int $therapistId): void
    {
        $detail = app(TherapistAdminDetailService::class)->execute($therapistId);

        if ($detail === null) {
            abort(404);
        }

        $this->authorize('view', app(TherapistRepository::class)->findById($therapistId));

        $this->therapistUserId = $detail->therapistUserId;
        $this->therapistName = $detail->therapistName;
        $this->totalPatients = $detail->totalPatients;
        $this->maxPatients = $detail->maxPatients;
        $this->planMaxPatientsUnlimited = $detail->planMaxPatientsUnlimited;
        $this->planMaxPatients = $detail->planMaxPatients;
        $this->extraPatients = $detail->extraPatients;
        $this->patientLimitBreakdown = $detail->patientLimitBreakdown;

        $this->refreshStorageStats();
    }
}
