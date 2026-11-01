<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Subscriptions\Addons\Actions\UpdateAddonCatalogAction;
use App\Domains\Subscriptions\Addons\DTO\UpdateAddonCatalogData;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Addons\Repositories\AddonCatalogRepository;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\ListSubscriptionPlansData;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFieldGuard;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class SubscriptionPlans extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'Business';

    protected string $view = 'filament.admin.pages.subscription-plans';

    protected static ?string $navigationLabel = 'Subscription Plans';

    protected static ?string $title = 'Subscription Plans';

    protected ?string $subheading = 'Configure plans, limits, and pricing tiers for subscribers.';

    protected static ?int $navigationSort = 20;

    public string $statusFilter = 'all';

    public string $billingPeriodFilter = 'all';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/subscription-plans', navigate: false);
        }
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public array $createData = [
        'name' => '',
        'price' => '',
        'max_patients' => 100,
        'max_storage_gb' => 1,
        'desc' => '',
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => null,
        'features' => [
            'automation_enabled' => false,
            'analytics_exports_enabled' => false,
            'document_exports_enabled' => true,
            'analytics_metrics' => [],
        ],
    ];

    public ?int $editingAddonId = null;

    public array $editAddonData = [
        'catalog_id' => '',
        'price' => '',
        'is_active' => true,
    ];

    public ?int $editingPlanId = null;

    public array $editData = [
        'plan_id' => '',
        'name' => '',
        'price' => '',
        'max_patients' => 0,
        'max_storage_gb' => 0,
        'desc' => '',
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => null,
        'features' => [
            'automation_enabled' => false,
            'analytics_exports_enabled' => false,
            'document_exports_enabled' => true,
            'analytics_metrics' => [],
        ],
    ];

    protected SubscriptionPlanService $planService;

    protected SubscriptionPlanRepository $planRepository;

    protected AddonCatalogRepository $addonCatalogRepository;

    protected UpdateAddonCatalogAction $updateAddonCatalogAction;

    public function boot(
        SubscriptionPlanService $planService,
        SubscriptionPlanRepository $planRepository,
        AddonCatalogRepository $addonCatalogRepository,
        UpdateAddonCatalogAction $updateAddonCatalogAction,
    ): void {
        $this->planService = $planService;
        $this->planRepository = $planRepository;
        $this->addonCatalogRepository = $addonCatalogRepository;
        $this->updateAddonCatalogAction = $updateAddonCatalogAction;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, AddonCatalog>
     */
    public function getAddonsProperty(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->addonCatalogRepository->listAll();
    }

    public function resetEditAddonForm(): void
    {
        $this->resetValidation();
        $this->editingAddonId = null;
        $this->editAddonData = [
            'catalog_id' => '',
            'price' => '',
            'is_active' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $clientEditData
     */
    public function submitEditAddonFromClient(int $catalogId, array $clientEditData): void
    {
        if ($catalogId <= 0) {
            return;
        }

        $this->editingAddonId = $catalogId;
        $this->editAddonData = array_merge($this->editAddonData, $clientEditData, [
            'catalog_id' => $catalogId,
        ]);

        $this->updateAddon();
    }

    public function updateAddon(): void
    {
        if ($this->editingAddonId === null || $this->editingAddonId <= 0) {
            return;
        }

        $addon = AddonCatalog::query()->findOrFail((int) $this->editingAddonId);
        $this->authorize('update', $addon);

        $c = SubscriptionPlanFormMapper::planFieldConstraints();

        try {
            $this->validate([
                'editAddonData.price' => ['required', 'numeric', 'min:'.$c['price_min'], 'lt:'.$c['price_lt']],
                'editAddonData.is_active' => ['boolean'],
            ], [], [
                'editAddonData.price' => 'price',
                'editAddonData.is_active' => 'active status',
            ]);
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);

            throw $e;
        }

        $this->updateAddonCatalogAction->execute(new UpdateAddonCatalogData(
            catalogId: (int) $this->editingAddonId,
            price: (float) $this->editAddonData['price'],
            isActive: (bool) ($this->editAddonData['is_active'] ?? true),
        ));

        $this->resetEditAddonForm();

        Notification::make()
            ->title('Add-on updated successfully')
            ->success()
            ->send();

        $this->dispatch('close-edit-addon-catalog-modal');
    }

    protected function rules(): array
    {
        $c = SubscriptionPlanFormMapper::planFieldConstraints();
        $editingId = $this->editingPlanId !== null ? (int) $this->editingPlanId : 'NULL';

        $shared = [
            'name' => ['required', 'string', 'min:'.$c['name_min'], 'max:'.$c['name_max']],
            'price' => ['required', 'numeric', 'min:'.$c['price_min'], 'lt:'.$c['price_lt']],
            'max_patients' => ['required', 'integer', 'min:0', 'lt:'.$c['max_patients_lt']],
            'max_storage_gb' => ['required', 'integer', 'min:0', 'max:'.$c['max_storage_gb_max']],
            'desc' => ['nullable', 'string', 'max:'.$c['desc_max']],
            'is_active' => ['boolean'],
        ];

        foreach (SubscriptionPlanFormMapper::billingPeriodFieldNames() as $field) {
            $shared[$field] = ['boolean'];
        }

        $rules = [];
        foreach ($shared as $field => $set) {
            $createRules = $set;
            $editRules = $set;

            if ($field === 'name') {
                $createRules = array_merge($createRules, ['unique:subscription_plans,name']);
                $editRules = array_merge($editRules, ['unique:subscription_plans,name,'.$editingId]);
            }

            $rules['createData.'.$field] = $createRules;
            $rules['editData.'.$field] = $editRules;
        }

        $rules['createData.has_12_month'][] = function (string $attribute, mixed $value, \Closure $fail): void {
            if (! SubscriptionPlanFieldGuard::payloadHasDuration($this->createData)) {
                $fail(SubscriptionPlanFieldGuard::billingPeriodRequiredMessage());
            }
        };

        $rules['editData.has_12_month'][] = function (string $attribute, mixed $value, \Closure $fail): void {
            if (! SubscriptionPlanFieldGuard::payloadHasDuration($this->editData)) {
                $fail(SubscriptionPlanFieldGuard::billingPeriodRequiredMessage());
            }
        };

        return array_merge(
            $rules,
            SubscriptionPlanFormMapper::durationDaysRulesFor('createData'),
            SubscriptionPlanFormMapper::durationDaysRulesFor('editData'),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return array_merge(
            SubscriptionPlanFormMapper::durationDaysMessagesFor('createData'),
            SubscriptionPlanFormMapper::durationDaysMessagesFor('editData'),
        );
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
            'max_storage_gb' => 'max storage (GB)',
            'desc' => 'description',
            'is_active' => 'active flag',
        ];

        foreach (SubscriptionPlanFormMapper::billingPeriodFieldNames() as $field) {
            $labels[$field] = str_replace('_', ' ', $field);
        }

        $labels['duration_days'] = 'duration in days';

        $out = [];
        foreach ($labels as $field => $label) {
            $out['createData.'.$field] = $label;
            $out['editData.'.$field] = $label;
        }

        return $out;
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (! str_starts_with($propertyName, 'createData.')
            && ! str_starts_with($propertyName, 'editData.')) {
            return;
        }

        $this->validateOnly($propertyName);
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->resetCreateData();
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editingPlanId = null;
        $this->resetEditData();
    }

    public function createPlan(): void
    {
        $this->authorize('create', SubscriptionPlan::class);

        $this->createData = SubscriptionPlanFormMapper::normalizeDurationDaysFields($this->createData);
        $this->createData = SubscriptionPlanFormMapper::normalizeFeaturesFields($this->createData);

        try {
            $this->validate($this->createOnlyRules());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);

            throw $e;
        }

        $dto = CreateSubscriptionPlanDTO::fromArray(SubscriptionPlanFormMapper::normalizeStorageFields($this->createData));

        $this->planService->createPlan($dto);

        $this->resetCreateData();

        Notification::make()
            ->title('Subscription plan created successfully')
            ->success()
            ->send();

        $this->dispatch('close-add-subscription-plan-modal');
    }

    public function openEditPlan(int $planId): void
    {
        $plan = $this->planRepository->findById($planId);

        $this->authorize('update', $plan);

        $this->editingPlanId = (int) $plan->id;
        $this->editData = SubscriptionPlanFormMapper::planToEditFormData($plan);

        $this->resetErrorBag();
    }

    public function updatePlan(): void
    {
        if ($this->editingPlanId === null || $this->editingPlanId <= 0) {
            return;
        }

        $plan = $this->planRepository->findById($this->editingPlanId);

        $this->authorize('update', $plan);

        $this->editData = SubscriptionPlanFormMapper::normalizeDurationDaysFields($this->editData);
        $this->editData = SubscriptionPlanFormMapper::normalizeFeaturesFields($this->editData);

        try {
            $this->validate($this->editOnlyRules());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);

            throw $e;
        }

        $dto = UpdateSubscriptionPlanDTO::fromArray(SubscriptionPlanFormMapper::normalizeStorageFields($this->editData));

        $this->planService->updatePlan($this->editingPlanId, $dto);

        $this->editingPlanId = null;
        $this->resetEditData();

        Notification::make()
            ->title('Subscription plan updated successfully')
            ->success()
            ->send();

        $this->dispatch('close-edit-subscription-plan-modal');
    }

    /**
     * @param  array<string, mixed>  $clientEditData
     */
    public function submitEditPlanFromClient(int $planId, array $clientEditData): void
    {
        if ($planId <= 0) {
            return;
        }

        $this->editingPlanId = $planId;
        $this->editData = array_merge($this->editData, $clientEditData, ['plan_id' => $planId]);

        $this->updatePlan();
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

    /**
     * @return Collection<int, SubscriptionPlan>
     */
    public function getPlansProperty(): Collection
    {
        return $this->planRepository->listFiltered($this->planListQueryData());
    }

    public function updatedStatusFilter(string $value): void
    {
        $this->statusFilter = $value !== '' ? $value : 'all';
    }

    public function updatedBillingPeriodFilter(string $value): void
    {
        $this->billingPeriodFilter = $value !== '' ? $value : 'all';
    }

    public function getHasAnyPlansProperty(): bool
    {
        return $this->planRepository->listAll(null)->isNotEmpty();
    }

    private function planListQueryData(): ListSubscriptionPlansData
    {
        $isActive = match ($this->statusFilter) {
            'active' => true,
            'inactive' => false,
            default => null,
        };

        $billingMonths = match ($this->billingPeriodFilter) {
            '1', '12' => (int) $this->billingPeriodFilter,
            default => null,
        };

        return new ListSubscriptionPlansData(
            isActive: $isActive,
            billingMonths: $billingMonths,
        );
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function createOnlyRules(): array
    {
        return array_filter(
            $this->rules(),
            static fn (string $key): bool => str_starts_with($key, 'createData.'),
            ARRAY_FILTER_USE_KEY,
        );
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

    private function resetCreateData(): void
    {
        $this->createData = array_merge([
            'name' => '',
            'price' => '',
            'max_patients' => 100,
            'max_storage_gb' => 1,
            'desc' => '',
            'is_active' => true,
        ], SubscriptionPlanFormMapper::billingPeriodDefaults(), SubscriptionPlanFormMapper::durationDaysFieldDefaults(), [
            'features' => SubscriptionPlanFormMapper::featuresToEditFormData(null),
        ]);
    }

    private function resetEditData(): void
    {
        $this->editData = array_merge([
            'plan_id' => '',
            'name' => '',
            'price' => '',
            'max_patients' => 0,
            'max_storage_gb' => 0,
            'desc' => '',
            'is_active' => true,
        ], SubscriptionPlanFormMapper::billingPeriodDefaults(), SubscriptionPlanFormMapper::durationDaysFieldDefaults(), [
            'features' => SubscriptionPlanFormMapper::featuresToEditFormData(null),
        ]);
    }
}
