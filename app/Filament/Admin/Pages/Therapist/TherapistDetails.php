<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Domains\Exports\Actions\RequestTherapistExportAction;
use App\Domains\Exports\Exceptions\TherapistExportAlreadyInProgressException;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Services\TherapistExportStatusService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Actions\AssignManualDaysToTherapistAction;
use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionWithOptionalExtraDaysAction;
use App\Domains\Subscriptions\Actions\GrantReferralGiftToTherapistAction;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Analytics\Admin\Services\TherapistWhatsAppUsageService;
use App\Domains\Therapists\Actions\AddQuotaLimitAction;
use App\Domains\Therapists\Actions\RemoveQuotaLimitAction;
use App\Domains\Therapists\Actions\ResendTherapistActivationAction;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\Repositories\QuotaLimitRepository;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Services\TherapistAdminDetailService;
use App\Filament\Admin\Concerns\ManagesAdminTherapistProfile;
use App\Filament\Admin\Concerns\ManagesAdminTherapistQuota;
use App\Filament\Admin\Concerns\ManagesAdminTherapistSubscription;
use App\Filament\Admin\Concerns\ManagesAdminTherapistWhatsAppUsage;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use App\Filament\Concerns\MapsTherapistDuplicateUserFields;
use App\Filament\Concerns\NotifiesWithFilament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\On;
use Throwable;

class TherapistDetails extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;
    use ManagesAdminTherapistProfile;
    use ManagesAdminTherapistQuota;
    use ManagesAdminTherapistSubscription;
    use ManagesAdminTherapistWhatsAppUsage;
    use MapsTherapistDuplicateUserFields;
    use NotifiesWithFilament;

    public ?int $therapistId = null;

    public string $therapistName = '';

    public string $therapistEmail = '';

    public string $therapistAvatarInitials = '';

    public string $accountStatus = '';

    public bool $isActive = true;

    public bool $canResendActivationLink = false;

    public bool $therapistHasKnownPassword = false;

    public string $verificationStatus = '';

    public string $subscriptionPlan = '';

    public string $subscriptionStatus = '';

    public string $paymentStatus = '';

    public int $totalPatients = 0;

    public ?int $maxPatients = null;

    /** Plan bundle patient cap from the latest plan subscription; null when unknown. */
    public ?int $planMaxPatients = null;

    public bool $planMaxPatientsUnlimited = false;

    /** Sum of patient-type quota_limits extras. */
    public int $extraPatients = 0;

    /** Display label for the patient limit breakdown (e.g. "500 + 50", "Unlimited", "500"). */
    public string $patientLimitBreakdown = '—';

    public string $storageUsed = '';

    public string $storageLimit = '';

    public int $storagePercent = 0;

    public string $specialty = '';

    public string $registrationDate = '';

    public string $lastLoginAt = '—';

    public string $renewalDate = '';

    public string $subscriptionEndsAt = '';

    public string $subscriptionEndsAtHuman = '';

    public ?int $subscriptionDaysRemaining = null;

    /** One of: none, active, expiring, expired. Drives the end-date card theme. */
    public string $subscriptionEndsState = 'none';

    public string $licenseReviewNotes = '';

    public string $phone = '';

    public string $licenseNb = '';

    public string $clinicAddress = '';

    public string $dateOfBirth = '';

    public string|int $planId = '';

    /** Raw TherapistExportStatus value of the most recent export request, or null if none exists. */
    public ?string $exportStatus = null;

    public ?int $exportProgressPercent = null;

    public ?string $exportCurrentStep = null;

    public ?int $exportPatientsProcessed = null;

    public ?int $exportTotalPatients = null;

    /** Estimated seconds remaining, derived each tick from observed per-patient throughput so far this run. Null until at least one patient has completed. */
    public ?int $exportEtaSeconds = null;

    public int $exportStatusVersion = 0;

    /** ReminderMode value: relative | fixed_time */
    public string $reminderMode = 'relative';

    public string $reminderModeLabel = '24 hours before';

    /** HH:MM when fixed_time; empty for relative. */
    public string $reminderTimeLabel = '';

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

    protected UpdateTherapistAction $updateAction;

    protected ToggleTherapistStatusAction $toggleAction;

    protected StorageService $storageService;

    protected DiscountSubscriptionPlanRepository $discountRepository;

    protected AssignPlanSubscriptionWithOptionalExtraDaysAction $assignPlanWithOptionalExtraDaysAction;

    protected AssignManualDaysToTherapistAction $assignManualDaysAction;

    protected GrantReferralGiftToTherapistAction $grantReferralGiftAction;

    protected AddQuotaLimitAction $addQuotaLimitAction;

    protected RemoveQuotaLimitAction $removeQuotaLimitAction;

    protected QuotaLimitRepository $quotaLimitRepository;

    protected TherapistRepository $therapistRepository;

    protected SubscriptionPlanRepository $planRepository;

    protected ResendTherapistActivationAction $resendActivationAction;

    protected RequestTherapistExportAction $requestExportAction;

    protected TherapistWhatsAppUsageService $whatsappUsageService;

    public function boot(
        UpdateTherapistAction $updateAction,
        ToggleTherapistStatusAction $toggleAction,
        StorageService $storageService,
        DiscountSubscriptionPlanRepository $discountRepository,
        AssignPlanSubscriptionWithOptionalExtraDaysAction $assignPlanWithOptionalExtraDaysAction,
        AssignManualDaysToTherapistAction $assignManualDaysAction,
        GrantReferralGiftToTherapistAction $grantReferralGiftAction,
        AddQuotaLimitAction $addQuotaLimitAction,
        RemoveQuotaLimitAction $removeQuotaLimitAction,
        QuotaLimitRepository $quotaLimitRepository,
        TherapistRepository $therapistRepository,
        SubscriptionPlanRepository $planRepository,
        ResendTherapistActivationAction $resendActivationAction,
        RequestTherapistExportAction $requestExportAction,
        TherapistWhatsAppUsageService $whatsappUsageService,
    ): void {
        $this->updateAction = $updateAction;
        $this->toggleAction = $toggleAction;
        $this->storageService = $storageService;
        $this->discountRepository = $discountRepository;
        $this->assignPlanWithOptionalExtraDaysAction = $assignPlanWithOptionalExtraDaysAction;
        $this->assignManualDaysAction = $assignManualDaysAction;
        $this->grantReferralGiftAction = $grantReferralGiftAction;
        $this->addQuotaLimitAction = $addQuotaLimitAction;
        $this->removeQuotaLimitAction = $removeQuotaLimitAction;
        $this->quotaLimitRepository = $quotaLimitRepository;
        $this->therapistRepository = $therapistRepository;
        $this->planRepository = $planRepository;
        $this->resendActivationAction = $resendActivationAction;
        $this->requestExportAction = $requestExportAction;
        $this->whatsappUsageService = $whatsappUsageService;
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

        $this->therapistId = (int) $realId;

        $this->loadTherapist($this->therapistId);
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        $this->validateAdminTherapistSubscriptionRealtime($propertyName);
        $this->validateAdminTherapistQuotaRealtime($propertyName);
        $this->validateAdminTherapistProfileRealtime($propertyName);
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

    protected function getViewData(): array
    {
        return array_merge(parent::getViewData(), [
            'plansPayload' => $this->plansPayload,
            'adjustStorageQuotaEnabled' => self::ADJUST_STORAGE_QUOTA_ENABLED,
            'reminderMode' => $this->reminderMode,
            'reminderModeLabel' => $this->reminderModeLabel,
            'reminderTimeLabel' => $this->reminderTimeLabel,
        ]);
    }

    protected function loadTherapist(int $therapistId): void
    {
        $this->suppressEditRealtimeValidation = true;

        try {
            $detail = app(TherapistAdminDetailService::class)->execute($therapistId);

            if ($detail === null) {
                abort(404);
            }

            $this->authorize('view', app(TherapistRepository::class)->findById($therapistId));

            $this->therapistUserId = $detail->therapistUserId;
            $this->therapistHasKnownPassword = $detail->therapistHasKnownPassword;
            $this->therapistName = $detail->therapistName;
            $this->therapistEmail = $detail->therapistEmail;
            $this->therapistAvatarInitials = $detail->therapistAvatarInitials;
            $this->isActive = $detail->isActive;
            $this->canResendActivationLink = $detail->canResendActivationLink;
            $this->accountStatus = $detail->accountStatus;
            $this->verificationStatus = $detail->verificationStatus;
            $this->subscriptionPlan = $detail->subscriptionPlan;
            $this->subscriptionStatus = $detail->subscriptionStatus;
            $this->paymentStatus = $detail->paymentStatus;
            $this->totalPatients = $detail->totalPatients;
            $this->maxPatients = $detail->maxPatients;
            $this->planMaxPatientsUnlimited = $detail->planMaxPatientsUnlimited;
            $this->planMaxPatients = $detail->planMaxPatients;
            $this->extraPatients = $detail->extraPatients;
            $this->patientLimitBreakdown = $detail->patientLimitBreakdown;
            $this->storageUsed = '0 GB';
            $this->storageLimit = '10 GB';
            $this->storagePercent = 0;
            $this->specialty = $detail->specialty;
            $this->registrationDate = $detail->registrationDate;
            $this->lastLoginAt = $detail->lastLoginAt;
            $this->phone = $detail->phone;
            $this->licenseNb = $detail->licenseNb;
            $this->clinicAddress = $detail->clinicAddress;
            $this->dateOfBirth = $detail->dateOfBirth;
            $this->planId = $detail->planId;
            $this->reminderMode = $detail->reminderMode;
            $this->reminderModeLabel = $detail->reminderModeLabel;
            $this->reminderTimeLabel = $detail->reminderTimeLabel;
            $this->renewalDate = $detail->renewalDate;
            $this->subscriptionEndsAt = $detail->subscriptionEndsAt;
            $this->subscriptionEndsAtHuman = $detail->subscriptionEndsAtHuman;
            $this->subscriptionDaysRemaining = $detail->subscriptionDaysRemaining;
            $this->subscriptionEndsState = $detail->subscriptionEndsState;
            $this->licenseReviewNotes = $detail->licenseReviewNotes;
            $this->editData = $detail->editData;

            // Behavior freeze: keep storage + WhatsApp side-effects on parent mount/reload.
            $this->refreshStorageStats();
            $this->refreshExportStatus();
            $this->loadWhatsAppUsage();
        } finally {
            $this->suppressEditRealtimeValidation = false;
        }
    }
}
