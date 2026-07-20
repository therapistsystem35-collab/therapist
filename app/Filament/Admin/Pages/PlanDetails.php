<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Subscriptions\Actions\CreateDiscountSubscriptionPlanAction;
use App\Domains\Subscriptions\Actions\DeleteSubscriptionPlanAction;
use App\Domains\Subscriptions\Actions\UpdateDiscountSubscriptionPlanStatusAction;
use App\Domains\Subscriptions\Actions\UpdateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\CreateDiscountSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\DeleteSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateDiscountStatusDTO;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Exceptions\SubscriptionPlanCannotBeDeleted;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFieldGuard;
use App\Filament\Concerns\ConvertsFilamentBreadcrumbsToPageItems;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\WithPagination;

class PlanDetails extends Page
{
    use ConvertsFilamentBreadcrumbsToPageItems;
    use WithPagination;

    protected static ?string $slug = 'plan-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.pages.plan-details';

    public int $planId = 0;

    public string $planName = '';

    public float $planPrice = 0.0;

    public ?int $editingPlanId = null;

    public array $editData = [
        'plan_id' => '',
        'name' => '',
        'price' => '',
        'max_patients' => 0,
        'max_storage_mb' => 0,
        'desc' => '',
        'is_active' => true,
        'has_1_month' => false,
        'has_3_month' => false,
        'has_6_month' => false,
        'has_12_month' => false,
        'duration_days' => null,
    ];

    public array $createDiscountData = [
        'discount_type' => 'percentage',
        'discount_value' => '',
        'is_active' => true,
        'expiry_date' => '',
        'has_1_month' => false,
        'has_3_month' => false,
        'has_6_month' => false,
        'has_12_month' => false,
    ];

    public string $discountTypeFilter = 'all';

    public string $discountStatusFilter = 'all';

    protected UpdateSubscriptionPlanAction $updatePlanAction;

    protected DeleteSubscriptionPlanAction $deletePlanAction;

    protected CreateDiscountSubscriptionPlanAction $createDiscountAction;

    protected UpdateDiscountSubscriptionPlanStatusAction $toggleDiscountStatusAction;

    protected ISubscriptionPlanRepository $planRepository;

    protected IDiscountSubscriptionPlanRepository $discountRepository;

    public function boot(
        UpdateSubscriptionPlanAction $updatePlanAction,
        DeleteSubscriptionPlanAction $deletePlanAction,
        CreateDiscountSubscriptionPlanAction $createDiscountAction,
        UpdateDiscountSubscriptionPlanStatusAction $toggleDiscountStatusAction,
        ISubscriptionPlanRepository $planRepository,
        IDiscountSubscriptionPlanRepository $discountRepository,
    ): void {
        $this->updatePlanAction = $updatePlanAction;
        $this->deletePlanAction = $deletePlanAction;
        $this->createDiscountAction = $createDiscountAction;
        $this->toggleDiscountStatusAction = $toggleDiscountStatusAction;
        $this->planRepository = $planRepository;
        $this->discountRepository = $discountRepository;
    }

    public function mount(): void
    {
        $planId = (int) request()->query('plan_id', 0);

        if ($planId <= 0) {
            abort(404);
        }

        $plan = SubscriptionPlan::query()->find($planId);

        if ($plan === null) {
            abort(404);
        }

        $this->authorize('view', $plan);

        $this->planId = $planId;
        $this->planName = (string) $plan->name;
        $this->planPrice = (float) $plan->price;
    }

    public function getTitle(): string
    {
        return 'Plan details';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return array<string, string|null>
     */
    public function getBreadcrumbs(): array
    {
        return [
            SubscriptionPlans::getUrl(panel: 'admin') => 'Subscription Plans',
            null => $this->planName !== '' ? $this->planName : 'Plan details',
        ];
    }

    public function planForDisplay(): SubscriptionPlan
    {
        return SubscriptionPlan::query()
            ->with([
                'subscriptions' => static fn ($query) => $query
                    ->with(['therapist:id,first_name,middle_name,last_name,email', 'plan:id,name'])
                    ->orderByDesc('id'),
            ])
            ->findOrFail($this->planId);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $filters = [
            'type' => $this->discountTypeFilter,
            'status' => $this->discountStatusFilter,
        ];

        $discountRows = $this->discountRepository
            ->listForPlan($this->planId, $filters)
            ->map(fn (DiscountSubscriptionPlan $discount): array => $this->formatDiscountRow($discount))
            ->values()
            ->all();

        return array_merge(parent::getViewData(), [
            'discountRows' => $discountRows,
            'discountTypeOptions' => DiscountType::options(),
            'discountTotalForPlan' => $this->discountRepository->countForPlan($this->planId),
            'discountHasActive' => $this->discountRepository->hasActiveDiscount($this->planId),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDiscountRow(DiscountSubscriptionPlan $discount): array
    {
        $type = $discount->discount_type instanceof DiscountType
            ? $discount->discount_type
            : DiscountType::tryFrom((string) $discount->discount_type);

        $value = (float) $discount->discount_value;
        $valueFormatted = $type === DiscountType::Percentage
            ? rtrim(rtrim(number_format($value, 2), '0'), '.').'%'
            : '$'.(($value === floor($value)) ? number_format($value, 0) : number_format($value, 2));

        $periods = [];
        if ($discount->has_1_month) {
            $periods[] = '1 month';
        }
        if ($discount->has_3_month) {
            $periods[] = '3 months';
        }
        if ($discount->has_6_month) {
            $periods[] = '6 months';
        }
        if ($discount->has_12_month) {
            $periods[] = '12 months';
        }

        return [
            'id' => (int) $discount->getKey(),
            'type' => $type?->value ?? (string) $discount->discount_type,
            'type_label' => $type?->label() ?? (string) $discount->discount_type,
            'value' => $valueFormatted,
            'is_active' => (bool) $discount->is_active,
            'status_label' => $discount->is_active ? 'Active' : 'Inactive',
            'status' => $discount->is_active ? 'active' : 'inactive',
            'billing_periods' => $periods !== [] ? implode(', ', $periods) : 'None selected',
            'expiry_date' => $discount->expiry_date?->format('Y-m-d') ?? 'No expiry',
            'is_expired' => $discount->expiry_date !== null && $discount->expiry_date->isBefore(Carbon::today()),
            'created_at' => $discount->created_at?->format('Y-m-d H:i') ?? '—',
        ];
    }

    public function submitEditPlanFromClient(int $planId, array $clientEditData): void
    {
        if ($planId <= 0 || $planId !== $this->planId) {
            return;
        }

        $this->editingPlanId = $planId;
        $this->editData = array_merge($this->editData, $clientEditData, ['plan_id' => $planId]);

        $this->updatePlan();
    }

    public function openEditPlan(): void
    {
        $plan = $this->planRepository->findById($this->planId);

        $this->authorize('update', $plan);

        $this->editingPlanId = (int) $plan->id;
        $this->editData = SubscriptionPlans::planToEditFormData($plan);

        $this->resetErrorBag();
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'editData.')) {
            $this->validateOnly($propertyName);

            return;
        }

        if (str_starts_with($propertyName, 'createDiscountData.')) {
            $this->validateOnly($propertyName, $this->createDiscountOnlyRules(), $this->messages());
        }
    }

    public function updatedDiscountTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDiscountStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDiscountPerPage(): void
    {
        $this->resetPage();
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editingPlanId = null;
        $this->resetEditData();
    }

    public function updatePlan(): void
    {
        if ($this->editingPlanId === null || $this->editingPlanId !== $this->planId) {
            return;
        }

        if ((int) ($this->editData['plan_id'] ?? 0) !== $this->planId) {
            return;
        }

        $plan = $this->planRepository->findById($this->editingPlanId);

        $this->authorize('update', $plan);

        $this->editData = SubscriptionPlans::normalizeDurationDaysFields($this->editData);

        try {
            $this->validate($this->editOnlyRules());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);
            throw $e;
        }

        $dto = UpdateSubscriptionPlanDTO::fromArray($this->editData);

        $this->updatePlanAction->execute($this->editingPlanId, $dto);

        $this->editingPlanId = null;
        $this->resetEditData();

        $this->planName = (string) $this->planRepository->findById($this->planId)->name;

        $this->dispatch('close-edit-subscription-plan-modal');

        Notification::make()
            ->title('Subscription plan updated successfully')
            ->success()
            ->send();
    }

    public function confirmDeletePlan(): void
    {
        $plan = $this->planRepository->findById($this->planId);

        $this->authorize('delete', $plan);

        try {
            $this->deletePlanAction->execute(new DeleteSubscriptionPlanDTO(planId: $this->planId));
        } catch (SubscriptionPlanCannotBeDeleted $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();

            $this->dispatch('close-delete-subscription-plan-modal');

            return;
        }

        Notification::make()
            ->title('Subscription plan deleted')
            ->success()
            ->send();

        $this->redirect(SubscriptionPlans::getUrl(panel: 'admin'));
    }

    protected function rules(): array
    {
        $c = SubscriptionPlans::planFieldConstraints();
        $editingId = $this->planId;

        $shared = [
            'name' => ['required', 'string', 'min:'.$c['name_min'], 'max:'.$c['name_max']],
            'price' => ['required', 'numeric', 'min:'.$c['price_min'], 'lt:'.$c['price_lt']],
            'max_patients' => ['required', 'integer', 'min:0', 'lt:'.$c['max_patients_lt']],
            'max_storage_mb' => ['required', 'integer', 'min:0', 'max:'.$c['max_storage_mb_max']],
            'desc' => ['nullable', 'string', 'max:'.$c['desc_max']],
            'is_active' => ['boolean'],
        ];

        foreach (SubscriptionPlans::billingPeriodFieldNames() as $field) {
            $shared[$field] = ['boolean'];
        }

        $rules = [];
        foreach ($shared as $field => $set) {
            $editRules = $set;
            if ($field === 'name') {
                $editRules = array_merge($editRules, ['unique:subscription_plans,name,'.$editingId]);
            }

            $rules['editData.'.$field] = $editRules;
        }

        $rules['editData.has_12_month'][] = function (string $attribute, mixed $value, \Closure $fail): void {
            if (! SubscriptionPlanFieldGuard::payloadHasDuration($this->editData)) {
                $fail(SubscriptionPlanFieldGuard::billingPeriodRequiredMessage());
            }
        };

        return array_merge($rules, SubscriptionPlans::durationDaysRulesFor('editData'), $this->discountRules());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function discountRules(): array
    {
        $c = self::discountFieldConstraints();

        $isPercentage = ($this->createDiscountData['discount_type'] ?? 'percentage') === DiscountType::Percentage->value;

        // Fixed-amount discounts can never exceed the plan price; percentages cap at 100.
        $valueMax = $isPercentage
            ? $c['percentage_max']
            : min((float) $c['fixed_max'], $this->planPrice);

        $rules = [
            'createDiscountData.discount_type' => ['required', Rule::in(DiscountType::values())],
            'createDiscountData.discount_value' => ['required', 'numeric', 'min:'.$c['value_min'], 'max:'.$valueMax],
            'createDiscountData.is_active' => ['boolean'],
            'createDiscountData.expiry_date' => ['nullable', 'date', 'after:today'],
        ];

        foreach (SubscriptionPlans::billingPeriodFieldNames() as $field) {
            $rules['createDiscountData.'.$field] = ['boolean'];
        }

        return $rules;
    }

    /**
     * Shared discount constraints used by rules() and the UI hints.
     *
     * @return array<string, int|float>
     */
    public static function discountFieldConstraints(): array
    {
        return [
            'value_min' => 0.01,
            'percentage_max' => 100,
            'fixed_max' => 100000,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function discountTypeOptions(): array
    {
        return DiscountType::options();
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        $isPercentage = ($this->createDiscountData['discount_type'] ?? 'percentage') === DiscountType::Percentage->value;

        $maxMessage = $isPercentage
            ? 'The percentage cannot exceed 100.'
            : 'The fixed amount cannot exceed the plan price ($'.$this->formatMoney($this->planPrice).').';

        return [
            'createDiscountData.discount_type.required' => 'Choose a discount type.',
            'createDiscountData.discount_type.in' => 'Choose a valid discount type.',
            'createDiscountData.discount_value.required' => 'Enter a discount value.',
            'createDiscountData.discount_value.min' => 'The discount value must be greater than zero.',
            'createDiscountData.discount_value.max' => $maxMessage,
            'createDiscountData.expiry_date.after' => 'The expiry date must be in the future.',
            'createDiscountData.billing_periods.required' => 'Select at least one billing period for this discount.',
            'createDiscountData.is_active.active_exists' => 'This plan already has an active discount. Deactivate it before creating a new one.',
        ] + SubscriptionPlans::durationDaysMessagesFor('editData');
    }

    private function formatMoney(float $amount): string
    {
        return $amount === floor($amount)
            ? number_format($amount, 0)
            : number_format($amount, 2);
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        $labels = [
            'name' => 'plan name',
            'price' => 'price',
            'max_patients' => 'max patients',
            'max_storage_mb' => 'max storage (MB)',
            'desc' => 'description',
            'is_active' => 'active flag',
        ];

        foreach (SubscriptionPlans::billingPeriodFieldNames() as $field) {
            $labels[$field] = str_replace('_', ' ', $field);
        }

        $labels['duration_days'] = 'duration in days';

        $out = [];
        foreach ($labels as $field => $label) {
            $out['editData.'.$field] = $label;
        }

        $out['createDiscountData.discount_type'] = 'discount type';
        $out['createDiscountData.discount_value'] = 'discount value';
        $out['createDiscountData.expiry_date'] = 'expiry date';
        $out['createDiscountData.is_active'] = 'active flag';
        foreach (SubscriptionPlans::billingPeriodFieldNames() as $field) {
            $out['createDiscountData.'.$field] = str_replace('_', ' ', $field);
        }

        return $out;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function editOnlyRules(): array
    {
        return array_filter(
            $this->rules(),
            static fn (string $key): bool => str_starts_with($key, 'editData.'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function createDiscountOnlyRules(): array
    {
        return array_filter(
            $this->rules(),
            static fn (string $key): bool => str_starts_with($key, 'createDiscountData.'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function notifyValidationFailure(ValidationException $e): void
    {
        $messages = collect($e->errors())
            ->flatten()
            ->take(4)
            ->implode("\n");

        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($messages !== '' ? $messages : null)
            ->danger()
            ->send();
    }

    private function resetEditData(): void
    {
        $this->editData = array_merge([
            'plan_id' => '',
            'name' => '',
            'price' => '',
            'max_patients' => 0,
            'max_storage_mb' => 0,
            'desc' => '',
            'is_active' => true,
        ], SubscriptionPlans::billingPeriodDefaults(), SubscriptionPlans::durationDaysFieldDefaults());
    }

    public function createDiscount(): void
    {
        $plan = $this->planRepository->findById($this->planId);

        $this->authorize('update', $plan);

        try {
            $this->validate($this->createDiscountOnlyRules(), $this->messages());

            if (! $this->hasAnyBillingPeriod($this->createDiscountData)) {
                throw ValidationException::withMessages([
                    'createDiscountData.billing_periods' => $this->messages()['createDiscountData.billing_periods.required'],
                ]);
            }

            if ($this->discountRepository->hasActiveDiscount($this->planId)) {
                throw ValidationException::withMessages([
                    'createDiscountData.is_active' => $this->messages()['createDiscountData.is_active.active_exists'],
                ]);
            }
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);

            throw $e;
        }

        $dto = CreateDiscountSubscriptionPlanDTO::fromArray(array_merge(
            $this->createDiscountData,
            ['subscription_plan_id' => $this->planId],
        ));

        $this->createDiscountAction->execute($dto);

        $this->resetCreateDiscountData();
        $this->resetPage();

        $this->dispatch('close-add-discount-modal');

        Notification::make()
            ->title('Discount created successfully')
            ->success()
            ->send();
    }

    public function setDiscountActive(int $discountId, bool $isActive): void
    {
        $plan = $this->planRepository->findById($this->planId);

        $this->authorize('update', $plan);

        $discount = $this->discountRepository->findById($discountId);

        if ((int) $discount->subscription_plan_id !== $this->planId) {
            Notification::make()
                ->title('That discount does not belong to this plan')
                ->danger()
                ->send();

            $this->dispatch('close-toggle-discount-modal');

            return;
        }

        if ($isActive && $this->discountRepository->hasActiveDiscount($this->planId, $discountId)) {
            Notification::make()
                ->title('Cannot activate this discount')
                ->body('Another discount is already active for this plan. Deactivate it first.')
                ->danger()
                ->send();

            $this->dispatch('close-toggle-discount-modal');

            return;
        }

        if ($isActive && $discount->expiry_date !== null && $discount->expiry_date->isBefore(Carbon::today())) {
            Notification::make()
                ->title('Cannot activate this discount')
                ->body('This discount has expired. Update its expiry date before activating it.')
                ->danger()
                ->send();

            $this->dispatch('close-toggle-discount-modal');

            return;
        }

        $this->toggleDiscountStatusAction->execute(new UpdateDiscountStatusDTO(
            discountId: $discountId,
            isActive: $isActive,
        ));

        $this->dispatch('close-toggle-discount-modal');

        Notification::make()
            ->title($isActive ? 'Discount activated' : 'Discount deactivated')
            ->success()
            ->send();
    }

    public function resetCreateDiscountForm(): void
    {
        $this->resetValidation();
        $this->resetCreateDiscountData();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function hasAnyBillingPeriod(array $data): bool
    {
        foreach (SubscriptionPlans::billingPeriodFieldNames() as $field) {
            if ((bool) ($data[$field] ?? false)) {
                return true;
            }
        }

        return false;
    }

    private function resetCreateDiscountData(): void
    {
        $this->createDiscountData = array_merge([
            'discount_type' => 'percentage',
            'discount_value' => '',
            'is_active' => true,
            'expiry_date' => '',
        ], SubscriptionPlans::billingPeriodDefaults());
    }
}
