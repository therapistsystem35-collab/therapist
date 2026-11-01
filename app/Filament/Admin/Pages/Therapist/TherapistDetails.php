<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Core\Support\EncryptedId;
use App\Domains\Exports\Actions\RequestTherapistExportAction;
use App\Domains\Exports\Exceptions\TherapistExportAlreadyInProgressException;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Services\TherapistExportStatusService;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Http\Controllers\Spa\SpaController;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\On;
use Throwable;

class TherapistDetails extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;
    use NotifiesWithFilament;

    public ?int $therapistId = null;

    public string $therapistName = '';

    public string $therapistEmail = '';

    public string $therapistAvatarInitials = '';

    public string $accountStatus = '';

    public bool $isActive = true;

    public bool $canResendActivationLink = false;

    public string $subscriptionPlan = '';

    public string $subscriptionStatus = '';

    public int $totalPatients = 0;

    public string $renewalDate = '';

    public string $subscriptionEndsAt = '';

    public string $subscriptionEndsAtHuman = '';

    public ?int $subscriptionDaysRemaining = null;

    /** One of: none, active, expiring, expired. Drives the end-date card theme. */
    public string $subscriptionEndsState = 'none';

    /** Raw TherapistExportStatus value of the most recent export request, or null if none exists. */
    public ?string $exportStatus = null;

    public ?int $exportProgressPercent = null;

    public ?string $exportCurrentStep = null;

    public ?int $exportPatientsProcessed = null;

    public ?int $exportTotalPatients = null;

    /** Estimated seconds remaining, derived each tick from observed per-patient throughput so far this run. Null until at least one patient has completed. */
    public ?int $exportEtaSeconds = null;

    public int $exportStatusVersion = 0;

    /** Used to exclude the current account from the unique email rule. */
    public ?int $therapistUserId = null;

    /** @var 'profile'|'subscription'|'quota'|'activity' */
    public string $activeTab = 'profile';

    /** @var array{profile: bool, subscription: bool, quota: bool, activity: bool} */
    public array $loadedTabs = [
        'profile' => true,
        'subscription' => true,
        'quota' => false,
        'activity' => false,
    ];

    protected static ?string $slug = 'therapist-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.TherapistPage.therapist-details';

    protected RequestTherapistExportAction $requestExportAction;

    public function boot(RequestTherapistExportAction $requestExportAction): void
    {
        $this->requestExportAction = $requestExportAction;
    }

    public function mount(): void
    {
        $encodedId = request()->get('therapist_id');

        if ($encodedId === null || $encodedId === '') {
            abort(404);
        }

        try {
            $realId = decrypt($encodedId);
        } catch (Throwable) {
            abort(404);
        }

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect(
                '/next/admin-dashboard/therapist-details?therapist_id='.rawurlencode(EncryptedId::encode((int) $realId)),
                navigate: false,
            );

            return;
        }

        $this->therapistId = (int) $realId;

        $this->loadTherapist($this->therapistId);
    }

    public function loadTab(string $tab): void
    {
        if (! in_array($tab, ['profile', 'subscription', 'quota', 'activity'], true)) {
            return;
        }

        $this->activeTab = $tab;

        if (($this->loadedTabs[$tab] ?? false) === true) {
            return;
        }

        $this->loadedTabs[$tab] = true;
    }

    #[On('therapist-updated')]
    #[On('therapist-subscription-updated')]
    public function refreshTherapistHeader(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->loadTherapist($this->therapistId);
        $this->dispatch('therapist-header-synced');
    }

    public function confirmExportTherapist(): void
    {
        if ($this->therapistUserId === null || $this->therapistUserId <= 0) {
            return;
        }

        $this->authorize('create', TherapistExportRequest::class);

        try {
            $this->requestExportAction->execute($this->therapistUserId, (int) auth()->id());

            $this->refreshExportStatus();

            $this->notifySuccess(
                "Export started — you'll be notified when it's ready.",
            );
        } catch (TherapistExportAlreadyInProgressException $exception) {
            $this->refreshExportStatus();
            $this->notifyWarning($exception->getMessage());
        } catch (Throwable) {
            $this->notifyError(
                'Could not start the export. Please try again.',
            );
        }
    }

    public function getTitle(): string
    {
        return $this->therapistName !== '' ? $this->therapistName : 'Therapist Details';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [
            Therapists::getUrl(panel: 'admin') => 'Therapists',
            null => $this->therapistName,
        ];
    }

    /**
     * Recomputed on page load, immediately after the admin triggers an export,
     * and via wire:poll (see the quick-actions export progress markup) while a
     * request is pending/generating. Completion while the admin is elsewhere on
     * the page is also surfaced via the in-app notification (Task 4).
     */
    public function refreshExportStatus(): void
    {
        $status = app(TherapistExportStatusService::class)->execute(
            (int) ($this->therapistUserId ?? 0),
        );

        $this->exportStatus = $status->status;
        $this->exportProgressPercent = $status->progressPercent;
        $this->exportCurrentStep = $status->currentStep;
        $this->exportPatientsProcessed = $status->patientsProcessed;
        $this->exportTotalPatients = $status->totalPatients;
        $this->exportEtaSeconds = $status->etaSeconds;
        $this->exportStatusVersion++;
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
        $this->therapistEmail = $detail->therapistEmail;
        $this->therapistAvatarInitials = $detail->therapistAvatarInitials;
        $this->isActive = $detail->isActive;
        $this->canResendActivationLink = $detail->canResendActivationLink;
        $this->accountStatus = $detail->accountStatus;
        $this->subscriptionPlan = $detail->subscriptionPlan;
        $this->subscriptionStatus = $detail->subscriptionStatus;
        $this->totalPatients = $detail->totalPatients;
        $this->renewalDate = $detail->renewalDate;
        $this->subscriptionEndsAt = $detail->subscriptionEndsAt;
        $this->subscriptionEndsAtHuman = $detail->subscriptionEndsAtHuman;
        $this->subscriptionDaysRemaining = $detail->subscriptionDaysRemaining;
        $this->subscriptionEndsState = $detail->subscriptionEndsState;

        $this->refreshExportStatus();
    }
}
