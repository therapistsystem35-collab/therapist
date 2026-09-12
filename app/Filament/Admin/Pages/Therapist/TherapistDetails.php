<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Exports\Actions\RequestTherapistExportAction;
use App\Domains\Exports\Exceptions\TherapistExportAlreadyInProgressException;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Queries\GetTherapistExportStatusQuery;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Exceptions\QuotaBelowCurrentUsageException;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Services\StorageService;
use App\Domains\System_Loggings\Interface\Services\ITherapistWhatsAppUsageService;
use App\Domains\Subscriptions\Actions\AssignManualDaysToTherapistAction;
use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionWithOptionalExtraDaysAction;
use App\Domains\Subscriptions\Actions\GrantReferralGiftToTherapistAction;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionWithOptionalExtraDaysData;
use App\Domains\Subscriptions\DTO\GrantReferralGiftData;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\Actions\AddQuotaLimitAction;
use App\Domains\Therapists\Actions\RemoveQuotaLimitAction;
use App\Domains\Therapists\Actions\ResendTherapistActivationAction;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\DTO\RemoveQuotaLimitData;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Interface\Repositories\IQuotaLimitRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Queries\LoadTherapistAdminDetailQuery;
use App\Domains\Therapists\Support\TherapistValidationRules;
use App\Domains\Users\Models\User;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use App\Filament\Concerns\MapsTherapistDuplicateUserFields;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

class TherapistDetails extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;
    use MapsTherapistDuplicateUserFields;
    use NotifiesWithFilament;
    use ValidatesCustomDateRangeApply;

    public const ADJUST_STORAGE_QUOTA_ENABLED = false;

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

    public ?int $pendingRemoveQuotaLimitId = null;

    public string $pendingRemoveQuotaLimitLabel = '';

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

    public bool $showAdjustQuotaModal = false;

    public string $adjustQuotaInput = '';

    public string $adjustQuotaError = '';

    /** @var array<string, mixed> */
    public array $storageStats = [
        'used_bytes' => 0,
        'quota_mb' => 5120,
        'quota_bytes' => 5120 * 1024 * 1024,
        'file_count' => 0,
        'used_percent' => 0.0,
        'usage_label' => '0 B',
        'quota_label' => '5.0 GB',
        'used_label' => '0 B / 5.0 GB',
        'status' => 'normal',
        'remaining_label' => '5.0 GB',
    ];

    public int $subscriptionTableVersion = 0;

    public int $storageStatsVersion = 0;

    /** Raw TherapistExportStatus value of the most recent export request, or null if none exists. */
    public ?string $exportStatus = null;

    public ?int $exportProgressPercent = null;

    public ?string $exportCurrentStep = null;

    public ?int $exportPatientsProcessed = null;

    public ?int $exportTotalPatients = null;

    /** Estimated seconds remaining, derived each tick from observed per-patient throughput so far this run. Null until at least one patient has completed. */
    public ?int $exportEtaSeconds = null;

    public int $exportStatusVersion = 0;

    public int $quotaLimitsTableVersion = 0;

    public string $whatsappPeriod = 'monthly';

    public string $whatsappDateFrom = '';

    public string $whatsappDateTo = '';

    /** Backing fields for ValidatesCustomDateRangeApply during WhatsApp custom range Apply. */
    public string $dateFrom = '';

    public string $dateTo = '';

    /** @var array{activation: int, reminders: int, total: int, periodLabel: string} */
    public array $whatsappUsage = [
        'activation' => 0,
        'reminders' => 0,
        'total' => 0,
        'periodLabel' => 'This month',
    ];

    /** ReminderMode value: relative | fixed_time */
    public string $reminderMode = 'relative';

    public string $reminderModeLabel = '24 hours before';

    /** HH:MM when fixed_time; empty for relative. */
    public string $reminderTimeLabel = '';

    public array $planSubscriptionData = [
        'plan_id' => '',
        'duration_months' => '',
        'custom_discount_percent' => null,
        'include_discount' => '0',
        'discount_id' => '',
        'extra_days' => null,
        'extra_days_notes' => null,
    ];

    public array $manualDaysData = [
        'days' => '',
        'notes' => '',
    ];

    public array $referralGiftData = [
        'notes' => '',
    ];

    public array $quotaLimitData = [
        'type' => 'patients',
        'nb' => '',
        'note' => '',
    ];

    /** Used to exclude the current account from the unique email rule. */
    public ?int $therapistUserId = null;

    /** Suppresses realtime validation while programmatically filling editData in loadTherapist(). */
    private bool $suppressEditRealtimeValidation = false;

    public array $editData = [
        'therapist_id' => '',
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'email' => '',
        'phone' => '',
        'date_of_birth' => '',
        'type' => '',
        'license_nb' => '',
        'clinic_address' => '',
        'password' => '',
        'password_confirmation' => '',
    ];

    protected static ?string $slug = 'therapist-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.TherapistPage.therapist-details';

    protected UpdateTherapistAction $updateAction;

    protected ToggleTherapistStatusAction $toggleAction;

    protected IStorageService $storageService;

    protected IDiscountSubscriptionPlanRepository $discountRepository;

    protected AssignPlanSubscriptionWithOptionalExtraDaysAction $assignPlanWithOptionalExtraDaysAction;

    protected AssignManualDaysToTherapistAction $assignManualDaysAction;

    protected GrantReferralGiftToTherapistAction $grantReferralGiftAction;

    protected AddQuotaLimitAction $addQuotaLimitAction;

    protected RemoveQuotaLimitAction $removeQuotaLimitAction;

    protected IQuotaLimitRepository $quotaLimitRepository;

    protected ITherapistRepository $therapistRepository;

    protected ISubscriptionPlanRepository $planRepository;

    protected ResendTherapistActivationAction $resendActivationAction;

    protected RequestTherapistExportAction $requestExportAction;

    protected ITherapistWhatsAppUsageService $whatsappUsageService;

    public function boot(
        UpdateTherapistAction $updateAction,
        ToggleTherapistStatusAction $toggleAction,
        IStorageService $storageService,
        IDiscountSubscriptionPlanRepository $discountRepository,
        AssignPlanSubscriptionWithOptionalExtraDaysAction $assignPlanWithOptionalExtraDaysAction,
        AssignManualDaysToTherapistAction $assignManualDaysAction,
        GrantReferralGiftToTherapistAction $grantReferralGiftAction,
        AddQuotaLimitAction $addQuotaLimitAction,
        RemoveQuotaLimitAction $removeQuotaLimitAction,
        IQuotaLimitRepository $quotaLimitRepository,
        ITherapistRepository $therapistRepository,
        ISubscriptionPlanRepository $planRepository,
        ResendTherapistActivationAction $resendActivationAction,
        RequestTherapistExportAction $requestExportAction,
        ITherapistWhatsAppUsageService $whatsappUsageService,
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

    public function setWhatsAppPeriod(string $period): void
    {
        if (! in_array($period, ['daily', 'weekly', 'monthly', 'yearly'], true)) {
            return;
        }

        $this->whatsappPeriod = $period;
        $this->whatsappDateFrom = '';
        $this->whatsappDateTo = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->loadWhatsAppUsage();
    }

    public function applyWhatsAppDateRange(): void
    {
        $this->dateFrom = $this->whatsappDateFrom;
        $this->dateTo = $this->whatsappDateTo;

        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->loadWhatsAppUsage();
        });

        $this->whatsappDateFrom = $this->dateFrom;
        $this->whatsappDateTo = $this->dateTo;
    }

    public function clearWhatsAppDateRange(): void
    {
        $this->whatsappDateFrom = '';
        $this->whatsappDateTo = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->loadWhatsAppUsage();
    }

    public function canApplyWhatsAppCustomDateRange(): bool
    {
        return ! blank($this->whatsappDateFrom) && ! blank($this->whatsappDateTo);
    }

    protected function rules(): array
    {
        return TherapistValidationRules::editRules($this->therapistUserId);
    }

    protected function messages(): array
    {
        return TherapistValidationRules::editMessages();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function storageQuotaRules(): array
    {
        return [
            'adjustQuotaInput' => [
                'required',
                'numeric',
                'min:'.StorageService::MIN_QUOTA_MB,
                'max:'.StorageService::MAX_QUOTA_MB,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function storageQuotaMessages(): array
    {
        return [
            'adjustQuotaInput.required' => 'Storage quota is required.',
            'adjustQuotaInput.numeric' => 'Storage quota must be a number.',
            'adjustQuotaInput.min' => 'Storage quota must be at least '.StorageService::MIN_QUOTA_MB.' MB (1 GB).',
            'adjustQuotaInput.max' => 'Storage quota must not exceed '.StorageService::MAX_QUOTA_MB.' MB (100 GB).',
        ];
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'manualDaysData.')) {
            $this->validateOnly($propertyName, $this->manualDaysRules(), $this->manualDaysMessages());
        }

        if (str_starts_with($propertyName, 'referralGiftData.')) {
            $this->validateOnly($propertyName, $this->referralGiftRules(), $this->referralGiftMessages());
        }

        if (str_starts_with($propertyName, 'quotaLimitData.')) {
            $this->validateOnly($propertyName, $this->quotaLimitRules(), $this->quotaLimitMessages());
        }

        if ($this->suppressEditRealtimeValidation) {
            return;
        }

        if (! str_starts_with($propertyName, 'editData.')) {
            return;
        }

        $this->validateOnly($propertyName);
    }

    public function resetPlanSubscriptionForm(): void
    {
        $this->resetValidation();
        $this->reset('planSubscriptionData');
    }

    public function resetManualDaysForm(): void
    {
        $this->resetValidation();
        $this->reset('manualDaysData');
    }

    public function resetReferralGiftForm(): void
    {
        $this->resetValidation();
        $this->reset('referralGiftData');
    }

    public function resetQuotaLimitForm(): void
    {
        $this->resetValidation();
        $this->quotaLimitData = [
            'type' => 'patients',
            'nb' => '',
            'note' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitPlanSubscription(array $data): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            return;
        }

        $profile = app(ITherapistRepository::class)->findById((int) $this->therapistId);
        $this->authorize('assignPlan', $profile);
        $this->authorize('assignForTherapist', Subscription::class);

        $this->planSubscriptionData = $data;

        if (($this->planSubscriptionData['extra_days'] ?? '') === '') {
            $this->planSubscriptionData['extra_days'] = null;
        }

        if (($this->planSubscriptionData['extra_days_notes'] ?? '') === '') {
            $this->planSubscriptionData['extra_days_notes'] = null;
        }

        if (($this->planSubscriptionData['custom_discount_percent'] ?? '') === '') {
            $this->planSubscriptionData['custom_discount_percent'] = null;
        }

        $validator = Validator::make(
            ['planSubscriptionData' => $this->planSubscriptionData],
            $this->planSubscriptionRules(),
            $this->planSubscriptionMessages(),
        );

        if ($validator->fails()) {
            $this->failPlanSubscription($validator->errors()->first());

            return;
        }

        $result = $this->assignPlanWithOptionalExtraDaysAction->execute(
            new AssignPlanSubscriptionWithOptionalExtraDaysData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                formData: $this->planSubscriptionData,
            ),
        );

        if (! $result->succeeded) {
            $this->failPlanSubscription($result->errorMessage);

            return;
        }

        $this->resetPlanSubscriptionForm();
        $this->subscriptionTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-subscriptions-changed');

        if ($result->extraDaysFailed) {
            Notification::make()
                ->title('Subscription assigned, but extra days failed')
                ->body('The plan was assigned successfully, but the optional extra days could not be added. You can retry via Add days.')
                ->warning()
                ->send();
        } else {
            Notification::make()
                ->title('Subscription assigned successfully')
                ->success()
                ->send();
        }

        $this->dispatch('close-plan-subscription-modal');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitManualDays(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            $this->failManualDaysSubscription('Therapist context is missing. Please reload the page and try again.');

            return;
        }

        $profile = app(ITherapistRepository::class)->findById((int) $this->therapistId);
        $this->authorize('assignPlan', $profile);
        $this->authorize('assignForTherapist', Subscription::class);

        // Accept values pushed directly from the form so submission does not depend on
        // wire:model sync timing; fall back to the bound state when nothing is passed.
        if ($data !== []) {
            $this->manualDaysData = array_merge($this->manualDaysData, [
                'days' => $data['days'] ?? ($this->manualDaysData['days'] ?? ''),
                'notes' => $data['notes'] ?? ($this->manualDaysData['notes'] ?? ''),
            ]);
        }

        try {
            $this->validate($this->manualDaysRules(), $this->manualDaysMessages());
        } catch (ValidationException $exception) {
            $this->failManualDaysSubscription(
                collect($exception->errors())->flatten()->first()
                    ?? 'Please correct the errors and try again.',
            );

            return;
        }

        try {
            $this->assignManualDaysAction->execute(new AssignManualDaysSubscriptionData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                days: (int) $this->manualDaysData['days'],
                notes: trim((string) ($this->manualDaysData['notes'] ?? '')) !== ''
                    ? trim((string) $this->manualDaysData['notes'])
                    : null,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            $this->failManualDaysSubscription(
                $throwable instanceof \DomainException
                    ? $throwable->getMessage()
                    : 'Could not add subscription days. Please try again.',
            );

            return;
        }

        $this->resetManualDaysForm();
        $this->subscriptionTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-subscriptions-changed');

        Notification::make()
            ->title('Subscription days added successfully')
            ->success()
            ->send();

        $this->dispatch('close-manual-days-subscription-modal');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitReferralGift(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            $this->failReferralGiftSubmission('Therapist context is missing. Please reload the page and try again.');

            return;
        }

        $profile = app(ITherapistRepository::class)->findById((int) $this->therapistId);
        $this->authorize('assignPlan', $profile);
        $this->authorize('assignForTherapist', Subscription::class);

        if ($data !== []) {
            $this->referralGiftData = array_merge($this->referralGiftData, [
                'notes' => $data['notes'] ?? ($this->referralGiftData['notes'] ?? ''),
            ]);
        }

        try {
            $this->validate($this->referralGiftRules(), $this->referralGiftMessages());
        } catch (ValidationException $exception) {
            $this->failReferralGiftSubmission(
                collect($exception->errors())->flatten()->first()
                    ?? 'Please correct the errors and try again.',
            );

            return;
        }

        $adminUserId = auth()->id();

        if ($adminUserId === null) {
            $this->failReferralGiftSubmission('Your admin session expired. Please sign in again.');

            return;
        }

        try {
            $this->grantReferralGiftAction->execute(new GrantReferralGiftData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                adminUserId: (int) $adminUserId,
                notes: trim((string) ($this->referralGiftData['notes'] ?? '')) !== ''
                    ? trim((string) $this->referralGiftData['notes'])
                    : null,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            $this->failReferralGiftSubmission(
                $throwable instanceof \DomainException
                    ? $throwable->getMessage()
                    : 'Could not send the referral gift. Please try again.',
            );

            return;
        }

        $this->resetReferralGiftForm();
        $this->subscriptionTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-subscriptions-changed');

        Notification::make()
            ->title('Referral gift sent successfully')
            ->success()
            ->send();

        $this->dispatch('close-referral-gift-modal');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitQuotaLimit(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            $this->failQuotaLimitSubmission('Therapist context is missing. Please reload the page and try again.');

            return;
        }

        if ($data !== []) {
            $this->quotaLimitData = array_merge($this->quotaLimitData, [
                'type' => $data['type'] ?? ($this->quotaLimitData['type'] ?? 'patients'),
                'nb' => $data['nb'] ?? ($this->quotaLimitData['nb'] ?? ''),
                'note' => $data['note'] ?? ($this->quotaLimitData['note'] ?? ''),
            ]);
        }

        try {
            $this->validate($this->quotaLimitRules(), $this->quotaLimitMessages());
        } catch (ValidationException $exception) {
            $this->failQuotaLimitSubmission(
                collect($exception->errors())->flatten()->first()
                    ?? 'Please correct the errors and try again.',
            );

            return;
        }

        $type = QuotaLimitType::tryFrom((string) $this->quotaLimitData['type']);

        if ($type === null) {
            $this->failQuotaLimitSubmission('Invalid quota type selected.');

            return;
        }

        $this->authorize('create', QuotaLimit::class);

        try {
            $this->addQuotaLimitAction->execute(new AddQuotaLimitData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                type: $type,
                nb: (int) $this->quotaLimitData['nb'],
                note: trim((string) ($this->quotaLimitData['note'] ?? '')) !== ''
                    ? trim((string) $this->quotaLimitData['note'])
                    : null,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            $this->failQuotaLimitSubmission(
                $throwable instanceof \DomainException
                    ? $throwable->getMessage()
                    : 'Could not add the quota increase. Please try again.',
            );

            return;
        }

        $this->resetQuotaLimitForm();
        $this->quotaLimitsTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-quota-limits-changed');

        Notification::make()
            ->title('Quota increase recorded')
            ->success()
            ->send();

        $this->dispatch('close-quota-limit-modal');
    }

    public function removeQuotaLimit(): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            Notification::make()
                ->title('Therapist context is missing. Please reload the page and try again.')
                ->danger()
                ->send();

            return;
        }

        if ($this->pendingRemoveQuotaLimitId === null || $this->pendingRemoveQuotaLimitId <= 0) {
            Notification::make()
                ->title('No quota increase selected to remove.')
                ->danger()
                ->send();

            return;
        }

        $quotaLimit = $this->quotaLimitRepository->findOwnedByTherapist(
            (int) $this->pendingRemoveQuotaLimitId,
            (int) $this->therapistUserId,
        );

        if ($quotaLimit === null) {
            Notification::make()
                ->title('No quota increase selected to remove.')
                ->danger()
                ->send();

            return;
        }

        $this->authorize('delete', $quotaLimit);

        try {
            $this->removeQuotaLimitAction->execute(new RemoveQuotaLimitData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                quotaLimitId: (int) $this->pendingRemoveQuotaLimitId,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            Notification::make()
                ->title(
                    $throwable instanceof \DomainException
                        ? $throwable->getMessage()
                        : 'Could not remove the quota increase. Please try again.',
                )
                ->danger()
                ->send();

            $this->dispatch('close-remove-quota-limit-modal');

            return;
        }

        $this->pendingRemoveQuotaLimitId = null;
        $this->pendingRemoveQuotaLimitLabel = '';
        $this->quotaLimitsTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-quota-limits-changed');

        Notification::make()
            ->title('Quota increase removed')
            ->success()
            ->send();

        $this->dispatch('close-remove-quota-limit-modal');
    }

    /**
     * @return Collection<int, SubscriptionPlanModel>
     */
    public function getSelectableSubscriptionPlansProperty(): Collection
    {
        return $this->planRepository->listAll(isActive: true);
    }

    /**
     * Human-readable list of the durations a discount applies to (e.g. "1, 3 & 6 months").
     *
     * @param  list<int>  $months
     */
    private function formatDiscountDurations(array $months): string
    {
        if ($months === []) {
            return 'No durations';
        }

        $labels = array_map(
            static fn (int $value): string => $value === 1 ? '1 month' : $value.' months',
            $months,
        );

        if (count($labels) === 1) {
            return $labels[0];
        }

        $last = array_pop($labels);

        return implode(', ', $labels).' & '.$last;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getPlansPayloadProperty(): array
    {
        $plans = $this->selectableSubscriptionPlans;
        $planIds = $plans->map(fn ($plan): int => (int) $plan->id)->values()->all();
        $discountsByPlanId = $this->discountRepository->findActiveForPlanIds($planIds);

        $payload = [];

        foreach ($plans as $plan) {
            $discount = $discountsByPlanId[(int) $plan->id] ?? null;
            $discountPayload = null;

            if ($discount !== null) {
                $isPercentage = $discount->discount_type === DiscountType::Percentage;
                $value = (float) $discount->discount_value;
                $valueLabel = $isPercentage
                    ? rtrim(rtrim(number_format($value, 2), '0'), '.').'%'
                    : '$'.(($value === floor($value)) ? number_format($value, 0) : number_format($value, 2));

                $discountDurations = [];

                foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
                    if (SubscriptionPlanPricing::discountAppliesToPeriod($discount, $months)) {
                        $discountDurations[] = $months;
                    }
                }

                $discountPayload = [
                    'id' => (int) $discount->id,
                    'type' => $isPercentage ? 'percentage' : 'fixed',
                    'value' => $value,
                    'label' => $valueLabel.' off',
                    'desc' => $valueLabel.' off'
                        .($discount->expiry_date !== null ? ' · valid until '.$discount->expiry_date->format('Y-m-d') : ''),
                    'durations' => $discountDurations,
                    'durations_label' => $this->formatDiscountDurations($discountDurations),
                ];
            }

            $durations = [];

            foreach (SubscriptionPlanPricing::billingPeriodMonths() as $months) {
                if (SubscriptionPlanPricing::planSupportsPeriod($plan, $months)) {
                    $durations[] = $months;
                }
            }

            $payload[(string) $plan->id] = [
                'id' => (int) $plan->id,
                'name' => (string) $plan->name,
                'price' => (float) $plan->price,
                'durations' => $durations,
                'duration_days' => $plan->duration_days !== null && (int) $plan->duration_days > 0
                    ? (int) $plan->duration_days
                    : null,
                'allows_custom' => SubscriptionPlanPricing::supportsCustomTerms($plan),
                'discount' => $discountPayload,
            ];
        }

        return $payload;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function planSubscriptionRules(): array
    {
        return [
            'planSubscriptionData.plan_id' => [
                'required',
                'integer',
                'exists:subscription_plans,id',
            ],
            'planSubscriptionData.duration_months' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $raw = (string) $value;

                    if (preg_match('/^d:([1-9]\d{0,3})$/', $raw, $matches) === 1) {
                        $days = (int) $matches[1];

                        if ($days < 1 || $days > 1000) {
                            $fail('Invalid duration selected.');
                        }

                        return;
                    }

                    if (preg_match('/^c:(\d{1,2})$/', $raw, $matches) === 1) {
                        if (! SubscriptionPlanPricing::isValidCustomMonths((int) $matches[1])) {
                            $fail('Custom duration must be between 1 and 12 months.');
                        }

                        return;
                    }

                    if (! in_array($raw, ['1', '12'], true)) {
                        $fail('Invalid duration selected.');
                    }
                },
            ],
            'planSubscriptionData.custom_discount_percent' => [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
            ],
            'planSubscriptionData.include_discount' => [
                'nullable',
                'in:0,1',
            ],
            'planSubscriptionData.discount_id' => [
                'nullable',
                'integer',
                'exists:discount_subscription_plans,id',
            ],
            'planSubscriptionData.extra_days' => [
                'nullable',
                'integer',
                'min:1',
                'max:1000',
            ],
            'planSubscriptionData.extra_days_notes' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function planSubscriptionMessages(): array
    {
        return [
            'planSubscriptionData.plan_id.required' => 'Please select a subscription plan.',
            'planSubscriptionData.plan_id.exists' => 'Selected plan is invalid.',
            'planSubscriptionData.duration_months.required' => 'Please select a subscription duration.',
            'planSubscriptionData.duration_months.in' => 'Invalid duration selected.',
            'planSubscriptionData.custom_discount_percent.numeric' => 'Custom discount must be a number.',
            'planSubscriptionData.custom_discount_percent.min' => 'Custom discount cannot be negative.',
            'planSubscriptionData.custom_discount_percent.max' => 'Custom discount cannot exceed 100 percent.',
            'planSubscriptionData.discount_id.exists' => 'The selected discount is invalid.',
            'planSubscriptionData.extra_days.integer' => 'Extra days must be a whole number.',
            'planSubscriptionData.extra_days.min' => 'Extra days must be at least 1.',
            'planSubscriptionData.extra_days.max' => 'Extra days cannot exceed 1000.',
            'planSubscriptionData.extra_days_notes.max' => 'Notes must not exceed 500 characters.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function manualDaysRules(): array
    {
        return [
            'manualDaysData.days' => [
                'required',
                'integer',
                'min:1',
                'max:1000',
            ],
            'manualDaysData.notes' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function manualDaysMessages(): array
    {
        return [
            'manualDaysData.days.required' => 'Enter the number of days to add.',
            'manualDaysData.days.integer' => 'Days must be a whole number.',
            'manualDaysData.days.min' => 'Add at least 1 day.',
            'manualDaysData.days.max' => 'Days cannot exceed 1000.',
            'manualDaysData.notes.max' => 'Notes must not exceed 500 characters.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function referralGiftRules(): array
    {
        return [
            'referralGiftData.notes' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function referralGiftMessages(): array
    {
        return [
            'referralGiftData.notes.max' => 'Notes must not exceed 500 characters.',
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function quotaLimitRules(): array
    {
        $type = (string) ($this->quotaLimitData['type'] ?? 'patients');

        $nbRules = [
            'required',
            'integer',
            'min:1',
        ];

        if ($type === QuotaLimitType::Storage->value) {
            $nbRules[] = 'max:102400';
        } else {
            $nbRules[] = 'max:1000';
        }

        return [
            'quotaLimitData.type' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (QuotaLimitType $case): string => $case->value,
                    QuotaLimitType::cases(),
                )),
            ],
            'quotaLimitData.nb' => $nbRules,
            'quotaLimitData.note' => [
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function quotaLimitMessages(): array
    {
        return [
            'quotaLimitData.type.required' => 'Select a quota type.',
            'quotaLimitData.type.in' => 'Invalid quota type selected.',
            'quotaLimitData.nb.required' => 'Enter the amount to add.',
            'quotaLimitData.nb.integer' => 'Amount must be a whole number.',
            'quotaLimitData.nb.min' => 'Add at least 1.',
            'quotaLimitData.nb.max' => 'Amount exceeds the allowed maximum for this type.',
            'quotaLimitData.note.max' => 'Note must not exceed 500 characters.',
        ];
    }

    private function notifySubscriptionFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not update subscription')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    private function notifyQuotaLimitFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not add quota increase')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    private function failPlanSubscription(?string $message = null): void
    {
        $this->notifySubscriptionFailed($message);
        $this->dispatch('close-plan-subscription-modal');
    }

    private function failManualDaysSubscription(?string $message = null): void
    {
        $this->notifySubscriptionFailed($message);
        $this->dispatch('close-manual-days-subscription-modal');
    }

    private function failReferralGiftSubmission(?string $message = null): void
    {
        $this->notifySubscriptionFailed($message);
        $this->dispatch('close-referral-gift-modal');
    }

    private function failQuotaLimitSubmission(?string $message = null): void
    {
        $this->notifyQuotaLimitFailed($message);
        $this->dispatch('close-quota-limit-modal');
    }

    private function failStorageQuotaSave(string $message, bool $keepModalOpen = false): void
    {
        if ($keepModalOpen) {
            $this->adjustQuotaError = $message;
            $this->showAdjustQuotaModal = true;

            return;
        }

        $this->closeAdjustQuotaModal();
        $this->notifyError($message);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTherapistData(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            Notification::make()
                ->title('Could not update therapist')
                ->body('Therapist context is missing. Please reload the page and try again.')
                ->danger()
                ->send();

            return;
        }

        $profile = $this->therapistRepository->find((int) $this->therapistId);

        if ($profile === null) {
            abort(404);
        }

        $this->authorize('update', $profile);

        // Accept the values pushed straight from the form so the update does not depend on
        // wire:model sync timing; only known keys are merged (therapist_id stays server-trusted).
        if ($data !== []) {
            $this->editData = array_merge(
                $this->editData,
                array_intersect_key($data, $this->editData),
            );
        }

        $this->editData['phone'] = app(PhoneE164Normalizer::class)->format($this->editData['phone']) ?? '';

        $this->validate();

        $dto = UpdateTherapistDTO::fromArray([
            'first_name' => $this->editData['first_name'],
            'middle_name' => $this->editData['middle_name'],
            'last_name' => $this->editData['last_name'],
            'email' => $this->editData['email'],
            'type' => $this->editData['type'],
            'license_nb' => $this->editData['license_nb'],
            'phone' => $this->editData['phone'],
            'date_of_birth' => $this->editData['date_of_birth'],
            'clinic_address' => $this->editData['clinic_address'],
        ]);

        try {
            $this->updateAction->execute(
                (int) $this->therapistId,
                $dto,
            );
        } catch (InvalidTherapistDataException $exception) {
            $this->notifyUpdateTherapistFailed($exception->getMessage());

            return;
        } catch (UniqueConstraintViolationException $exception) {
            $this->notifyUpdateTherapistFailed($this->duplicateUserFieldMessage($exception));

            return;
        } catch (Throwable $throwable) {
            report($throwable);

            $this->notifyUpdateTherapistFailed(
                'An unexpected error occurred while updating the therapist. Please try again.',
            );

            return;
        }

        $newPassword = trim((string) ($this->editData['password'] ?? ''));

        if ($newPassword !== '' && $this->therapistUserId !== null) {
            $user = User::query()->findOrFail($this->therapistUserId);
            app(AdminResetUserPasswordAction::class)->execute($user, $newPassword);
        }

        Notification::make()
            ->title('Therapist updated successfully')
            ->success()
            ->send();

        // Reload the page so every info section reflects the freshly saved data.
        $this->redirect(
            static::getUrl(['therapist_id' => encrypt((int) $this->therapistId)]),
            navigate: true,
        );
    }

    private function notifyUpdateTherapistFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not update therapist')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();

        if ($this->therapistId !== null && $this->therapistId > 0) {
            $this->loadTherapist($this->therapistId);
        }
    }

    public function setTherapistActive(int $therapistId, bool $isActive): void
    {
        if ($this->therapistId === null || $this->therapistId !== $therapistId) {
            return;
        }

        $profile = $this->therapistRepository->find($therapistId);

        if ($profile === null) {
            return;
        }

        $this->authorize('update', $profile);

        $this->toggleAction->execute($therapistId, $isActive);

        $this->isActive = $isActive;
        $this->accountStatus = $isActive ? 'Active' : 'Suspended';

        Notification::make()
            ->title($isActive ? 'Therapist activated' : 'Therapist deactivated')
            ->status($isActive ? 'success' : 'warning')
            ->send();
    }

    public function toggleTherapistActive(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->setTherapistActive($this->therapistId, ! $this->isActive);
    }

    public function resendActivationLink(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0 || ! $this->canResendActivationLink) {
            return;
        }

        $this->authorize('create', AccountActivationToken::class);

        try {
            $sent = $this->resendActivationAction->execute(new ResendTherapistActivationData(
                therapistId: (int) $this->therapistId,
                actorUserId: (int) auth()->id(),
            ));

            if (! $sent) {
                $this->notifyWarning('This therapist has already activated their account.');

                return;
            }

            $this->notifySuccess(
                'Activation link sent. The therapist will receive a WhatsApp message to set their password.',
            );
        } catch (ActivationRateLimitException) {
            $this->notifyWarning(
                'Activation link already sent recently. Please wait before resending.',
            );
        } catch (MessageDeliveryException) {
            $this->notifyError(
                'Could not send activation link. WhatsApp delivery failed — please try again later.',
            );
        } catch (Throwable) {
            $this->notifyError(
                'Could not send activation link. Please try again.',
            );
        }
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

    public function openAdjustQuotaModal(): void
    {
        if (! self::ADJUST_STORAGE_QUOTA_ENABLED) {
            return;
        }

        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $stats = $this->storageService->getStats($this->therapistId);

        $this->adjustQuotaInput = (string) $stats['quota_mb'];
        $this->adjustQuotaError = '';
        $this->showAdjustQuotaModal = true;
    }

    public function closeAdjustQuotaModal(): void
    {
        $this->showAdjustQuotaModal = false;
        $this->adjustQuotaInput = '';
        $this->adjustQuotaError = '';
    }

    public function addToAdjustQuota(int $mb): void
    {
        if (! self::ADJUST_STORAGE_QUOTA_ENABLED) {
            return;
        }

        $current = (int) $this->adjustQuotaInput;

        if ($current <= 0 && $this->therapistId !== null && $this->therapistId > 0) {
            $current = (int) $this->storageService->getStats($this->therapistId)['quota_mb'];
        }

        $this->adjustQuotaInput = (string) ($current + $mb);
    }

    public function saveStorageQuota(?string $quotaInput = null): void
    {
        if (! self::ADJUST_STORAGE_QUOTA_ENABLED) {
            return;
        }

        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $profile = $this->therapistRepository->find((int) $this->therapistId);

        if ($profile === null) {
            return;
        }

        $this->authorize('update', $profile);

        if ($quotaInput !== null) {
            $this->adjustQuotaInput = $quotaInput;
        }

        try {
            $this->validate($this->storageQuotaRules(), $this->storageQuotaMessages());
        } catch (ValidationException $exception) {
            $this->failStorageQuotaSave(
                collect($exception->errors())->flatten()->first()
                    ?? 'Invalid storage quota.',
            );

            return;
        }

        try {
            $this->storageService->updateQuota(new UpdateStorageQuotaData(
                therapistProfileId: $this->therapistId,
                quotaMb: (int) $this->adjustQuotaInput,
            ));
        } catch (QuotaBelowCurrentUsageException|InvalidArgumentException $exception) {
            $this->failStorageQuotaSave($exception->getMessage(), keepModalOpen: true);

            return;
        }

        $this->closeAdjustQuotaModal();

        $this->refreshStorageStats();

        $this->notifySuccess('Storage quota updated.');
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

    private function refreshStorageStats(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->storageStats = $this->storageService->getStats($this->therapistId);
        $this->storageStatsVersion++;
    }

    /**
     * Recomputed on page load, immediately after the admin triggers an export,
     * and via wire:poll (see the quick-actions export progress markup) while a
     * request is pending/generating. Completion while the admin is elsewhere on
     * the page is also surfaced via the in-app notification (Task 4).
     */
    public function refreshExportStatus(): void
    {
        $status = app(GetTherapistExportStatusQuery::class)->execute(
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

    private function loadTherapist(int $therapistId): void
    {
        $this->suppressEditRealtimeValidation = true;

        try {
            $detail = app(LoadTherapistAdminDetailQuery::class)->execute($therapistId);

            if ($detail === null) {
                abort(404);
            }

            $this->authorize('view', app(ITherapistRepository::class)->findById($therapistId));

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

            $this->refreshStorageStats();
            $this->refreshExportStatus();
            $this->loadWhatsAppUsage();
        } finally {
            $this->suppressEditRealtimeValidation = false;
        }
    }

    private function loadWhatsAppUsage(): void
    {
        if ($this->therapistUserId === null || $this->therapistUserId <= 0) {
            $this->whatsappUsage = [
                'activation' => 0,
                'reminders' => 0,
                'total' => 0,
                'periodLabel' => 'This month',
            ];

            return;
        }

        $this->whatsappUsage = $this->whatsappUsageService->getUsage(
            (int) $this->therapistUserId,
            $this->whatsappPeriod,
            $this->whatsappDateFrom !== '' ? $this->whatsappDateFrom : null,
            $this->whatsappDateTo !== '' ? $this->whatsappDateTo : null,
        )->toArray();
    }
}
