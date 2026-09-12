<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages\Therapist;

use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\SubscriptionPlan as SubscriptionPlanModel;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\Actions\DeleteTherapistAction;
use App\Domains\Therapists\Actions\ToggleTherapistStatusAction;
use App\Domains\Therapists\Actions\UpdateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Exceptions\InvalidTherapistDataException;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Interface\Services\ITherapistService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistValidationRules;
use App\Filament\Concerns\DeduplicatesDeferredFilterApply;
use App\Filament\Concerns\LogsFilterApplyDebug;
use App\Filament\Concerns\MapsTherapistDuplicateUserFields;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Livewire\WithPagination;
use Throwable;
use UnitEnum;

class Therapists extends Page
{
    use DeduplicatesDeferredFilterApply;
    use LogsFilterApplyDebug;
    use MapsTherapistDuplicateUserFields;
    use WithPagination;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected string $view = 'filament.admin.TherapistPage.therapists';

    protected static ?string $title = 'Therapists';

    protected static ?int $navigationSort = 10;

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /** Applied filters — used in the list query (set only on Apply / Clear). */
    public string $search = '';

    public string $status = 'all';

    public string $planId = 'all';

    public string $endingWithin = 'all';

    /** Draft filters — bound to the toolbar; copied into applied on Apply. */
    public string $draftSearch = '';

    public string $draftStatus = 'all';

    public string $draftPlanId = 'all';

    public string $draftEndingWithin = 'all';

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
        'custom_discount_percent' => null,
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

    protected ITherapistRepository $therapistRepository;

    protected IDiscountSubscriptionPlanRepository $discountRepository;

    protected ISubscriptionPlanRepository $planRepository;

    public function boot(
        CreateTherapistAction $createAction,
        UpdateTherapistAction $updateAction,
        DeleteTherapistAction $deleteAction,
        ToggleTherapistStatusAction $toggleAction,
        ITherapistService $therapistService,
        ITherapistRepository $therapistRepository,
        IDiscountSubscriptionPlanRepository $discountRepository,
        ISubscriptionPlanRepository $planRepository,
    ): void {
        $this->createAction = $createAction;
        $this->updateAction = $updateAction;
        $this->deleteAction = $deleteAction;
        $this->toggleAction = $toggleAction;
        $this->therapistService = $therapistService;
        $this->therapistRepository = $therapistRepository;
        $this->discountRepository = $discountRepository;
        $this->planRepository = $planRepository;
    }

    public function applyFilters(
        ?string $draftSearchOverride = null,
        ?string $draftStatusOverride = null,
        ?string $draftPlanIdOverride = null,
        ?string $draftEndingWithinOverride = null,
    ): void {
        // Copy toolbar drafts → applied query filters.
        // Optional overrides flush toolbar inputs immediately so Enter/Apply
        // cannot race past wire:model.live (debounced text) or in-flight select sync.
        if ($draftSearchOverride !== null) {
            $this->draftSearch = $draftSearchOverride;
        }

        if ($draftStatusOverride !== null) {
            $this->draftStatus = $draftStatusOverride;
        }

        if ($draftPlanIdOverride !== null) {
            $this->draftPlanId = $draftPlanIdOverride;
        }

        if ($draftEndingWithinOverride !== null) {
            $this->draftEndingWithin = $draftEndingWithinOverride;
        }

        $nextStatus = $this->draftStatus;
        if ($nextStatus === '' || $nextStatus === '*') {
            $nextStatus = 'all';
        }

        $nextPlanId = $this->draftPlanId;
        if ($nextPlanId === '' || $nextPlanId === '*') {
            $nextPlanId = 'all';
        }

        $nextEndingWithin = $this->draftEndingWithin;
        if ($nextEndingWithin === '' || $nextEndingWithin === '*') {
            $nextEndingWithin = 'all';
        }

        if ($this->shouldSkipDuplicateFilterApply('apply', [
            'search' => $this->wildcardText($this->draftSearch) ?? '',
            'status' => $nextStatus,
            'planId' => $nextPlanId,
            'endingWithin' => $nextEndingWithin,
        ])) {
            return;
        }

        $this->search = $this->draftSearch;
        $this->status = $this->draftStatus;
        $this->planId = $this->draftPlanId;
        $this->endingWithin = $this->draftEndingWithin;

        $this->normalizeFilterDefaults();
        $this->syncDraftsFromApplied();
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    public function clearFilters(): void
    {
        if ($this->shouldSkipDuplicateFilterApply('clear', [
            'search' => '',
            'status' => 'all',
            'planId' => 'all',
            'endingWithin' => 'all',
        ])) {
            return;
        }

        $this->search = '';
        $this->status = 'all';
        $this->planId = 'all';
        $this->endingWithin = 'all';
        $this->syncDraftsFromApplied();
        $this->beginFilterApplyDebug();
        $this->refreshFilteredList();
    }

    /**
     * Keep toolbar inputs in sync with the last applied filter set.
     */
    private function syncDraftsFromApplied(): void
    {
        $this->draftSearch = $this->search;
        $this->draftStatus = $this->status;
        $this->draftPlanId = $this->planId;
        $this->draftEndingWithin = $this->endingWithin;
    }

    /**
     * Empty text / "all" dropdowns / literal "*" mean unrestricted (*) for
     * that dimension. Active filters are always AND-combined in the DTO.
     */
    private function normalizeFilterDefaults(): void
    {
        $this->search = $this->wildcardText($this->search) ?? '';

        if ($this->status === '' || $this->status === '*') {
            $this->status = 'all';
        }

        if ($this->planId === '' || $this->planId === '*') {
            $this->planId = 'all';
        }

        if ($this->endingWithin === '' || $this->endingWithin === '*') {
            $this->endingWithin = 'all';
        }
    }

    /**
     * @return non-empty-string|null Null = match all (*) for this text field.
     */
    private function wildcardText(string $value): ?string
    {
        $trimmed = trim($value);

        if ($trimmed === '' || $trimmed === '*') {
            return null;
        }

        return $trimmed;
    }

    /**
     * Apply / clear must drop cached rows and rewind pagination so the
     * next render re-queries with the submitted AND filter combination.
     */
    private function refreshFilteredList(): void
    {
        unset($this->therapists);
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
        return TherapistValidationRules::createRules();
    }

    protected function messages(): array
    {
        return TherapistValidationRules::createMessages();
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->reset('createData');
    }

    /**
     * Set password + confirmation together so generate-password is one morph.
     */
    public function setGeneratedPassword(string $password): void
    {
        $this->createData['password'] = $password;
        $this->createData['password_confirmation'] = $password;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitNewTherapist(array $data): void
    {
        $this->authorize('create', TherapistProfile::class);

        $this->createData = $data;
        $this->createData['email'] = trim((string) ($this->createData['email'] ?? ''));
        $this->createData['date_of_birth'] = trim((string) ($this->createData['date_of_birth'] ?? ''));
        $this->createData['type'] = trim((string) ($this->createData['type'] ?? ''));
        $this->createData['phone'] = app(PhoneE164Normalizer::class)->format(
            (string) ($this->createData['phone'] ?? ''),
        ) ?? '';

        if (($this->createData['custom_discount_percent'] ?? '') === '') {
            $this->createData['custom_discount_percent'] = null;
        }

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
        $plan = $this->planRepository->find($planId);

        if ($plan === null) {
            $this->notifyCreateTherapistFailed('Selected plan is invalid.');

            return;
        }

        if (! $plan->is_active) {
            $this->notifyCreateTherapistFailed('The selected subscription plan is not active.');

            return;
        }

        $allowedDurations = self::planDurations($plan);
        $rawDuration = (string) ($this->createData['duration_months'] ?? '');
        $usingDays = str_starts_with($rawDuration, 'd:');
        $usingCustom = str_starts_with($rawDuration, 'c:');
        $durationMonths = ($usingDays || $usingCustom) ? 0 : (int) $rawDuration;

        if ($usingDays) {
            $durationDays = (int) substr($rawDuration, 2);

            if ((int) ($plan->duration_days ?? 0) !== $durationDays) {
                $this->notifyCreateTherapistFailed('The selected duration is not available for this plan.');

                return;
            }
        } elseif ($usingCustom) {
            if (! SubscriptionPlanPricing::supportsCustomTerms($plan)) {
                $this->notifyCreateTherapistFailed('Custom terms are not available for this plan.');

                return;
            }

            if (! SubscriptionPlanPricing::isValidCustomMonths((int) substr($rawDuration, 2))) {
                $this->notifyCreateTherapistFailed('Custom duration must be between 1 and 12 months.');

                return;
            }

            $customPercent = round((float) ($this->createData['custom_discount_percent'] ?? 0), 2);

            if (! SubscriptionPlanPricing::isValidCustomPercent($customPercent)) {
                $this->notifyCreateTherapistFailed('Custom discount must be between 0 and 100 percent.');

                return;
            }

            $this->createData['custom_discount_percent'] = $customPercent;
        } elseif (! in_array($durationMonths, $allowedDurations, true)) {
            $this->notifyCreateTherapistFailed('The selected duration is not available for this plan.');

            return;
        }

        // Resolve the discount server-side so a client cannot inject an arbitrary id.
        $this->createData['discount_id'] = '';
        $includeDiscount = in_array((string) ($this->createData['include_discount'] ?? '0'), ['1', 'true'], true);

        if ($usingCustom) {
            // Custom terms carry their own discount — the catalog toggle never applies.
            $this->createData['include_discount'] = '0';
            $includeDiscount = false;
        }

        if ($includeDiscount) {
            if ($usingDays) {
                $this->notifyCreateTherapistFailed('Discounts apply to month billing periods only.');

                return;
            }

            $eligibleDiscount = $this->discountRepository->findActiveForPlan($planId);

            if ($eligibleDiscount === null) {
                $this->notifyCreateTherapistFailed('No active discount is available for this plan.');

                return;
            }

            if (! SubscriptionPlanPricing::discountAppliesToPeriod($eligibleDiscount, $durationMonths)) {
                $this->notifyCreateTherapistFailed('The active discount does not apply to the selected duration.');

                return;
            }

            $this->createData['discount_id'] = (string) $eligibleDiscount->id;
        }

        try {
            $dto = CreateTherapistDTO::fromArray($this->createData);
            $passwordBlank = trim((string) ($this->createData['password'] ?? '')) === '';

            $this->createAction->execute($dto);
        } catch (UniqueConstraintViolationException $exception) {
            $this->notifyCreateTherapistFailed($this->duplicateUserFieldMessage($exception));

            return;
        } catch (InvalidTherapistDataException $exception) {
            $this->notifyCreateTherapistFailed($exception->getMessage());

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
            ->body($passwordBlank
                ? 'An activation link will be sent by WhatsApp so the therapist can set their password.'
                : null)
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

    private function notifyUpdateTherapistFailed(?string $message = null): void
    {
        Notification::make()
            ->title('Could not update therapist')
            ->body($message ?? 'Please correct the errors and try again.')
            ->danger()
            ->send();
    }

    // ── Called from edit form submit ──
    public function updateTherapist(int $therapistId, array $data): void
    {
        $profile = $this->therapistRepository->find($therapistId);

        if ($profile === null) {
            Notification::make()
                ->title('Could not update therapist')
                ->body('Therapist not found.')
                ->danger()
                ->send();

            return;
        }

        $this->authorize('update', $profile);

        $payload = array_merge(
            [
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
            ],
            array_intersect_key($data, array_flip([
                'first_name',
                'middle_name',
                'last_name',
                'email',
                'phone',
                'date_of_birth',
                'type',
                'license_nb',
                'clinic_address',
                'password',
                'password_confirmation',
            ])),
        );

        $payload['email'] = trim((string) ($payload['email'] ?? ''));
        $payload['date_of_birth'] = trim((string) ($payload['date_of_birth'] ?? ''));
        $payload['phone'] = app(PhoneE164Normalizer::class)->format($payload['phone']) ?? '';

        $validator = Validator::make(
            ['editData' => $payload],
            TherapistValidationRules::editRules((int) $profile->user_id),
            TherapistValidationRules::editMessages(),
        );

        if ($validator->fails()) {
            Notification::make()
                ->title('Could not update therapist')
                ->body($validator->errors()->first())
                ->danger()
                ->send();

            return;
        }

        $dto = UpdateTherapistDTO::fromArray($payload);

        try {
            $this->updateAction->execute($therapistId, $dto);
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

        Notification::make()
            ->title('Therapist updated')
            ->success()
            ->send();
    }

    /** Active toggle in the therapists list table. */
    public function setTherapistActive(int $therapistId, bool $isActive): void
    {
        $profile = $this->therapistRepository->find($therapistId);

        if ($profile === null) {
            return;
        }

        $this->authorize('update', $profile);

        $this->toggleAction->execute($therapistId, $isActive);

        Notification::make()
            ->title($isActive ? 'Therapist activated' : 'Therapist deactivated')
            ->status($isActive ? 'success' : 'warning')
            ->send();
    }

    public function confirmDeleteTherapist(int $therapistId): void
    {
        $profile = $this->therapistRepository->find($therapistId);

        if ($profile === null) {
            return;
        }

        $this->authorize('delete', $profile);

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

    /**
     * Map UI defaults to unrestricted (*) dimensions. Each non-null
     * field is ANDed in {@see TherapistRepository::filterTherapists()}.
     */
    private function buildFilterDto(): FilterTherapistsDTO
    {
        return new FilterTherapistsDTO(
            search: $this->wildcardText($this->search),
            status: in_array($this->status, ['active', 'suspended'], true) ? $this->status : null,
            planId: ($this->planId !== '' && $this->planId !== 'all' && $this->planId !== '*')
                ? (int) $this->planId
                : null,
            endingWithin: in_array($this->endingWithin, ['today', 'week', 'month'], true)
                ? $this->endingWithin
                : null,
        );
    }

    // ── Provides therapist list to the blade view ──
    public function getTherapistsProperty(): LengthAwarePaginator
    {
        return $this->therapistService->getFilteredTherapists($this->buildFilterDto(), $this->getPage());
    }

    /**
     * Same query as {@see TherapistDetails::getSelectableSubscriptionPlansProperty()}.
     *
     * @return Collection<int, SubscriptionPlanModel>
     */
    public function getSelectableSubscriptionPlansProperty(): Collection
    {
        return $this->planRepository->listAll(isActive: true);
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
                ];
            }

            $payload[(string) $plan->id] = [
                'id' => (int) $plan->id,
                'price' => (float) $plan->price,
                'durations' => self::planDurations($plan),
                'duration_days' => $plan->duration_days !== null && (int) $plan->duration_days > 0
                    ? (int) $plan->duration_days
                    : null,
                'allows_custom' => SubscriptionPlanPricing::supportsCustomTerms($plan),
                'discount' => $discountPayload,
            ];
        }

        return $payload;
    }

    protected function getViewData(): array
    {
        return $this->withFilterApplyDebugCompletion(
            'admin.therapists',
            function (): array {
                $dto = $this->buildFilterDto();
                $therapists = $this->therapistService->getFilteredTherapists($dto, $this->getPage());

                if ($therapists->isEmpty() && $therapists->total() > 0 && $this->getPage() > 1) {
                    $this->resetPage();
                    $therapists = $this->therapistService->getFilteredTherapists($dto, $this->getPage());
                }

                return [
                    'dto' => $dto,
                    'therapists' => $therapists,
                    'viewData' => [
                        'stats' => $this->therapistService->stats(),
                        'therapists' => $therapists,
                    ],
                ];
            },
            function (mixed $result): array {
                if (! is_array($result)) {
                    $dto = $this->buildFilterDto();

                    return [
                        'search' => $dto->search ?? '*',
                        'status' => $dto->status ?? '*',
                        'planId' => $dto->planId ?? '*',
                        'endingWithin' => $dto->endingWithin ?? '*',
                        'logic' => 'AND between dimensions',
                        'page' => $this->getPage(),
                    ];
                }

                /** @var \App\Domains\Therapists\DTO\FilterTherapistsDTO $dto */
                $dto = $result['dto'];

                return [
                    'search' => $dto->search ?? '*',
                    'status' => $dto->status ?? '*',
                    'planId' => $dto->planId ?? '*',
                    'endingWithin' => $dto->endingWithin ?? '*',
                    'logic' => 'AND between dimensions',
                    'page' => $this->getPage(),
                ];
            },
            function (mixed $result): array {
                /** @var array{therapists: \Illuminate\Contracts\Pagination\LengthAwarePaginator} $result */
                $therapists = $result['therapists'];

                return [
                    'total' => $therapists->total(),
                    'page' => $therapists->currentPage(),
                    'per_page' => $therapists->perPage(),
                    'ids' => $this->filterDebugIds($therapists->items()),
                ];
            },
        )['viewData'];
    }
}
