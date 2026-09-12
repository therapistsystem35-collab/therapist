<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Subscriptions\Addons\Actions\UpdateAddonCatalogAction;
use App\Domains\Subscriptions\Addons\DTO\UpdateAddonCatalogData;
use App\Domains\Subscriptions\Addons\Interface\Repositories\IAddonCatalogRepository;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Actions\CreateSubscriptionPlanAction;
use App\Domains\Subscriptions\Actions\UpdateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\ListSubscriptionPlansData;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Subscriptions\Support\SubscriptionPlanFieldGuard;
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
            'analytics_metrics' => [],
        ],
    ];

    protected CreateSubscriptionPlanAction $createPlanAction;

    protected UpdateSubscriptionPlanAction $updatePlanAction;

    protected ISubscriptionPlanRepository $planRepository;

    protected IAddonCatalogRepository $addonCatalogRepository;

    protected UpdateAddonCatalogAction $updateAddonCatalogAction;

    public function boot(
        CreateSubscriptionPlanAction $createPlanAction,
        UpdateSubscriptionPlanAction $updatePlanAction,
        ISubscriptionPlanRepository $planRepository,
        IAddonCatalogRepository $addonCatalogRepository,
        UpdateAddonCatalogAction $updateAddonCatalogAction,
    ): void {
        $this->createPlanAction = $createPlanAction;
        $this->updatePlanAction = $updatePlanAction;
        $this->planRepository = $planRepository;
        $this->addonCatalogRepository = $addonCatalogRepository;
        $this->updateAddonCatalogAction = $updateAddonCatalogAction;
    }

    /**
     * @return list<string>
     */
    public static function billingPeriodFieldNames(): array
    {
        return SubscriptionPlanFieldGuard::billingPeriodFieldNames();
    }

    /**
     * @return array<string, bool>
     */
    public static function billingPeriodDefaults(): array
    {
        return [
            'has_1_month' => false,
            'has_12_month' => false,
        ];
    }

    /**
     * @return array{
     *     automation_enabled: bool,
     *     analytics_exports_enabled: bool,
     *     analytics_metrics: list<string>,
     * }
     */
    public static function featuresToEditFormData(?array $features): array
    {
        return SubscriptionPlanFeatureCatalog::normalizeForForm($features);
    }

    /**
     * @return array<string, mixed>
     */
    public static function planToEditFormData(SubscriptionPlan $plan): array
    {
        return [
            'plan_id' => (int) $plan->id,
            'name' => (string) $plan->name,
            'price' => (string) $plan->price,
            'max_patients' => (int) $plan->max_patients,
            'max_storage_gb' => SubscriptionPlanFieldGuard::mbToFormGb((int) $plan->max_storage_mb),
            'desc' => (string) ($plan->desc ?? ''),
            'is_active' => (bool) $plan->is_active,
            'has_1_month' => (bool) $plan->has_1_month,
            'has_12_month' => (bool) $plan->has_12_month,
            'duration_days' => $plan->duration_days !== null ? (int) $plan->duration_days : null,
            'features' => self::featuresToEditFormData($plan->features),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function planToRowPayload(SubscriptionPlan $plan): array
    {
        $data = self::planToEditFormData($plan);

        return [
            'id' => $data['plan_id'],
            'name' => $data['name'],
            'price' => $data['price'],
            'max_patients' => $data['max_patients'],
            'max_storage_gb' => $data['max_storage_gb'],
            'desc' => $data['desc'],
            'is_active' => $data['is_active'],
            'has_1_month' => $data['has_1_month'],
            'has_12_month' => $data['has_12_month'],
            'duration_days' => $data['duration_days'],
            'features' => $data['features'],
        ];
    }

    /**
     * Convert form GB fields to persistence MB before DTO mapping.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeStorageFields(array $data): array
    {
        if (array_key_exists('max_storage_gb', $data)) {
            $data['max_storage_mb'] = SubscriptionPlanFieldGuard::formGbToMb((int) $data['max_storage_gb']);
            unset($data['max_storage_gb']);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function addonToRowPayload(AddonCatalog $addon): array
    {
        return [
            'id' => (int) $addon->id,
            'addon_key' => (string) $addon->addon_key,
            'name' => (string) $addon->name,
            'price' => (string) $addon->price,
            'is_active' => (bool) $addon->is_active,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function addonToEditFormData(AddonCatalog $addon): array
    {
        return [
            'catalog_id' => (int) $addon->id,
            'price' => (string) $addon->price,
            'is_active' => (bool) $addon->is_active,
        ];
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

        $c = self::planFieldConstraints();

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

    /**
     * Shared numeric / textual constraints exposed to the UI hints
     * and enforced by both rules() and the JS client-side validator.
     *
     * @return array<string, int|float|string>
     */
    public static function planFieldConstraints(): array
    {
        return SubscriptionPlanFieldGuard::constraints();
    }

    protected function rules(): array
    {
        $c = self::planFieldConstraints();
        $editingId = $this->editingPlanId !== null ? (int) $this->editingPlanId : 'NULL';

        $shared = [
            'name' => ['required', 'string', 'min:'.$c['name_min'], 'max:'.$c['name_max']],
            'price' => ['required', 'numeric', 'min:'.$c['price_min'], 'lt:'.$c['price_lt']],
            'max_patients' => ['required', 'integer', 'min:0', 'lt:'.$c['max_patients_lt']],
            'max_storage_gb' => ['required', 'integer', 'min:0', 'max:'.$c['max_storage_gb_max']],
            'desc' => ['nullable', 'string', 'max:'.$c['desc_max']],
            'is_active' => ['boolean'],
        ];

        foreach (self::billingPeriodFieldNames() as $field) {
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
            self::durationDaysRulesFor('createData'),
            self::durationDaysRulesFor('editData'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function durationDaysFieldDefaults(): array
    {
        return [
            'duration_days' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeDurationDaysFields(array $data): array
    {
        if (! array_key_exists('duration_days', $data) || $data['duration_days'] === '' || (int) $data['duration_days'] <= 0) {
            $data['duration_days'] = null;
        } else {
            $data['duration_days'] = (int) $data['duration_days'];
        }

        unset($data['extra_days'], $data['extra_days_notes'], $data['therapist_profile_id'], $data['therapist_label']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeFeaturesFields(array $data): array
    {
        if (! array_key_exists('features', $data)) {
            return $data;
        }

        $data['features'] = self::featuresToEditFormData(
            is_array($data['features']) ? $data['features'] : null,
        );

        return $data;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function durationDaysRulesFor(string $prefix): array
    {
        $c = self::planFieldConstraints();

        return [
            $prefix.'.duration_days' => [
                'nullable',
                'integer',
                'min:'.$c['duration_days_min'],
                'max:'.$c['duration_days_max'],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function durationDaysMessagesFor(string $prefix): array
    {
        return [
            $prefix.'.duration_days.integer' => 'Duration in days must be a whole number.',
            $prefix.'.duration_days.min' => 'Duration in days must be at least 1.',
            $prefix.'.duration_days.max' => 'Duration in days cannot exceed 1000.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return array_merge(
            self::durationDaysMessagesFor('createData'),
            self::durationDaysMessagesFor('editData'),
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

        foreach (self::billingPeriodFieldNames() as $field) {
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

        $this->createData = self::normalizeDurationDaysFields($this->createData);
        $this->createData = self::normalizeFeaturesFields($this->createData);

        try {
            $this->validate($this->createOnlyRules());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);

            throw $e;
        }

        $dto = CreateSubscriptionPlanDTO::fromArray(self::normalizeStorageFields($this->createData));

        $this->createPlanAction->execute($dto);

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
        $this->editData = self::planToEditFormData($plan);

        $this->resetErrorBag();
    }

    public function updatePlan(): void
    {
        if ($this->editingPlanId === null || $this->editingPlanId <= 0) {
            return;
        }

        $plan = $this->planRepository->findById($this->editingPlanId);

        $this->authorize('update', $plan);

        $this->editData = self::normalizeDurationDaysFields($this->editData);
        $this->editData = self::normalizeFeaturesFields($this->editData);

        try {
            $this->validate($this->editOnlyRules());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);

            throw $e;
        }

        $dto = UpdateSubscriptionPlanDTO::fromArray(self::normalizeStorageFields($this->editData));

        $this->updatePlanAction->execute($this->editingPlanId, $dto);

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
        ], self::billingPeriodDefaults(), self::durationDaysFieldDefaults(), [
            'features' => self::featuresToEditFormData(null),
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
        ], self::billingPeriodDefaults(), self::durationDaysFieldDefaults(), [
            'features' => self::featuresToEditFormData(null),
        ]);
    }
}
