<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\AgenticAi\Actions\CreateCaseAgentBriefLimitAction;
use App\Core\AgenticAi\Actions\ToggleCaseAgentBriefLimitStatusAction;
use App\Core\AgenticAi\Actions\UpdateCaseAgentBriefLimitAction;
use App\Core\AgenticAi\DTO\CaseAgentBriefLimitFilterData;
use App\Core\AgenticAi\DTO\CreateCaseAgentBriefLimitData;
use App\Core\AgenticAi\DTO\UpdateCaseAgentBriefLimitData;
use App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitBelowUsageException;
use App\Core\AgenticAi\Models\CaseAgentBriefLimit;
use App\Core\AgenticAi\Repositories\CaseAgentBriefLimitRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\AgenticAi\Requests\StoreCaseAgentBriefLimitRules;
use App\Core\AgenticAi\Requests\UpdateCaseAgentBriefLimitRules;
use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;
use App\Filament\Concerns\NotifiesWithFilament;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\WithPagination;
use UnitEnum;

final class CaseBriefLimits extends Page
{
    use NotifiesWithFilament;
    use WithPagination;

    private const int PER_PAGE = 15;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static string|UnitEnum|null $navigationGroup = 'Business';

    protected static ?string $navigationLabel = 'AI Brief Limits';

    protected static ?string $title = 'AI Brief Limits';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'ai-brief-limits';

    protected string $view = 'filament.admin.pages.ai-brief-limits';

    public string $search = '';

    public string $status = 'all';

    public string $draftSearch = '';

    public string $draftStatus = 'all';

    /**
     * @var array{therapistId: string, requestLimit: string}
     */
    public array $createData = [
        'therapistId' => '',
        'requestLimit' => '40',
    ];

    public ?int $editingLimitId = null;

    /**
     * @var array{requestLimit: string}
     */
    public array $editData = [
        'requestLimit' => '',
    ];

    private CaseAgentBriefLimitRepository $limitRepository;

    private CaseAgentBriefUsageRepository $usageRepository;

    private CreateCaseAgentBriefLimitAction $createAction;

    private UpdateCaseAgentBriefLimitAction $updateAction;

    private ToggleCaseAgentBriefLimitStatusAction $toggleAction;

    public function boot(
        CaseAgentBriefLimitRepository $limitRepository,
        CaseAgentBriefUsageRepository $usageRepository,
        CreateCaseAgentBriefLimitAction $createAction,
        UpdateCaseAgentBriefLimitAction $updateAction,
        ToggleCaseAgentBriefLimitStatusAction $toggleAction,
    ): void {
        $this->limitRepository = $limitRepository;
        $this->usageRepository = $usageRepository;
        $this->createAction = $createAction;
        $this->updateAction = $updateAction;
        $this->toggleAction = $toggleAction;
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', CaseAgentBriefLimit::class);
    }

    public function mount(): void
    {
        $this->authorize('viewAny', CaseAgentBriefLimit::class);

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/ai-brief-limits', navigate: false);

            return;
        }

        $this->createData['requestLimit'] = (string) $this->usageRepository->defaultLimit();
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function applyFilters(): void
    {
        $this->search = trim($this->draftSearch);
        $this->status = $this->normalizeStatusFilter($this->draftStatus);
        $this->resetPage('briefLimitsPage');
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status = 'all';
        $this->draftSearch = '';
        $this->draftStatus = 'all';
        $this->resetPage('briefLimitsPage');
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== '' || $this->status !== 'all';
    }

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->createData = [
            'therapistId' => '',
            'requestLimit' => (string) $this->usageRepository->defaultLimit(),
        ];
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editingLimitId = null;
        $this->editData = [
            'requestLimit' => '',
        ];
    }

    public function updated(string $propertyName): void
    {
        if (str_starts_with($propertyName, 'createData.')) {
            $this->validateOnly($propertyName, StoreCaseAgentBriefLimitRules::rules(), StoreCaseAgentBriefLimitRules::messages());
        }

        if (str_starts_with($propertyName, 'editData.')) {
            $min = $this->minLimitForEditing();
            $this->validateOnly($propertyName, UpdateCaseAgentBriefLimitRules::rules($min), UpdateCaseAgentBriefLimitRules::messages($min));
        }
    }

    public function createLimit(): void
    {
        $this->authorize('create', CaseAgentBriefLimit::class);

        try {
            $this->validate(StoreCaseAgentBriefLimitRules::rules(), StoreCaseAgentBriefLimitRules::messages());
        } catch (ValidationException $exception) {
            $this->notifyError(collect($exception->errors())->flatten()->first() ?? 'Please correct the errors and try again.');

            throw $exception;
        }

        $therapistUserId = EncryptedId::decode($this->createData['therapistId']);

        if (! in_array($therapistUserId, $this->limitRepository->eligibleTherapistUserIds(), true)) {
            $this->addError('createData.therapistId', 'That therapist cannot be added, or already has a limit.');
            $this->notifyError('That therapist cannot be added, or already has a limit.');

            return;
        }

        try {
            $this->createAction->execute(new CreateCaseAgentBriefLimitData(
                therapistUserId: $therapistUserId,
                requestLimit: (int) $this->createData['requestLimit'],
                actorId: $this->actorId(),
            ));
        } catch (InvalidArgumentException $exception) {
            $this->addError('createData.therapistId', $exception->getMessage());
            $this->notifyError($exception->getMessage());

            return;
        }

        $this->resetCreateForm();
        $this->resetPage('briefLimitsPage');
        $this->notifySuccess('Case brief access added.');
        $this->dispatch('close-create-brief-limit-modal');
    }

    /**
     * @param  array{id?: string, requestLimit?: string|int}  $payload
     */
    public function updateLimitFromClient(array $payload): void
    {
        $encryptedId = (string) ($payload['id'] ?? '');
        $this->editData['requestLimit'] = (string) ($payload['requestLimit'] ?? '');
        $limit = $this->ownedLimit($encryptedId);
        $this->editingLimitId = (int) $limit->id;
        $this->authorize('update', $limit);

        $min = $this->usageRepository->usedCount((int) $limit->therapist_id);

        try {
            $this->validate(
                UpdateCaseAgentBriefLimitRules::rules($min),
                UpdateCaseAgentBriefLimitRules::messages($min),
            );
        } catch (ValidationException $exception) {
            $this->notifyError(collect($exception->errors())->flatten()->first() ?? 'Please correct the errors and try again.');

            throw $exception;
        }

        try {
            $this->updateAction->execute(new UpdateCaseAgentBriefLimitData(
                limitId: (int) $limit->id,
                requestLimit: (int) $this->editData['requestLimit'],
                actorId: $this->actorId(),
            ));
        } catch (CaseAgentBriefLimitBelowUsageException $exception) {
            $this->addError('editData.requestLimit', $exception->getMessage());
            $this->notifyError($exception->getMessage());

            return;
        } catch (ModelNotFoundException) {
            $this->notifyError('That limit could not be found.');
            $this->resetEditForm();
            $this->dispatch('close-edit-brief-limit-modal');

            return;
        }

        $this->resetEditForm();
        $this->notifySuccess('Request limit updated.');
        $this->dispatch('close-edit-brief-limit-modal');
    }

    public function toggleStatus(string $encryptedId): void
    {
        $limit = $this->ownedLimit($encryptedId);
        $this->authorize('update', $limit);

        try {
            $updated = $this->toggleAction->execute((int) $limit->id, $this->actorId());
        } catch (ModelNotFoundException) {
            $this->notifyError('That limit could not be found.');
            $this->dispatch('close-toggle-brief-limit-modal');

            return;
        }

        $this->notifySuccess(
            $updated->status === CaseAgentBriefLimitStatus::Active
                ? 'Case brief access is active.'
                : 'Case brief access is inactive.',
        );
        $this->dispatch('close-toggle-brief-limit-modal');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $this->authorize('viewAny', CaseAgentBriefLimit::class);

        $paginator = $this->limitRepository->paginate(
            new CaseAgentBriefLimitFilterData(
                search: $this->search !== '' ? $this->search : null,
                status: CaseAgentBriefLimitStatus::tryFrom($this->status),
            ),
            $this->getPage('briefLimitsPage'),
            self::PER_PAGE,
        );

        if ($paginator->isEmpty() && $paginator->total() > 0 && $this->getPage('briefLimitsPage') > 1) {
            $this->resetPage('briefLimitsPage');
            $paginator = $this->limitRepository->paginate(
                new CaseAgentBriefLimitFilterData(
                    search: $this->search !== '' ? $this->search : null,
                    status: CaseAgentBriefLimitStatus::tryFrom($this->status),
                ),
                $this->getPage('briefLimitsPage'),
                self::PER_PAGE,
            );
        }

        return [
            'rows' => $paginator,
            'eligibleTherapists' => $this->limitRepository->eligibleTherapistOptions(),
            'maxLimit' => CaseAgentBriefLimit::MAX_LIMIT,
        ];
    }

    private function minLimitForEditing(): int
    {
        if ($this->editingLimitId === null || $this->editingLimitId < 1) {
            return 1;
        }

        $limit = $this->limitRepository->find($this->editingLimitId);

        if ($limit === null) {
            return 1;
        }

        return max(1, $this->usageRepository->usedCount((int) $limit->therapist_id));
    }

    private function ownedLimit(string $encryptedId): CaseAgentBriefLimit
    {
        $limit = $this->limitRepository->find(EncryptedId::decode($encryptedId));

        if ($limit === null) {
            abort(404);
        }

        return $limit;
    }

    private function normalizeStatusFilter(string $value): string
    {
        return CaseAgentBriefLimitStatus::tryFrom($value) !== null ? $value : 'all';
    }

    private function actorId(): int
    {
        return (int) Auth::id();
    }
}
