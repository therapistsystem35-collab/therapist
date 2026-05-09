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

    protected function rules(): array
    {
        $cycles = array_map(static fn (BillingCycle $c): string => $c->value, BillingCycle::cases());
        $cyclesIn = 'in:'.implode(',', $cycles);

        $editingId = $this->editingPlanId !== null ? (int) $this->editingPlanId : 'NULL';

        return [
            // ── Create ──
            'createData.name' => ['required', 'string', 'max:255', 'unique:subscription_plans,name'],
            'createData.price' => ['required', 'numeric', 'min:0'],
            'createData.currency' => ['required', 'string', 'size:3'],
            'createData.billing_cycle' => ['required', 'string', $cyclesIn],
            'createData.max_patients' => ['required', 'integer', 'min:0'],
            'createData.max_documents' => ['required', 'integer', 'min:0'],
            'createData.max_templates' => ['required', 'integer', 'min:0'],
            'createData.max_storage_mb' => ['required', 'integer', 'min:0'],
            'createData.max_workout_sessions_per_month' => ['required', 'integer', 'min:0'],
            'createData.desc' => ['nullable', 'string', 'max:5000'],
            'createData.is_active' => ['boolean'],
            'createData.sort_order' => ['required', 'integer', 'min:0'],

            // ── Edit ──
            'editData.name' => ['required', 'string', 'max:255', 'unique:subscription_plans,name,'.$editingId],
            'editData.price' => ['required', 'numeric', 'min:0'],
            'editData.currency' => ['required', 'string', 'size:3'],
            'editData.billing_cycle' => ['required', 'string', $cyclesIn],
            'editData.max_patients' => ['required', 'integer', 'min:0'],
            'editData.max_documents' => ['required', 'integer', 'min:0'],
            'editData.max_templates' => ['required', 'integer', 'min:0'],
            'editData.max_storage_mb' => ['required', 'integer', 'min:0'],
            'editData.max_workout_sessions_per_month' => ['required', 'integer', 'min:0'],
            'editData.desc' => ['nullable', 'string', 'max:5000'],
            'editData.is_active' => ['boolean'],
            'editData.sort_order' => ['required', 'integer', 'min:0'],
        ];
    }

    public function createPlan(): void
    {
        $this->authorize('create', SubscriptionPlan::class);

        $this->validate($this->createOnlyRules());

        $dto = CreateSubscriptionPlanDTO::fromArray($this->createData);

        $this->createPlanAction->execute($dto);

        $this->resetCreateData();

        $this->dispatch('close-add-plan');

        Notification::make()
            ->title('Subscription plan created successfully')
            ->success()
            ->send();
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
        $this->dispatch('open-edit-plan');
    }

    public function updatePlan(): void
    {
        if ($this->editingPlanId === null) {
            return;
        }

        $plan = $this->planRepository->findById($this->editingPlanId);

        $this->authorize('update', $plan);

        $this->validate($this->editOnlyRules());

        $dto = UpdateSubscriptionPlanDTO::fromArray($this->editData);

        $this->updatePlanAction->execute($this->editingPlanId, $dto);

        $this->editingPlanId = null;
        $this->resetEditData();

        $this->dispatch('close-edit-plan');

        Notification::make()
            ->title('Subscription plan updated successfully')
            ->success()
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
