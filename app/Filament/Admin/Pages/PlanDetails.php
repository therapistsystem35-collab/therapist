<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Subscriptions\Actions\DeleteSubscriptionPlanAction;
use App\Domains\Subscriptions\Actions\UpdateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\DeleteSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Exceptions\SubscriptionPlanCannotBeDeleted;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;

class PlanDetails extends Page
{
    protected static ?string $slug = 'plan-details';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.admin.pages.plan-details';

    public int $planId = 0;

    public string $planName = '';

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
    ];

    protected UpdateSubscriptionPlanAction $updatePlanAction;

    protected DeleteSubscriptionPlanAction $deletePlanAction;

    protected ISubscriptionPlanRepository $planRepository;

    public function boot(
        UpdateSubscriptionPlanAction $updatePlanAction,
        DeleteSubscriptionPlanAction $deletePlanAction,
        ISubscriptionPlanRepository $planRepository,
    ): void {
        $this->updatePlanAction = $updatePlanAction;
        $this->deletePlanAction = $deletePlanAction;
        $this->planRepository = $planRepository;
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
    }

    public function getTitle(): string
    {
        return 'Plan details';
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
                    ->with(['therapist:id,name,email'])
                    ->orderByDesc('id'),
            ])
            ->findOrFail($this->planId);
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
        if (! str_starts_with($propertyName, 'editData.')) {
            return;
        }

        $this->validateOnly($propertyName);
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

        return $rules;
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

        $out = [];
        foreach ($labels as $field => $label) {
            $out['editData.'.$field] = $label;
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
        ], SubscriptionPlans::billingPeriodDefaults());
    }
}
