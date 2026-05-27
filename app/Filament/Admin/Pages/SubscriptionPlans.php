<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Subscriptions\Actions\CreateSubscriptionPlanAction;
use App\Domains\Subscriptions\Actions\UpdateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\BillingCycle;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class SubscriptionPlans extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static string|UnitEnum|null $navigationGroup = 'BUSINESS';

    protected string $view = 'filament.admin.pages.subscription-plans';

    protected static ?string $navigationLabel = 'Subscription Plans';

    protected static ?string $title = 'Subscription Plans';

    protected ?string $subheading = 'Configure plans, limits, and pricing tiers for subscribers.';

    protected static ?int $navigationSort = 20;

    public array $createData = [
        'name' => '',
        'price' => '',
        'currency' => 'USD',
        'billing_cycle' => '',
        'max_patients' => 100,
        'max_documents' => 1000,
        'max_templates' => 20,
        'max_storage_mb' => 1024,
        'max_workout_sessions_per_month' => 1000,
        'desc' => '',
        'is_active' => true,
        'sort_order' => 0,
    ];

    public ?int $editingPlanId = null;

    public array $editData = [
        'plan_id' => '',
        'name' => '',
        'price' => '',
        'currency' => 'USD',
        'billing_cycle' => '',
        'max_patients' => 0,
        'max_documents' => 0,
        'max_templates' => 0,
        'max_storage_mb' => 0,
        'max_workout_sessions_per_month' => 0,
        'desc' => '',
        'is_active' => true,
        'sort_order' => 0,
    ];

    protected CreateSubscriptionPlanAction $createPlanAction;

    protected UpdateSubscriptionPlanAction $updatePlanAction;

    protected ISubscriptionPlanRepository $planRepository;

    public function boot(
        CreateSubscriptionPlanAction $createPlanAction,
        UpdateSubscriptionPlanAction $updatePlanAction,
        ISubscriptionPlanRepository $planRepository,
    ): void {
        $this->createPlanAction = $createPlanAction;
        $this->updatePlanAction = $updatePlanAction;
        $this->planRepository = $planRepository;
    }

    /**
     * Shared numeric / textual constraints exposed to the UI hints
     * and enforced by both rules() and the JS client-side validator.
     *
     * @return array<string, int|float|string>
     */
    public static function planFieldConstraints(): array
    {
        return [
            'name_min' => 3,
            'name_max' => 120,
            'desc_max' => 1000,
            'price_min' => 0,
            'price_lt' => 5000,
            'sort_order_max' => (int) config('subscriptions.plan_sort_order_max', 99),
            'max_patients_lt' => 5000,
            'max_documents_lt' => 30000,
            'max_templates_max' => 100,
            'max_storage_mb_max' => 102400,
            'max_workout_sessions_max' => 10000,
            'currency' => 'USD',
        ];
    }

    protected function rules(): array
    {
        $cycles = array_map(static fn (BillingCycle $c): string => $c->value, BillingCycle::cases());
        $cyclesIn = 'in:'.implode(',', $cycles);

        $c = self::planFieldConstraints();
        $editingId = $this->editingPlanId !== null ? (int) $this->editingPlanId : 'NULL';

        $shared = [
            'name' => ['required', 'string', 'min:'.$c['name_min'], 'max:'.$c['name_max']],
            'price' => ['required', 'numeric', 'min:'.$c['price_min'], 'lt:'.$c['price_lt']],
            'currency' => ['required', 'string', 'in:'.$c['currency']],
            'billing_cycle' => ['required', 'string', $cyclesIn],
            'max_patients' => ['required', 'integer', 'min:0', 'lt:'.$c['max_patients_lt']],
            'max_documents' => ['required', 'integer', 'min:0', 'lt:'.$c['max_documents_lt']],
            'max_templates' => ['required', 'integer', 'min:0', 'max:'.$c['max_templates_max']],
            'max_storage_mb' => ['required', 'integer', 'min:0', 'max:'.$c['max_storage_mb_max']],
            'max_workout_sessions_per_month' => ['required', 'integer', 'min:0', 'max:'.$c['max_workout_sessions_max']],
            'desc' => ['nullable', 'string', 'max:'.$c['desc_max']],
            'is_active' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:'.$c['sort_order_max']],
        ];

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

        return $rules;
    }

    /**
     * Friendly attribute names used in validation messages and toasts.
     *
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        $labels = [
            'name' => 'plan name',
            'price' => 'price',
            'currency' => 'currency',
            'billing_cycle' => 'billing cycle',
            'max_patients' => 'max patients',
            'max_documents' => 'max documents',
            'max_templates' => 'max templates',
            'max_storage_mb' => 'max storage (MB)',
            'max_workout_sessions_per_month' => 'max workout sessions / month',
            'desc' => 'description',
            'is_active' => 'active flag',
            'sort_order' => 'sort order',
        ];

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

        $this->createData['currency'] = self::planFieldConstraints()['currency'];

        try {
            $this->validate($this->createOnlyRules());
        } catch (ValidationException $e) {
            $this->notifyValidationFailure($e);

            throw $e;
        }

        $dto = CreateSubscriptionPlanDTO::fromArray($this->createData);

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

        $cycle = $plan->billing_cycle instanceof BillingCycle
            ? $plan->billing_cycle->value
            : (string) $plan->billing_cycle;

        $this->editingPlanId = (int) $plan->id;
        $this->editData = [
            'plan_id' => (int) $plan->id,
            'name' => (string) $plan->name,
            'price' => (string) $plan->price,
            'currency' => (string) ($plan->currency ?? 'USD'),
            'billing_cycle' => $cycle,
            'max_patients' => (int) $plan->max_patients,
            'max_documents' => (int) $plan->max_documents,
            'max_templates' => (int) $plan->max_templates,
            'max_storage_mb' => (int) $plan->max_storage_mb,
            'max_workout_sessions_per_month' => (int) $plan->max_workout_sessions_per_month,
            'desc' => (string) ($plan->desc ?? ''),
            'is_active' => (bool) $plan->is_active,
            'sort_order' => (int) $plan->sort_order,
        ];

        $this->resetErrorBag();
    }

    public function updatePlan(): void
    {
        if ($this->editingPlanId === null) {
            return;
        }

        $plan = $this->planRepository->findById($this->editingPlanId);

        $this->authorize('update', $plan);

        $this->editData['currency'] = self::planFieldConstraints()['currency'];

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

        Notification::make()
            ->title('Subscription plan updated successfully')
            ->success()
            ->send();

        $this->dispatch('close-edit-subscription-plan-modal');
    }

    /**
     * Accepts Alpine edit draft payload and runs the existing update pipeline.
     *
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
        return $this->planRepository->listAll(null);
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getBillingCycleOptionsProperty(): array
    {
        return array_map(
            static fn (BillingCycle $c): array => ['value' => $c->value, 'label' => $c->label()],
            BillingCycle::cases(),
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
        $this->createData = [
            'name' => '',
            'price' => '',
            'currency' => 'USD',
            'billing_cycle' => '',
            'max_patients' => 100,
            'max_documents' => 1000,
            'max_templates' => 20,
            'max_storage_mb' => 1024,
            'max_workout_sessions_per_month' => 1000,
            'desc' => '',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    private function resetEditData(): void
    {
        $this->editData = [
            'plan_id' => '',
            'name' => '',
            'price' => '',
            'currency' => 'USD',
            'billing_cycle' => '',
            'max_patients' => 0,
            'max_documents' => 0,
            'max_templates' => 0,
            'max_storage_mb' => 0,
            'max_workout_sessions_per_month' => 0,
            'desc' => '',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
