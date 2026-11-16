<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Core\Export\ExportResponse;
use App\Domains\PublicIntake\TherapistLeads\Actions\BulkDeleteTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\BulkUpdateTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\CreateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\DeleteTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\ExportTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\ImportTherapistLeadsAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadFollowUpAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadStatusAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadBulkActionData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadBulkUpdateData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportDuplicateData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportPreviewData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRowData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadStatsData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadContactMethod;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSortColumn;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadType;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadEmailException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadInstagramException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\TherapistLeadImportException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Interface\Services\ITherapistLeadImportService;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactResolver;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadRules;
use App\Domains\Users\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnitEnum;

final class Leads extends Page
{
    use WithFileUploads;
    use WithPagination;

    /** Stat cards that apply a filter when clicked. */
    public const array CARDS = ['total', 'new_this_week', 'contacted', 'interested', 'subscribed', 'overdue'];

    /** Properties bound to the filter bar; changing one resets the page and the selection. */
    private const array FILTER_PROPERTIES = ['search', 'status', 'source', 'overdueOnly', 'type', 'region', 'importBatch', 'contactMethod'];

    /** Filters that live behind the "More filters" toggle. */
    private const array MORE_FILTER_PROPERTIES = ['type', 'region', 'importBatch', 'contactMethod', 'overdueOnly'];

    private const int FILTER_TEXT_MAX = 120;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-phone-arrow-up-right';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Leads';

    protected static ?string $slug = 'leads';

    protected string $view = 'filament.admin.pages.leads';

    protected static ?string $title = 'Leads';

    protected static ?int $navigationSort = 12;

    public string $search = '';

    public string $status = 'all';

    public string $source = 'all';

    public bool $overdueOnly = false;

    /** Set only by the "New this week" stat card. */
    public bool $newThisWeek = false;

    public string $type = 'all';

    public string $region = 'all';

    public string $importBatch = 'all';

    public string $contactMethod = 'all';

    #[Url(as: 'sort', except: '')]
    public string $sort = '';

    #[Url(as: 'direction', except: TherapistLeadFilterData::DIRECTION_ASC)]
    public string $direction = TherapistLeadFilterData::DIRECTION_ASC;

    #[Url(as: 'perPage', except: 25)]
    public $perPage = 25;

    /** @var list<int> lead ids selected on the current page */
    public array $selectedIds = [];

    public bool $selectPage = false;

    public string $bulkStatus = '';

    public string $bulkFollowUpDate = '';

    /** @var TemporaryUploadedFile|null the uploaded lead workbook; the only input the import trusts */
    public $importFile = null;

    /**
     * Display-only summary of the uploaded file. Never read back by the import, which re-reads the file.
     *
     * @var array<string, mixed>|null
     */
    public ?array $importPreview = null;

    /** @var array<string, int|string>|null */
    public ?array $importResult = null;

    public ?string $importError = null;

    /** @var array<string, string> */
    public array $createData = [];

    public ?int $editingLeadId = null;

    /** @var array<string, string> */
    public array $editData = [];

    protected CreateTherapistLeadAction $createTherapistLeadAction;

    protected UpdateTherapistLeadAction $updateTherapistLeadAction;

    protected ITherapistLeadRepository $therapistLeadRepository;

    public function boot(
        CreateTherapistLeadAction $createTherapistLeadAction,
        UpdateTherapistLeadAction $updateTherapistLeadAction,
        ITherapistLeadRepository $therapistLeadRepository,
    ): void {
        $this->createTherapistLeadAction = $createTherapistLeadAction;
        $this->updateTherapistLeadAction = $updateTherapistLeadAction;
        $this->therapistLeadRepository = $therapistLeadRepository;
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can('viewAny', TherapistLead::class);
    }

    public function mount(): void
    {
        $this->authorize('viewAny', TherapistLead::class);

        $this->createData = $this->defaultFormData();
        $this->editData = $this->defaultFormData();
        $this->perPage = TherapistLeadFilterData::normalizePerPage($this->perPage);
        $this->normalizeSort();
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    /**
     * @return LengthAwarePaginator<int, TherapistLead>
     */
    #[Computed]
    public function leads(): LengthAwarePaginator
    {
        $filters = $this->buildFilterDto();

        return $this->therapistLeadRepository->paginate(
            $filters,
            $filters->perPage,
            $this->getPage(ITherapistLeadRepository::PAGE_NAME),
        );
    }

    #[Computed]
    public function stats(): TherapistLeadStatsData
    {
        return $this->therapistLeadRepository->stats();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function regionOptions(): array
    {
        return $this->therapistLeadRepository->regionOptions();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function importBatchOptions(): array
    {
        return $this->therapistLeadRepository->importBatchOptions();
    }

    /**
     * @return array<string, string>
     */
    public function getStatusOptionsProperty(): array
    {
        return TherapistLeadStatus::options();
    }

    /**
     * @return array<string, string>
     */
    public function getSourceOptionsProperty(): array
    {
        return TherapistLeadSource::options();
    }

    /**
     * @return array<string, string>
     */
    public function getTypeOptionsProperty(): array
    {
        return TherapistLeadType::options();
    }

    /**
     * @return array<string, string>
     */
    public function getContactMethodOptionsProperty(): array
    {
        return TherapistLeadContactMethod::options();
    }

    /**
     * @return list<int>
     */
    public function getPerPageOptionsProperty(): array
    {
        return TherapistLeadFilterData::perPageOptions();
    }

    /**
     * Choices for the toolbar "Sort by" select. The empty key is the default order.
     *
     * @return array<string, string>
     */
    public function getSortOptionsProperty(): array
    {
        return [
            '' => 'Default',
            TherapistLeadSortColumn::Name->value => 'Name',
            TherapistLeadSortColumn::Followers->value => 'Followers',
            TherapistLeadSortColumn::FoundAt->value => 'Found date',
            TherapistLeadSortColumn::FollowUpDate->value => 'Follow-up',
            TherapistLeadSortColumn::Status->value => 'Status',
        ];
    }

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'createData.')) {
            $this->validateOnly($propertyName, TherapistLeadRules::forForm('createData'), TherapistLeadRules::messages('createData'));

            return;
        }

        if (in_array($propertyName, self::FILTER_PROPERTIES, true)) {
            $this->normalizeFilters();
            $this->resetListState();
        }
    }

    public function updatedPerPage(mixed $value): void
    {
        $this->perPage = TherapistLeadFilterData::normalizePerPage($value);
        $this->resetListState();
    }

    public function goToLeadsPage(int $page): void
    {
        $this->setPage(max(1, $page), ITherapistLeadRepository::PAGE_NAME);
        $this->clearSelection();
    }

    public function sortBy(string $column): void
    {
        if (TherapistLeadSortColumn::tryFrom($column) === null) {
            return;
        }

        if ($this->sort === $column) {
            $this->direction = $this->direction === TherapistLeadFilterData::DIRECTION_ASC
                ? TherapistLeadFilterData::DIRECTION_DESC
                : TherapistLeadFilterData::DIRECTION_ASC;
        } else {
            $this->sort = $column;
            $this->direction = TherapistLeadFilterData::DIRECTION_ASC;
        }

        $this->resetListState();
    }

    /** The toolbar "Sort by" select changed the column; the header buttons read the same property. */
    public function updatedSort(): void
    {
        $this->normalizeSort();

        if ($this->sort === '') {
            $this->direction = TherapistLeadFilterData::DIRECTION_ASC;
        }

        $this->resetListState();
    }

    public function toggleSortDirection(): void
    {
        if ($this->sort === '') {
            return;
        }

        $this->direction = $this->direction === TherapistLeadFilterData::DIRECTION_ASC
            ? TherapistLeadFilterData::DIRECTION_DESC
            : TherapistLeadFilterData::DIRECTION_ASC;

        $this->resetListState();
    }

    /** A stat card was clicked: show exactly what it counts. */
    public function filterByCard(string $card): void
    {
        if (! in_array($card, self::CARDS, true)) {
            return;
        }

        $this->status = 'all';
        $this->overdueOnly = false;
        $this->newThisWeek = false;

        match ($card) {
            'new_this_week' => $this->newThisWeek = true,
            'contacted' => $this->status = TherapistLeadStatus::Contacted->value,
            'interested' => $this->status = TherapistLeadStatus::Interested->value,
            'subscribed' => $this->status = TherapistLeadStatus::Subscribed->value,
            'overdue' => $this->overdueOnly = true,
            default => null,
        };

        $this->resetListState();
    }

    public function activeCard(): string
    {
        if ($this->newThisWeek && ! $this->overdueOnly && $this->status === 'all') {
            return 'new_this_week';
        }

        if ($this->overdueOnly && ! $this->newThisWeek && $this->status === 'all') {
            return 'overdue';
        }

        if (! $this->overdueOnly && ! $this->newThisWeek) {
            return match ($this->status) {
                'all' => 'total',
                TherapistLeadStatus::Contacted->value => 'contacted',
                TherapistLeadStatus::Interested->value => 'interested',
                TherapistLeadStatus::Subscribed->value => 'subscribed',
                default => '',
            };
        }

        return '';
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status = 'all';
        $this->source = 'all';
        $this->overdueOnly = false;
        $this->newThisWeek = false;
        $this->type = 'all';
        $this->region = 'all';
        $this->importBatch = 'all';
        $this->contactMethod = 'all';
        $this->resetListState();
    }

    /** Clears one filter from its chip under the filter bar. */
    public function removeFilter(string $filter): void
    {
        match ($filter) {
            'search' => $this->search = '',
            'status' => $this->status = 'all',
            'source' => $this->source = 'all',
            'type' => $this->type = 'all',
            'region' => $this->region = 'all',
            'importBatch' => $this->importBatch = 'all',
            'contactMethod' => $this->contactMethod = 'all',
            'overdueOnly' => $this->overdueOnly = false,
            'newThisWeek' => $this->newThisWeek = false,
            default => null,
        };

        $this->resetListState();
    }

    /**
     * One removable chip per active filter, in filter bar order.
     *
     * @return list<array{key: string, label: string}>
     */
    public function activeFilterChips(): array
    {
        $chips = [];

        if ($this->search !== '') {
            $chips[] = ['key' => 'search', 'label' => 'Search: '.$this->search];
        }

        $status = TherapistLeadStatus::tryFrom($this->status);
        $source = TherapistLeadSource::tryFrom($this->source);
        $type = TherapistLeadType::tryFrom($this->type);
        $contactMethod = TherapistLeadContactMethod::tryFrom($this->contactMethod);

        if ($status !== null) {
            $chips[] = ['key' => 'status', 'label' => 'Status: '.$status->label()];
        }

        if ($source !== null) {
            $chips[] = ['key' => 'source', 'label' => 'Source: '.$source->label()];
        }

        if ($type !== null) {
            $chips[] = ['key' => 'type', 'label' => 'Type: '.$type->label()];
        }

        if ($this->region !== 'all') {
            $chips[] = ['key' => 'region', 'label' => 'Region: '.$this->region];
        }

        if ($this->importBatch !== 'all') {
            $chips[] = ['key' => 'importBatch', 'label' => 'Batch: '.$this->importBatch];
        }

        if ($contactMethod !== null) {
            $chips[] = ['key' => 'contactMethod', 'label' => 'Contact: '.$contactMethod->label()];
        }

        if ($this->overdueOnly) {
            $chips[] = ['key' => 'overdueOnly', 'label' => 'Overdue only'];
        }

        if ($this->newThisWeek) {
            $chips[] = ['key' => 'newThisWeek', 'label' => 'New this week'];
        }

        return $chips;
    }

    /** Active filters behind the "More filters" toggle; the panel starts open when this is above zero. */
    public function moreFiltersActiveCount(): int
    {
        return count(array_filter(
            self::MORE_FILTER_PROPERTIES,
            fn (string $property): bool => $property === 'overdueOnly' ? $this->overdueOnly : $this->{$property} !== 'all',
        ));
    }

    /** Active filters behind the phone "Filters (N)" toggle: everything except search. */
    public function panelFiltersActiveCount(): int
    {
        return $this->moreFiltersActiveCount()
            + ($this->status !== 'all' ? 1 : 0)
            + ($this->source !== 'all' ? 1 : 0);
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== ''
            || $this->status !== 'all'
            || $this->source !== 'all'
            || $this->overdueOnly
            || $this->newThisWeek
            || $this->type !== 'all'
            || $this->region !== 'all'
            || $this->importBatch !== 'all'
            || $this->contactMethod !== 'all';
    }

    /* ── Selection and bulk actions ─────────────────────────────────── */

    public function updatedSelectedIds(): void
    {
        $this->selectedIds = TherapistLeadBulkActionData::cleanIds($this->selectedIds);
        $pageIds = $this->currentPageIds();
        $this->selectPage = $pageIds !== [] && array_diff($pageIds, $this->selectedIds) === [];
    }

    public function updatedSelectPage(mixed $value): void
    {
        $pageIds = $this->currentPageIds();
        $current = TherapistLeadBulkActionData::cleanIds($this->selectedIds);

        $this->selectedIds = (bool) $value
            ? TherapistLeadBulkActionData::cleanIds([...$current, ...$pageIds])
            : array_values(array_diff($current, $pageIds));
        $this->selectPage = (bool) $value && $pageIds !== [];
    }

    public function clearSelection(): void
    {
        $this->selectedIds = [];
        $this->selectPage = false;
        $this->bulkStatus = '';
        $this->bulkFollowUpDate = '';
        $this->resetErrorBag(['bulkStatus', 'bulkFollowUpDate']);
    }

    public function applyBulkStatus(): void
    {
        $this->authorize('updateAny', TherapistLead::class);

        $status = TherapistLeadStatus::tryFrom($this->bulkStatus);

        if ($status === null) {
            $this->addError('bulkStatus', 'Choose a status to apply.');

            return;
        }

        $this->runBulkUpdate($status, false, null);
    }

    public function applyBulkFollowUp(): void
    {
        $this->authorize('updateAny', TherapistLead::class);

        if (trim($this->bulkFollowUpDate) === '') {
            $this->addError('bulkFollowUpDate', 'Choose a follow-up date, or use Clear date.');

            return;
        }

        $this->runBulkUpdate(null, true, $this->bulkFollowUpDate);
    }

    public function clearBulkFollowUp(): void
    {
        $this->authorize('updateAny', TherapistLead::class);

        $this->runBulkUpdate(null, true, null);
    }

    public function exportSelected(): ?StreamedResponse
    {
        $this->authorize('viewAny', TherapistLead::class);

        try {
            $binary = app(ExportTherapistLeadsAction::class)->execute(TherapistLeadBulkActionData::fromIds($this->selectedIds, $this->actorId()));
        } catch (InvalidTherapistLeadDataException $exception) {
            $this->notifyDanger('Could not export leads', $exception->getMessage());

            return null;
        }

        $this->clearSelection();

        return ExportResponse::stream($binary);
    }

    public function bulkDeleteSelected(): void
    {
        $this->authorize('deleteAny', TherapistLead::class);

        try {
            $deleted = app(BulkDeleteTherapistLeadsAction::class)->execute(TherapistLeadBulkActionData::fromIds($this->selectedIds, $this->actorId()));
        } catch (InvalidTherapistLeadDataException $exception) {
            $this->notifyDanger('Could not delete leads', $exception->getMessage());
            $this->dispatch('close-bulk-delete-modal');

            return;
        }

        $this->afterListChanged(resetPage: true);
        $this->dispatch('close-bulk-delete-modal');

        Notification::make()
            ->title($deleted.' '.Str::plural('lead', $deleted).' deleted')
            ->success()
            ->send();
    }

    /* ── Inline row edits ───────────────────────────────────────────── */

    public function updateLeadStatus(int $leadId, string $status): void
    {
        $lead = $this->findLeadOrNotify($leadId);

        if ($lead === null) {
            return;
        }

        $this->authorize('update', $lead);

        $newStatus = TherapistLeadStatus::tryFrom($status);

        if ($newStatus === null) {
            $this->notifyDanger('Could not update status', 'Please select a valid status.');

            return;
        }

        try {
            app(UpdateTherapistLeadStatusAction::class)->execute($leadId, $newStatus);
        } catch (ModelNotFoundException) {
            $this->notifyLeadNotFound();

            return;
        }

        $this->afterListChanged(resetPage: false);

        Notification::make()
            ->title('Status updated')
            ->success()
            ->send();
    }

    public function updateLeadFollowUp(int $leadId, ?string $followUpDate = null): void
    {
        $lead = $this->findLeadOrNotify($leadId);

        if ($lead === null) {
            return;
        }

        $this->authorize('update', $lead);

        try {
            app(UpdateTherapistLeadFollowUpAction::class)->execute($leadId, $followUpDate);
        } catch (ModelNotFoundException) {
            $this->notifyLeadNotFound();

            return;
        } catch (InvalidTherapistLeadDataException $exception) {
            $this->notifyDanger('Could not update follow-up date', $exception->getMessage());

            return;
        }

        $this->afterListChanged(resetPage: false);

        Notification::make()
            ->title('Follow-up date updated')
            ->success()
            ->send();
    }

    /* ── Import ─────────────────────────────────────────────────────── */

    public function updatedImportFile(): void
    {
        $this->previewImport();
    }

    public function previewImport(): void
    {
        $this->authorize('create', TherapistLead::class);

        $this->importPreview = null;
        $this->importResult = null;
        $this->importError = null;

        $file = $this->validatedImportFile();

        if ($file === null) {
            return;
        }

        try {
            $preview = app(ITherapistLeadImportService::class)->preview((string) $file->getRealPath(), $file->getClientOriginalName());
        } catch (TherapistLeadImportException $exception) {
            $this->importError = $exception->getMessage();

            return;
        }

        $this->importPreview = $this->presentPreview($preview);
    }

    public function confirmImport(): void
    {
        $this->authorize('create', TherapistLead::class);

        $this->importError = null;
        $file = $this->validatedImportFile();

        if ($file === null) {
            $this->importPreview = null;

            return;
        }

        try {
            $result = app(ImportTherapistLeadsAction::class)->execute(new TherapistLeadImportData(
                (string) $file->getRealPath(),
                $file->getClientOriginalName(),
                $this->actorId(),
            ));
        } catch (TherapistLeadImportException $exception) {
            $this->importError = $exception->getMessage();
            $this->importPreview = null;

            return;
        }

        $this->discardImportFile();
        $this->importPreview = null;
        $this->importResult = [
            'file' => $result->fileName,
            'batch' => $result->batch,
            ...$result->counts(),
        ];

        unset($this->regionOptions, $this->importBatchOptions);
        $this->afterListChanged(resetPage: true);

        Notification::make()
            ->title('Leads imported')
            ->body($result->created.' '.Str::plural('lead', $result->created).' added.')
            ->success()
            ->send();
    }

    public function resetImport(): void
    {
        $this->discardImportFile();
        $this->importPreview = null;
        $this->importResult = null;
        $this->importError = null;
        $this->resetErrorBag('importFile');
    }

    /* ── Create, edit, delete ───────────────────────────────────────── */

    public function resetCreateForm(): void
    {
        $this->resetValidation();
        $this->createData = $this->defaultFormData();
    }

    public function resetEditForm(): void
    {
        $this->resetValidation();
        $this->editingLeadId = null;
        $this->editData = $this->defaultFormData();
    }

    public function createLead(): void
    {
        $this->authorize('create', TherapistLead::class);

        try {
            $this->validate(TherapistLeadRules::forForm('createData'), TherapistLeadRules::messages('createData'));
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        try {
            $this->createTherapistLeadAction->execute(CreateTherapistLeadData::fromArray($this->createData));
        } catch (DuplicateTherapistLeadPhoneException|DuplicateTherapistLeadInstagramException|DuplicateTherapistLeadEmailException|InvalidTherapistLeadDataException $exception) {
            $this->addError('createData.'.$this->fieldForException($exception), $exception->getMessage());
            $this->notifyDanger('Could not create lead', $exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            $this->notifyDanger('Could not create lead', 'An unexpected error occurred while creating the lead. Please try again.');

            throw $throwable;
        }

        $this->resetCreateForm();
        unset($this->regionOptions);
        $this->afterListChanged(resetPage: true);

        Notification::make()
            ->title('Lead created')
            ->success()
            ->send();

        $this->dispatch('close-create-lead-modal');
    }

    public function updateLead(): void
    {
        if ($this->editingLeadId === null || $this->editingLeadId <= 0) {
            return;
        }

        $lead = $this->therapistLeadRepository->find($this->editingLeadId);

        if ($lead === null) {
            $this->notifyLeadNotFound();
            $this->resetEditForm();
            $this->dispatch('close-edit-lead-modal');

            return;
        }

        $this->authorize('update', $lead);

        try {
            $this->validate(TherapistLeadRules::forForm('editData'), TherapistLeadRules::messages('editData'));
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);
            $this->setErrorBag($exception->validator->errors());
            $this->dispatchEditErrors();

            return;
        }

        try {
            $this->updateTherapistLeadAction->execute(UpdateTherapistLeadData::fromArray([
                ...$this->editData,
                'lead_id' => $this->editingLeadId,
            ]));
        } catch (ModelNotFoundException) {
            $this->notifyLeadNotFound();
            $this->resetEditForm();
            $this->dispatch('close-edit-lead-modal');

            return;
        } catch (DuplicateTherapistLeadPhoneException|DuplicateTherapistLeadInstagramException|DuplicateTherapistLeadEmailException|InvalidTherapistLeadDataException $exception) {
            $this->addError('editData.'.$this->fieldForException($exception), $exception->getMessage());
            $this->dispatchEditErrors();
            $this->notifyDanger('Could not update lead', $exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            $this->notifyDanger('Could not update lead', 'An unexpected error occurred while updating the lead. Please try again.');

            throw $throwable;
        }

        $this->resetEditForm();
        unset($this->regionOptions);
        $this->afterListChanged(resetPage: false);

        Notification::make()
            ->title('Lead updated')
            ->success()
            ->send();

        $this->dispatch('close-edit-lead-modal');
    }

    /**
     * @param  array<string, mixed>  $clientEditData
     */
    public function submitEditLeadFromClient(int $id, array $clientEditData): void
    {
        if ($id <= 0) {
            return;
        }

        $data = $this->defaultFormData();

        foreach (array_keys($data) as $key) {
            $value = $clientEditData[$key] ?? '';
            $data[$key] = is_scalar($value) ? trim((string) $value) : '';
        }

        $this->resetValidation();
        $this->editingLeadId = $id;
        $this->editData = $data;

        $this->updateLead();
    }

    public function confirmDeleteLead(int $leadId): void
    {
        $lead = $this->findLeadOrNotify($leadId);

        if ($lead === null) {
            $this->dispatch('close-delete-lead-modal');

            return;
        }

        $this->authorize('delete', $lead);

        try {
            app(DeleteTherapistLeadAction::class)->execute($leadId, $this->actorId());
        } catch (ModelNotFoundException) {
            $this->notifyLeadNotFound();
            $this->dispatch('close-delete-lead-modal');

            return;
        } catch (Throwable $throwable) {
            $this->notifyDanger('Could not delete lead', 'An unexpected error occurred. Please try again.');

            throw $throwable;
        }

        $this->afterListChanged(resetPage: true);

        Notification::make()
            ->title('Lead deleted')
            ->success()
            ->send();

        $this->dispatch('close-delete-lead-modal');
    }

    /* ── Internals ──────────────────────────────────────────────────── */

    private function buildFilterDto(): TherapistLeadFilterData
    {
        return TherapistLeadFilterData::fromArray([
            'search' => $this->search,
            'status' => $this->status,
            'source' => $this->source,
            'overdue_only' => $this->overdueOnly,
            'new_this_week' => $this->newThisWeek,
            'type' => $this->type,
            'region' => $this->region,
            'import_batch' => $this->importBatch,
            'contact_method' => $this->contactMethod,
            'sort' => $this->sort,
            'direction' => $this->direction,
            'per_page' => $this->perPage,
        ]);
    }

    private function normalizeFilters(): void
    {
        $this->search = Str::limit(trim($this->search), self::FILTER_TEXT_MAX, '');
        $this->status = TherapistLeadStatus::tryFrom($this->status) !== null ? $this->status : 'all';
        $this->source = TherapistLeadSource::tryFrom($this->source) !== null ? $this->source : 'all';
        $this->type = TherapistLeadType::tryFrom($this->type) !== null ? $this->type : 'all';
        $this->contactMethod = TherapistLeadContactMethod::tryFrom($this->contactMethod) !== null ? $this->contactMethod : 'all';
        $this->region = $this->normalizeFilterText($this->region);
        $this->importBatch = $this->normalizeFilterText($this->importBatch);
    }

    private function normalizeFilterText(string $value): string
    {
        $value = trim($value);

        return $value === '' || mb_strlen($value) > self::FILTER_TEXT_MAX ? 'all' : $value;
    }

    private function normalizeSort(): void
    {
        if (TherapistLeadSortColumn::tryFrom($this->sort) === null) {
            $this->sort = '';
        }

        if ($this->direction !== TherapistLeadFilterData::DIRECTION_DESC) {
            $this->direction = TherapistLeadFilterData::DIRECTION_ASC;
        }
    }

    private function resetListState(): void
    {
        $this->resetPage(ITherapistLeadRepository::PAGE_NAME);
        $this->clearSelection();
    }

    /** Drops cached list data after a write so the table and the cards re-query. */
    private function afterListChanged(bool $resetPage): void
    {
        unset($this->leads, $this->stats);
        $this->clearSelection();

        if ($resetPage) {
            $this->resetPage(ITherapistLeadRepository::PAGE_NAME);
        }
    }

    /**
     * @return list<int>
     */
    private function currentPageIds(): array
    {
        return $this->leads->getCollection()
            ->map(static fn (TherapistLead $lead): int => (int) $lead->id)
            ->values()
            ->all();
    }

    private function runBulkUpdate(?TherapistLeadStatus $status, bool $changeFollowUp, ?string $followUpDate): void
    {
        try {
            $count = app(BulkUpdateTherapistLeadsAction::class)->execute(TherapistLeadBulkUpdateData::make(
                $this->selectedIds,
                $status,
                $changeFollowUp,
                $followUpDate,
                $this->actorId(),
            ));
        } catch (InvalidTherapistLeadDataException $exception) {
            $this->notifyDanger('Could not update leads', $exception->getMessage());

            return;
        }

        $this->afterListChanged(resetPage: false);

        Notification::make()
            ->title($count.' '.Str::plural('lead', $count).' updated')
            ->success()
            ->send();
    }

    private function validatedImportFile(): ?TemporaryUploadedFile
    {
        $maxKb = max(1, (int) config('therapist_leads.import.max_file_kb', 5120));

        $this->validate([
            'importFile' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:'.$maxKb],
        ], [
            'importFile.required' => 'Choose an .xlsx file to import.',
            'importFile.file' => 'Choose an .xlsx file to import.',
            'importFile.mimes' => 'The file must be an .xlsx workbook.',
            'importFile.extensions' => 'The file must be an .xlsx workbook.',
            'importFile.max' => sprintf('The file is larger than %d KB.', $maxKb),
        ]);

        return $this->importFile instanceof TemporaryUploadedFile ? $this->importFile : null;
    }

    private function discardImportFile(): void
    {
        if ($this->importFile instanceof TemporaryUploadedFile) {
            try {
                $this->importFile->delete();
            } catch (Throwable) {
                // Livewire prunes leftover temporary uploads on its own schedule.
            }
        }

        $this->importFile = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentPreview(TherapistLeadImportPreviewData $preview): array
    {
        $limit = max(1, (int) config('therapist_leads.import.preview_list_limit', 50));

        $warnings = [];

        foreach ($preview->new as $row) {
            if ($row->warnings !== []) {
                $warnings[] = [
                    'row' => $row->rowNumber,
                    'name' => (string) $row->name,
                    'warnings' => array_values(array_map('strval', $row->warnings)),
                ];
            }
        }

        return [
            'file' => $preview->fileName,
            'batch' => $preview->batch,
            'counts' => $preview->counts(),
            'limit' => $limit,
            'warning_count' => count($warnings),
            'new' => array_map(
                fn (TherapistLeadImportRowData $row): array => $this->presentRow($row),
                array_slice($preview->new, 0, $limit),
            ),
            'duplicates' => array_map(
                fn (TherapistLeadImportDuplicateData $duplicate): array => [
                    ...$this->presentRow($duplicate->row),
                    'reason' => $duplicate->reason,
                ],
                array_slice($preview->duplicates, 0, $limit),
            ),
            'already_therapist' => array_map(
                fn (TherapistLeadImportRowData $row): array => $this->presentRow($row),
                array_slice($preview->alreadyTherapist, 0, $limit),
            ),
            'invalid' => array_map(
                fn (TherapistLeadImportRowData $row): array => [
                    ...$this->presentRow($row),
                    'reason' => (string) $row->invalidReason,
                ],
                array_slice($preview->invalid, 0, $limit),
            ),
            'warnings' => array_slice($warnings, 0, $limit),
        ];
    }

    /**
     * @return array{row: int, name: string, contact: string}
     */
    private function presentRow(TherapistLeadImportRowData $row): array
    {
        $contact = $row->phone ?? ($row->instagramHandle !== null ? '@'.$row->instagramHandle : ($row->email ?? ''));

        return [
            'row' => $row->rowNumber,
            'name' => (string) $row->name,
            'contact' => $contact,
        ];
    }

    private function fieldForException(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof DuplicateTherapistLeadInstagramException => 'instagram_handle',
            $exception instanceof DuplicateTherapistLeadEmailException => 'email',
            $exception->getMessage() === TherapistLeadContactResolver::MESSAGE_INSTAGRAM_INVALID => 'instagram_handle',
            $exception->getMessage() === TherapistLeadContactResolver::MESSAGE_EMAIL_INVALID => 'email',
            $exception->getMessage() === TherapistLeadContactResolver::MESSAGE_WEBSITE_INVALID => 'website',
            default => 'phone',
        };
    }

    private function dispatchEditErrors(): void
    {
        $errors = [];

        foreach ($this->getErrorBag()->messages() as $key => $messages) {
            if (str_starts_with($key, 'editData.') && $messages !== []) {
                $errors[Str::after($key, 'editData.')] = (string) $messages[0];
            }
        }

        $this->dispatch('lead-edit-errors', errors: $errors);
    }

    private function findLeadOrNotify(int $leadId): ?TherapistLead
    {
        $lead = $leadId > 0 ? $this->therapistLeadRepository->find($leadId) : null;

        if ($lead === null) {
            $this->notifyLeadNotFound();
        }

        return $lead;
    }

    private function actorId(): ?int
    {
        $id = Auth::id();

        return $id === null ? null : (int) $id;
    }

    /**
     * @return array<string, string>
     */
    private function defaultFormData(): array
    {
        return [
            'name' => '',
            'phone' => '',
            'instagram_handle' => '',
            'email' => '',
            'status' => TherapistLeadStatus::NotContacted->value,
            'source' => '',
            'type' => '',
            'city' => '',
            'region' => '',
            'website' => '',
            'followers' => '',
            'found_at' => '',
            'follow_up_date' => '',
            'notes' => '',
        ];
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        $this->notifyDanger(
            'Please fix the highlighted fields',
            $exception->validator->errors()->first() ?: 'Check the form and try again.',
        );
    }

    private function notifyDanger(string $title, string $body): void
    {
        Notification::make()
            ->title($title)
            ->body($body)
            ->danger()
            ->send();
    }

    private function notifyLeadNotFound(): void
    {
        $this->notifyDanger('Lead not found', 'That lead is no longer available.');
    }
}
