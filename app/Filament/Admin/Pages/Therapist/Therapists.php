<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\DeleteTherapistAction;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Users\Support\UserCredentialGuard;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\WithPagination;
use Throwable;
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

    public string $endingWithin = '';

    public array $createData = [
        'email' => '',
        'first_name' => '',
        'middle_name' => '',
        'last_name' => '',
        'phone' => '',
        'date_of_birth' => '',
        'type' => '',
        'license_nb' => '',
        'clinic_address' => '',
        'plan_id' => '',
        'duration_months' => '',
        'include_discount' => '0',
        'discount_id' => '',
        'password' => '',
        'password_confirmation' => '',
    ];

    // ── Injected via constructor ──
    protected CreateTherapistAction $createAction;

    protected UpdateTherapistAction $updateAction;

    protected DeleteTherapistAction $deleteAction;

    protected ToggleTherapistStatusAction $toggleAction;

    protected ITherapistService $therapistService;

    protected IDiscountSubscriptionPlanRepository $discountRepository;

    public function boot(
        CreateTherapistAction $createAction,
        UpdateTherapistAction $updateAction,
        DeleteTherapistAction $deleteAction,
        ToggleTherapistStatusAction $toggleAction,
        ITherapistService $therapistService,
        IDiscountSubscriptionPlanRepository $discountRepository,
    ): void {
        $this->createAction = $createAction;
        $this->updateAction = $updateAction;
        $this->deleteAction = $deleteAction;
        $this->toggleAction = $toggleAction;
        $this->therapistService = $therapistService;
        $this->discountRepository = $discountRepository;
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

    public function updatedEndingWithin(): void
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
            'createData.email' => [
                'required',
                'email:rfc',
                UserCredentialGuard::uniqueEmailRule(),
            ],
            'createData.first_name' => [
                'required',
                'string',
                'min:1',
                'max:100',
            ],
            'createData.middle_name' => [
                'nullable',
                'string',
                'max:100',
            ],
            'createData.last_name' => [
                'required',
                'string',
                'min:1',
                'max:100',
            ],
            'createData.phone' => [
                'required',
                'string',
                'regex:/^\+[1-9]\d{6,14}$/',
                UserCredentialGuard::uniquePhoneRule(),
            ],
            'createData.date_of_birth' => [
                'required',
                'date',
                'before:today',
                'after:1900-01-01',
            ],
            'createData.type' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (TherapistType $case): string => $case->value,
                    TherapistType::cases(),
                )),
            ],
            'createData.license_nb' => [
                'nullable',
                'string',
                'max:50',
            ],
            'createData.clinic_address' => [
                'nullable',
                'string',
                'max:255',
            ],
            'createData.plan_id' => [
                'required',
                'integer',
                'exists:subscription_plans,id',
            ],
            'createData.duration_months' => [
                'required',
                'integer',
                'in:1,3,6,12',
            ],
            'createData.include_discount' => [
                'nullable',
                'in:0,1',
            ],
            'createData.discount_id' => [
                'nullable',
                'integer',
                'exists:discount_subscription_plans,id',
            ],
            'createData.password' => [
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
            'createData.email.required' => 'Email address is required.',
            'createData.email.email' => 'Please enter a valid email address.',
            'createData.email.unique' => 'This email is already registered.',
            'createData.first_name.required' => 'First name is required.',
            'createData.first_name.min' => 'First name must be at least 1 character.',
            'createData.first_name.max' => 'First name must not exceed 100 characters.',
            'createData.middle_name.max' => 'Middle name must not exceed 100 characters.',
            'createData.last_name.required' => 'Last name is required.',
            'createData.last_name.min' => 'Last name must be at least 1 character.',
            'createData.last_name.max' => 'Last name must not exceed 100 characters.',
            'createData.phone.required' => 'Phone number is required.',
            'createData.phone.regex' => 'Phone number must start with + followed by digits (e.g. +9613000001).',
            'createData.phone.unique' => 'This phone number is already registered.',
            'createData.date_of_birth.required' => 'Date of birth is required.',
            'createData.date_of_birth.date' => 'Please enter a valid date.',
            'createData.date_of_birth.before' => 'Date of birth cannot be in the future.',
            'createData.date_of_birth.after' => 'Please enter a valid date of birth.',
            'createData.type.required' => 'Please select a therapist type.',
            'createData.type.in' => 'Invalid therapist type selected.',
            'createData.plan_id.required' => 'Please select a subscription plan.',
            'createData.plan_id.exists' => 'Selected plan is invalid.',
            'createData.duration_months.required' => 'Please select a subscription duration.',
            'createData.duration_months.in' => 'Invalid duration selected.',
            'createData.discount_id.exists' => 'The selected discount is invalid.',
            'createData.password.min' => 'Password must be at least 8 characters.',
            'createData.password.confirmed' => 'Password confirmation does not match.',
        ];
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->reset('createData');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitNewTherapist(array $data): void
    {
        $this->createData = $data;
        $this->createData['email'] = trim((string) ($this->createData['email'] ?? ''));

        $validator = Validator::make(
            ['createData' => $this->createData],
            $this->rules(),
            $this->messages(),
        );

        if ($validator->fails()) {
            $this->notifyCreateTherapistFailed($validator->errors()->first());

            return;
        }

        $planId = (int) $this->createData['plan_id'];
        $plan = SubscriptionPlanModel::query()->find($planId);

        if ($plan === null) {
            $this->notifyCreateTherapistFailed('Selected plan is invalid.');

            return;
        }

        $allowedDurations = self::planDurations($plan);

        if (! in_array((int) $this->createData['duration_months'], $allowedDurations, true)) {
            $this->notifyCreateTherapistFailed('The selected duration is not available for this plan.');

            return;
        }

        // Resolve the discount server-side so a client cannot inject an arbitrary id.
        $this->createData['discount_id'] = '';
        $includeDiscount = in_array((string) ($this->createData['include_discount'] ?? '0'), ['1', 'true'], true);

        if ($includeDiscount) {
            $eligibleDiscount = $this->discountRepository->findActiveForPlan($planId);

            if ($eligibleDiscount === null) {
                $this->notifyCreateTherapistFailed('No active discount is available for this plan.');

                return;
            }

            $this->createData['discount_id'] = (string) $eligibleDiscount->id;
        }

        try {
            $dto = CreateTherapistDTO::fromArray($this->createData);

            $this->createAction->execute($dto);
        } catch (UniqueConstraintViolationException $exception) {
            $this->notifyCreateTherapistFailed($this->duplicateUserFieldMessage($exception));

            return;
        } catch (Throwable $throwable) {
            report($throwable);

            $this->notifyCreateTherapistFailed(
                'An unexpected error occurred while creating the therapist. Please try again.',
            );

            return;
        }

        $this->resetPage();

        Notification::make()
            ->title('Therapist created successfully')
            ->success()
            ->send();

        $this->closeCreateTherapistModal();
    }

    private function closeCreateTherapistModal(): void
    {
        $this->dispatch('close-create-therapist-modal');
    }

    private function notifyCreateTherapistFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not create therapist')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    private function duplicateUserFieldMessage(UniqueConstraintViolationException $exception): string
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'users_phone_unique') || str_contains($message, '(phone)')) {
            return 'This phone number is already registered.';
        }

        if (str_contains($message, 'users_email_unique') || str_contains($message, '(email)')) {
            return 'This email is already registered.';
        }

        return 'A therapist with these account details already exists.';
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

    /** Active toggle in the therapists list table. */
    public function setTherapistActive(int $therapistId, bool $isActive): void
    {
        $this->toggleAction->execute($therapistId, $isActive);

        Notification::make()
            ->title($isActive ? 'Therapist activated' : 'Therapist deactivated')
            ->status($isActive ? 'success' : 'warning')
            ->send();
    }

    public function confirmDeleteTherapist(int $therapistId): void
    {
        try {
            $this->deleteAction->execute($therapistId);
        } catch (\DomainException $exception) {
            Notification::make()
                ->title('Cannot delete therapist')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            $this->dispatch('close-delete-therapist-modal');

            return;
        }

        $this->resetPage();

        Notification::make()
            ->title('Therapist deleted')
            ->success()
            ->send();

        $this->dispatch('close-delete-therapist-modal');
    }

    // ── Provides therapist list to the blade view ──
    public function getTherapistsProperty(): LengthAwarePaginator
    {
        $dto = new FilterTherapistsDTO(
            search: $this->search !== '' ? $this->search : null,
            status: $this->status !== '' ? $this->status : null,
            planId: $this->planId !== '' ? (int) $this->planId : null,
            endingWithin: in_array($this->endingWithin, ['today', 'week', 'month'], true)
                ? $this->endingWithin
                : null,
        );

        return $this->therapistService->getFilteredTherapists($dto);
    }

    /**
     * Same query as {@see TherapistDetails::getSelectableSubscriptionPlansProperty()}.
     *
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
     * @return list<int>
     */
    private static function planDurations(SubscriptionPlanModel $plan): array
    {
        $durations = [];

        if ($plan->has_1_month) {
            $durations[] = 1;
        }
        if ($plan->has_3_month) {
            $durations[] = 3;
        }
        if ($plan->has_6_month) {
            $durations[] = 6;
        }
        if ($plan->has_12_month) {
            $durations[] = 12;
        }

        return $durations;
    }

    /**
     * Plan options for the create form: available durations + the single
     * active, non-expired discount (if any) per plan.
     *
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

                $discountPayload = [
                    'id' => (int) $discount->id,
                    'type' => $isPercentage ? 'percentage' : 'fixed',
                    'value' => $value,
                    'label' => $valueLabel.' off',
                    'desc' => $valueLabel.' off'
                        .($discount->expiry_date !== null ? ' · valid until '.$discount->expiry_date->format('Y-m-d') : ''),
                ];
            }

            $payload[(string) $plan->id] = [
                'id' => (int) $plan->id,
                'price' => (float) $plan->price,
                'durations' => self::planDurations($plan),
                'discount' => $discountPayload,
            ];
        }

        return $payload;
    }

    protected function getViewData(): array
    {
        return [
            'stats' => $this->therapistService->stats(),
        ];
    }
}
