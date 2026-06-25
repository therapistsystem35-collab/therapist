<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Core\Auth\Actions\AdminResetUserPasswordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Subscriptions\Actions\AssignManualDaysToTherapistAction;
use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionToTherapistAction;
use App\Domains\Subscriptions\DTO\AssignManualDaysSubscriptionData;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Therapists\Actions\AddQuotaLimitAction;
use App\Domains\Therapists\Actions\ResendTherapistActivationAction;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\DTO\ResendTherapistActivationData;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use BackedEnum;
use Illuminate\Validation\Rule;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

class TherapistDetails extends Page
{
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

    public string $storageUsed = '';

    public string $storageLimit = '';

    public int $storagePercent = 0;

    public string $specialty = '';

    public string $registrationDate = '';

    public string $lastActivity = '';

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

    public int $subscriptionTableVersion = 0;

    public int $quotaLimitsTableVersion = 0;

    public array $planSubscriptionData = [
        'plan_id' => '',
        'duration_months' => '',
        'include_discount' => '0',
        'discount_id' => '',
    ];

    public array $manualDaysData = [
        'days' => '',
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

    protected AssignPlanSubscriptionToTherapistAction $assignPlanSubscriptionAction;

    protected AssignManualDaysToTherapistAction $assignManualDaysAction;

    protected AddQuotaLimitAction $addQuotaLimitAction;

    protected ResendTherapistActivationAction $resendActivationAction;

    public function boot(
        UpdateTherapistAction $updateAction,
        ToggleTherapistStatusAction $toggleAction,
        IStorageService $storageService,
        IDiscountSubscriptionPlanRepository $discountRepository,
        AssignPlanSubscriptionToTherapistAction $assignPlanSubscriptionAction,
        AssignManualDaysToTherapistAction $assignManualDaysAction,
        AddQuotaLimitAction $addQuotaLimitAction,
        ResendTherapistActivationAction $resendActivationAction,
    ): void {
        $this->updateAction = $updateAction;
        $this->toggleAction = $toggleAction;
        $this->storageService = $storageService;
        $this->discountRepository = $discountRepository;
        $this->assignPlanSubscriptionAction = $assignPlanSubscriptionAction;
        $this->assignManualDaysAction = $assignManualDaysAction;
        $this->addQuotaLimitAction = $addQuotaLimitAction;
        $this->resendActivationAction = $resendActivationAction;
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

    protected function rules(): array
    {
        return [
            'editData.first_name' => [
                'required',
                'string',
                'min:1',
                'max:100',
            ],
            'editData.middle_name' => [
                'nullable',
                'string',
                'max:100',
            ],
            'editData.last_name' => [
                'required',
                'string',
                'min:1',
                'max:100',
            ],
            'editData.email' => [
                'required',
                'email:rfc',
                ...($this->therapistUserId !== null
                    ? [Rule::unique('users', 'email')->ignore($this->therapistUserId)]
                    : [Rule::unique('users', 'email')]),
            ],
            'editData.phone' => [
                'required',
                'string',
                'regex:/^\+[1-9]\d{6,14}$/',
            ],
            'editData.date_of_birth' => [
                'required',
                'date',
                'before:today',
                'after:1900-01-01',
            ],
            'editData.type' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (TherapistType $case): string => $case->value,
                    TherapistType::cases(),
                )),
            ],
            'editData.license_nb' => [
                'nullable',
                'string',
                'max:50',
            ],
            'editData.clinic_address' => [
                'nullable',
                'string',
                'max:255',
            ],
            'editData.password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'editData.email.required' => 'Email address is required.',
            'editData.email.email' => 'Please enter a valid email address.',
            'editData.email.unique' => 'This email is already registered.',
            'editData.first_name.required' => 'First name is required.',
            'editData.first_name.min' => 'First name must be at least 1 character.',
            'editData.first_name.max' => 'First name must not exceed 100 characters.',
            'editData.middle_name.max' => 'Middle name must not exceed 100 characters.',
            'editData.last_name.required' => 'Last name is required.',
            'editData.last_name.min' => 'Last name must be at least 1 character.',
            'editData.last_name.max' => 'Last name must not exceed 100 characters.',
            'editData.phone.required' => 'Phone number is required.',
            'editData.phone.regex' => 'Phone number must start with + followed by digits (e.g. +9613000001).',
            'editData.date_of_birth.required' => 'Date of birth is required.',
            'editData.date_of_birth.date' => 'Please enter a valid date.',
            'editData.date_of_birth.before' => 'Date of birth cannot be in the future.',
            'editData.date_of_birth.after' => 'Please enter a valid date of birth.',
            'editData.type.required' => 'Please select a therapist type.',
            'editData.type.in' => 'Invalid therapist type selected.',
            'editData.password.min' => 'Password must be at least 8 characters.',
            'editData.password.confirmed' => 'Password confirmation does not match.',
        ];
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'manualDaysData.')) {
            $this->validateOnly($propertyName, $this->manualDaysRules(), $this->manualDaysMessages());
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

        $this->planSubscriptionData = $data;

        $validator = Validator::make(
            ['planSubscriptionData' => $this->planSubscriptionData],
            $this->planSubscriptionRules(),
            $this->planSubscriptionMessages(),
        );

        if ($validator->fails()) {
            $this->notifySubscriptionFailed($validator->errors()->first());

            return;
        }

        $planId = (int) $this->planSubscriptionData['plan_id'];
        $plan = SubscriptionPlanModel::query()->find($planId);

        if ($plan === null || ! $plan->is_active) {
            $this->notifySubscriptionFailed('Selected plan is invalid.');

            return;
        }

        $durationMonths = (int) $this->planSubscriptionData['duration_months'];

        if (! SubscriptionPlanPricing::planSupportsPeriod($plan, $durationMonths)) {
            $this->notifySubscriptionFailed('The selected duration is not available for this plan.');

            return;
        }

        $discountId = null;
        $includeDiscount = in_array((string) ($this->planSubscriptionData['include_discount'] ?? '0'), ['1', 'true'], true);

        if ($includeDiscount) {
            $eligibleDiscount = $this->discountRepository->findActiveForPlan($planId);

            if ($eligibleDiscount === null) {
                $this->notifySubscriptionFailed('No active discount is available for this plan.');

                return;
            }

            if (! SubscriptionPlanPricing::discountAppliesToPeriod($eligibleDiscount, $durationMonths)) {
                $this->notifySubscriptionFailed('The active discount does not apply to the selected duration.');

                return;
            }

            $discountId = (int) $eligibleDiscount->id;
        }

        try {
            $this->assignPlanSubscriptionAction->execute(new AssignPlanSubscriptionData(
                therapistProfileId: (int) $this->therapistId,
                therapistUserId: (int) $this->therapistUserId,
                planId: $planId,
                durationMonths: $durationMonths,
                discountId: $discountId,
            ));
        } catch (Throwable $throwable) {
            report($throwable);
            $this->notifySubscriptionFailed(
                $throwable instanceof \DomainException
                    ? $throwable->getMessage()
                    : 'Could not assign the subscription. Please try again.',
            );

            return;
        }

        $this->resetPlanSubscriptionForm();
        $this->subscriptionTableVersion++;
        $this->loadTherapist((int) $this->therapistId);
        $this->dispatch('therapist-subscriptions-changed');

        Notification::make()
            ->title('Subscription assigned successfully')
            ->success()
            ->send();

        $this->dispatch('close-plan-subscription-modal');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitManualDays(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            $this->notifySubscriptionFailed('Therapist context is missing. Please reload the page and try again.');

            return;
        }

        // Accept values pushed directly from the form so submission does not depend on
        // wire:model sync timing; fall back to the bound state when nothing is passed.
        if ($data !== []) {
            $this->manualDaysData = array_merge($this->manualDaysData, [
                'days' => $data['days'] ?? ($this->manualDaysData['days'] ?? ''),
                'notes' => $data['notes'] ?? ($this->manualDaysData['notes'] ?? ''),
            ]);
        }

        $this->validate($this->manualDaysRules(), $this->manualDaysMessages());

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
            $this->notifySubscriptionFailed(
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
    public function submitQuotaLimit(array $data = []): void
    {
        if ($this->therapistId === null || $this->therapistUserId === null) {
            $this->notifyQuotaLimitFailed('Therapist context is missing. Please reload the page and try again.');

            return;
        }

        if ($data !== []) {
            $this->quotaLimitData = array_merge($this->quotaLimitData, [
                'type' => $data['type'] ?? ($this->quotaLimitData['type'] ?? 'patients'),
                'nb' => $data['nb'] ?? ($this->quotaLimitData['nb'] ?? ''),
                'note' => $data['note'] ?? ($this->quotaLimitData['note'] ?? ''),
            ]);
        }

        $this->validate($this->quotaLimitRules(), $this->quotaLimitMessages());

        $type = QuotaLimitType::tryFrom((string) $this->quotaLimitData['type']);

        if ($type === null) {
            $this->notifyQuotaLimitFailed('Invalid quota type selected.');

            return;
        }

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
            $this->notifyQuotaLimitFailed(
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

    /**
     * @return Collection<int, SubscriptionPlanModel>
     */
    public function getSelectableSubscriptionPlansProperty(): Collection
    {
        return SubscriptionPlanModel::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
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
        $payload = [];

        foreach ($this->selectableSubscriptionPlans as $plan) {
            $discount = $this->discountRepository->findActiveForPlan((int) $plan->id);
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
                'integer',
                'in:1,3,6,12',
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
            'planSubscriptionData.discount_id.exists' => 'The selected discount is invalid.',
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

    private function dispatchPageToast(string $message, string $type = 'success'): void
    {
        $detail = json_encode([
            'type' => $type,
            'message' => $message,
        ], JSON_THROW_ON_ERROR);

        $this->js(<<<JS
            window.dispatchEvent(new CustomEvent('notify', { detail: {$detail} }));
        JS);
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

        // Accept the values pushed straight from the form so the update does not depend on
        // wire:model sync timing; only known keys are merged (therapist_id stays server-trusted).
        if ($data !== []) {
            $this->editData = array_merge(
                $this->editData,
                array_intersect_key($data, $this->editData),
            );
        }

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

        $this->updateAction->execute(
            (int) $this->therapistId,
            $dto,
        );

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

    public function resetEditForm(): void
    {
        $this->resetValidation();

        if ($this->therapistId !== null && $this->therapistId > 0) {
            $this->loadTherapist($this->therapistId);
        }
    }

    public function toggleTherapistActive(): void
    {
        $this->setTherapistActive(! $this->isActive);
    }

    public function resendActivationLink(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0 || ! $this->canResendActivationLink) {
            return;
        }

        try {
            $sent = $this->resendActivationAction->execute(new ResendTherapistActivationData(
                therapistId: (int) $this->therapistId,
                actorUserId: (int) auth()->id(),
            ));

            if (! $sent) {
                $this->dispatchPageToast(
                    'This therapist has already activated their account.',
                    'warning',
                );

                return;
            }

            $this->dispatchPageToast(
                'Activation link sent. The therapist will receive a WhatsApp message to set their password.',
            );
        } catch (ActivationRateLimitException) {
            $this->dispatchPageToast(
                'Activation link already sent recently. Please wait before resending.',
                'warning',
            );
        } catch (MessageDeliveryException) {
            $this->dispatchPageToast(
                'Could not send activation link. WhatsApp delivery failed — please try again later.',
                'error',
            );
        } catch (Throwable) {
            $this->dispatchPageToast(
                'Could not send activation link. Please try again.',
                'error',
            );
        }
    }

    public function setTherapistActive(bool $isActive): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        $this->toggleAction->execute((int) $this->therapistId, $isActive);

        $this->isActive = $isActive;
        $this->accountStatus = $isActive ? 'Active' : 'Suspended';

        Notification::make()
            ->title($isActive ? 'Therapist activated' : 'Therapist deactivated')
            ->status($isActive ? 'success' : 'warning')
            ->send();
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
        $current = (int) $this->adjustQuotaInput;

        if ($current <= 0 && $this->therapistId !== null && $this->therapistId > 0) {
            $current = (int) $this->storageService->getStats($this->therapistId)['quota_mb'];
        }

        $this->adjustQuotaInput = (string) ($current + $mb);
    }

    public function saveStorageQuota(): void
    {
        if ($this->therapistId === null || $this->therapistId <= 0) {
            return;
        }

        try {
            $this->storageService->updateQuota(new UpdateStorageQuotaData(
                therapistProfileId: $this->therapistId,
                quotaMb: (int) $this->adjustQuotaInput,
            ));
        } catch (InvalidArgumentException $exception) {
            $this->adjustQuotaError = $exception->getMessage();

            return;
        }

        $this->closeAdjustQuotaModal();

        $this->dispatch('notify', type: 'success', message: 'Storage quota updated.');
    }

    protected function getViewData(): array
    {
        $storageStats = $this->therapistId !== null && $this->therapistId > 0
            ? $this->storageService->getStats($this->therapistId)
            : [
                'used_bytes' => 0,
                'quota_mb' => 5120,
                'quota_bytes' => 5120 * 1024 * 1024,
                'file_count' => 0,
                'used_percent' => 0.0,
                'used_label' => '0 B / 5.0 GB',
                'status' => 'normal',
                'remaining_label' => '5.0 GB',
            ];

        return array_merge(parent::getViewData(), [
            'storageStats' => $storageStats,
            'plansPayload' => $this->plansPayload,
        ]);
    }

    private function loadTherapist(int $therapistId): void
    {
        $this->suppressEditRealtimeValidation = true;

        try {
            $profile = TherapistProfile::query()
                ->with([
                    'user',
                    'user.subscriptions.plan',
                ])
                ->find($therapistId);

            if ($profile === null) {
                abort(404);
            }

            $user = $profile->user;
            $this->therapistUserId = (int) $user->id;
            $this->therapistHasKnownPassword = $user->hasKnownPassword();

            $subscription = $user->subscriptions()->latest('id')->first();

            $this->therapistName = $user->fullName();
            $this->therapistEmail = $user->email;
            $this->therapistAvatarInitials = mb_strtoupper($user->initials());

            $this->isActive = (bool) $user->is_active;
            $this->canResendActivationLink = trim((string) ($user->phone ?? '')) !== ''
                && $user->canReceiveActivationResend();
            $this->accountStatus = $this->isActive ? 'Active' : 'Suspended';
            $this->verificationStatus = 'Verified';

            $this->subscriptionPlan = $subscription?->plan?->name
                ?? (is_array($subscription?->plan_json) ? ($subscription->plan_json['name'] ?? 'None') : 'None');

            $subscriptionExpired = $profile->subscription_ends_at !== null
                && $profile->subscription_ends_at->isPast();
            $this->subscriptionStatus = $profile->subscription_ends_at === null && $subscription === null
                ? 'None'
                : ($subscriptionExpired ? 'Expired' : 'Active');
            $this->paymentStatus = $this->subscriptionStatus;

            $this->totalPatients = Patient::query()
                ->where('therapist_id', (int) $profile->id)
                ->count();
            $this->maxPatients = $profile->max_patients !== null
                ? (int) $profile->max_patients
                : null;
            $this->storageUsed = '0 GB';
            $this->storageLimit = '10 GB';
            $this->storagePercent = 0;

            $this->specialty = $profile->type instanceof BackedEnum
                ? $profile->type->value
                : ($profile->type ?? 'N/A');
            $this->registrationDate = $profile->created_at?->format('Y-m-d') ?? 'N/A';
            $this->lastActivity = $user->updated_at?->diffForHumans() ?? 'N/A';
            $this->phone = $user->phone ?? '';
            $this->licenseNb = $profile->license_nb ?? '';
            $this->clinicAddress = $profile->clinic_address ?? '';
            $this->dateOfBirth = $user->date_of_birth?->format('Y-m-d') ?? '';
            $this->planId = $subscription?->plan_id ?? '';

            $this->renewalDate = $profile->subscription_ends_at?->format('Y-m-d') ?? 'N/A';

            $endsAt = $profile->subscription_ends_at;

            if ($endsAt === null) {
                $this->subscriptionEndsAt = '';
                $this->subscriptionEndsAtHuman = '';
                $this->subscriptionDaysRemaining = null;
                $this->subscriptionEndsState = 'none';
            } else {
                $this->subscriptionEndsAt = $endsAt->format('M j, Y · H:i');
                $this->subscriptionEndsAtHuman = $endsAt->diffForHumans();
                // Whole days remaining (negative once expired).
                $this->subscriptionDaysRemaining = (int) now()->startOfDay()->diffInDays($endsAt->copy()->startOfDay(), false);

                if ($endsAt->isPast()) {
                    $this->subscriptionEndsState = 'expired';
                } elseif ($this->subscriptionDaysRemaining <= 7) {
                    $this->subscriptionEndsState = 'expiring';
                } else {
                    $this->subscriptionEndsState = 'active';
                }
            }

            $this->licenseReviewNotes = 'No notes available.';

            $this->editData = [
                'therapist_id' => $therapistId,
                'first_name' => $user->first_name,
                'middle_name' => $user->middle_name ?? '',
                'last_name' => $user->last_name,
                'email' => $this->therapistEmail,
                'phone' => $this->phone,
                'date_of_birth' => $this->dateOfBirth,
                'type' => $profile->type instanceof BackedEnum
                    ? $profile->type->value
                    : (string) ($profile->type ?? ''),
                'license_nb' => $this->licenseNb,
                'clinic_address' => $this->clinicAddress,
                'password' => '',
                'password_confirmation' => '',
            ];
        } finally {
            $this->suppressEditRealtimeValidation = false;
        }
    }
}
