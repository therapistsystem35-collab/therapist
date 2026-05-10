<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Domains\Subscriptions\Enums\SubscriptionPlan as SubscriptionPlanEnum;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\DeleteTherapistAction;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Livewire\WithPagination;
use UnitEnum;

class Therapists extends Page
{
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

    protected string $view = 'filament.admin.TherapistPage.therapists';

    protected static ?string $title = 'Therapists';

    protected static ?int $navigationSort = 10;

    public string $search = '';

    public string $status = '';

    public string $planId = '';

    public array $createData = [
        'email' => '',
        'password' => '',
        'name' => '',
        'phone' => '',
        'dob' => '',
        'type' => '',
        'license_nb' => '',
        'clinic_address' => '',
        'plan_id' => '',
        'duration_months' => '',
    ];

    // ── Injected via constructor ──
    protected CreateTherapistAction $createAction;

    protected UpdateTherapistAction $updateAction;

    protected DeleteTherapistAction $deleteAction;

    protected ToggleTherapistStatusAction $toggleAction;

    protected ITherapistService $therapistService;

    public function boot(
        CreateTherapistAction $createAction,
        UpdateTherapistAction $updateAction,
        DeleteTherapistAction $deleteAction,
        ToggleTherapistStatusAction $toggleAction,
        ITherapistService $therapistService,
    ): void {
        $this->createAction = $createAction;
        $this->updateAction = $updateAction;
        $this->deleteAction = $deleteAction;
        $this->toggleAction = $toggleAction;
        $this->therapistService = $therapistService;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedPlanId(): void
    {
        $this->resetPage();
    }

    public function updatedPaginators(mixed $page, string $pageName): void
    {
        if ($pageName === 'page') {
            $this->dispatch('page-changed');
        }
    }

    protected function rules(): array
    {
        return [
            'createData.email' => ['required', 'email', 'unique:users,email'],
            'createData.password' => ['required', 'min:8'],
            'createData.name' => ['required', 'string', 'max:255'],
            'createData.phone' => ['required', 'string'],
            'createData.dob' => ['required', 'date'],
            'createData.type' => ['required', 'string', 'in:Physical Therapist'],
            'createData.license_nb' => ['nullable', 'string'],
            'createData.clinic_address' => ['nullable', 'string'],
            'createData.plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'createData.duration_months' => ['required', 'integer', 'in:3,6,12'],
        ];
    }

    // ── Called from Add Therapist modal form submit ──
    public function createTherapist(): void
    {
        $this->validate();

        $dto = CreateTherapistDTO::fromArray($this->createData);

        $this->createAction->execute($dto);

        $this->reset('createData');

        $this->dispatch('close-add-therapist');

        Notification::make()
            ->title('Therapist created successfully')
            ->success()
            ->send();
    }

    // ── Called from edit form submit ──
    public function updateTherapist(int $therapistId, array $data): void
    {
        $dto = UpdateTherapistDTO::fromArray($data);

        $this->updateAction->execute($therapistId, $dto);

        Notification::make()
            ->title('Therapist updated')
            ->success()
            ->send();
    }

    // ── Called from table row suspend/activate toggle ──
    public function toggleTherapistStatus(int $therapistId, bool $isActive): void
    {
        $this->toggleAction->execute($therapistId, $isActive);

        Notification::make()
            ->title($isActive ? 'Therapist activated' : 'Therapist suspended')
            ->status($isActive ? 'success' : 'warning')
            ->send();
    }

    // ── Called from table row delete button ──
    public function deleteTherapist(int $therapistId): void
    {
        $this->deleteAction->execute($therapistId);

        Notification::make()
            ->title('Therapist deleted')
            ->danger()
            ->send();
    }

    // ── Provides therapist list to the blade view ──
    public function getTherapistsProperty(): LengthAwarePaginator
    {
        $dto = new FilterTherapistsDTO(
            search: $this->search !== '' ? $this->search : null,
            status: $this->status !== '' ? $this->status : null,
            planId: $this->planId !== '' ? (int) $this->planId : null,
        );

        return $this->therapistService->getFilteredTherapists($dto);
    }

    /**
     * Plans listed in {@see SubscriptionPlanEnum}; synced rows in `subscription_plans.name`.
     *
     * @return Collection<int, SubscriptionPlanModel>
     */
    public function getSelectableSubscriptionPlansProperty(): Collection
    {
        $slugs = array_map(
            static fn (SubscriptionPlanEnum $case): string => $case->value,
            SubscriptionPlanEnum::cases(),
        );

        return SubscriptionPlanModel::query()
            ->where('is_active', true)
            ->whereIn('name', $slugs)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }
}
