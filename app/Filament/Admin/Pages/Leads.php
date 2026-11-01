<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\PublicIntake\TherapistLeads\Actions\CreateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Repositories\TherapistLeadRepository;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\AdminUserFieldGuard;
use App\Http\Controllers\Spa\SpaController;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\WithPagination;
use Throwable;
use UnitEnum;

final class Leads extends Page
{
    use WithPagination;

    private const int PER_PAGE = 10;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-phone-arrow-up-right';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Leads';

    protected static ?string $slug = 'leads';

    protected string $view = 'filament.admin.pages.leads';

    protected static ?string $title = 'Leads';

    protected static ?int $navigationSort = 12;

    /** Applied filters — used in the list query. */
    public string $search = '';

    public string $status = 'all';

    public string $source = 'all';

    public bool $overdueOnly = false;

    /** Draft filters — bound to the toolbar. */
    public string $draftSearch = '';

    public string $draftStatus = 'all';

    public string $draftSource = 'all';

    public bool $draftOverdueOnly = false;

    /**
     * @var array{
     *     name: string,
     *     phone: string,
     *     status: string,
     *     source: string,
     *     follow_up_date: string,
     *     notes: string
     * }
     */
    public array $createData = [
        'name' => '',
        'phone' => '',
        'status' => 'not_contacted',
        'source' => '',
        'follow_up_date' => '',
        'notes' => '',
    ];

    public ?int $editingLeadId = null;

    /**
     * @var array{
     *     name: string,
     *     phone: string,
     *     status: string,
     *     source: string,
     *     follow_up_date: string,
     *     notes: string
     * }
     */
    public array $editData = [
        'name' => '',
        'phone' => '',
        'status' => 'not_contacted',
        'source' => '',
        'follow_up_date' => '',
        'notes' => '',
    ];

    protected CreateTherapistLeadAction $createTherapistLeadAction;

    protected UpdateTherapistLeadAction $updateTherapistLeadAction;

    protected TherapistLeadRepository $therapistLeadRepository;

    public function boot(
        CreateTherapistLeadAction $createTherapistLeadAction,
        UpdateTherapistLeadAction $updateTherapistLeadAction,
        TherapistLeadRepository $therapistLeadRepository,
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

        if (
            config('theralink.react_preview')
            && SpaController::previewAllowsUser(request())
            && request()->is('admin-dashboard', 'admin-dashboard/*')
        ) {
            $this->redirect('/next/admin-dashboard/leads', navigate: false);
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

    /**
     * @return LengthAwarePaginator<int, TherapistLead>
     */
    public function getLeadsProperty(): LengthAwarePaginator
    {
        return $this->therapistLeadRepository->paginate(
            $this->buildFilterDto(),
            self::PER_PAGE,
            $this->getPage('leadsPage'),
        );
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

    public function applyFilters(): void
    {
        $this->search = trim($this->draftSearch);
        $this->status = $this->normalizeStatusFilter($this->draftStatus);
        $this->source = $this->normalizeSourceFilter($this->draftSource);
        $this->overdueOnly = $this->draftOverdueOnly;
        $this->resetPage('leadsPage');
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status = 'all';
        $this->source = 'all';
        $this->overdueOnly = false;
        $this->draftSearch = '';
        $this->draftStatus = 'all';
        $this->draftSource = 'all';
        $this->draftOverdueOnly = false;
        $this->resetPage('leadsPage');
    }

    public function hasActiveFilters(): bool
    {
        return $this->search !== ''
            || $this->status !== 'all'
            || $this->source !== 'all'
            || $this->overdueOnly;
    }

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

    public function updated(string $propertyName, mixed $value = null): void
    {
        if (str_starts_with($propertyName, 'createData.')) {
            $this->validateOnly($propertyName, $this->createRules(), $this->messages());
        }

        if (str_starts_with($propertyName, 'editData.')) {
            $this->validateOnly($propertyName, $this->editRules(), $this->messages());
        }
    }

    public function createLead(): void
    {
        $this->authorize('create', TherapistLead::class);

        try {
            $this->validate($this->createRules(), $this->messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
        }

        try {
            $this->createTherapistLeadAction->execute(CreateTherapistLeadData::fromArray($this->createData));
        } catch (DuplicateTherapistLeadPhoneException $exception) {
            $this->addError('createData.phone', $exception->getMessage());
            $this->notifyCreateFailed($exception->getMessage());

            return;
        } catch (InvalidTherapistLeadDataException $exception) {
            $this->addError('createData.phone', $exception->getMessage());
            $this->notifyCreateFailed($exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            $this->notifyCreateFailed('An unexpected error occurred while creating the lead. Please try again.');

            throw $throwable;
        }

        $this->resetCreateForm();
        $this->resetPage('leadsPage');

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
            $this->validate($this->editRules(), $this->messages());
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure($exception);

            throw $exception;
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
        } catch (DuplicateTherapistLeadPhoneException $exception) {
            $this->addError('editData.phone', $exception->getMessage());
            $this->notifyUpdateFailed($exception->getMessage());

            return;
        } catch (InvalidTherapistLeadDataException $exception) {
            $this->addError('editData.phone', $exception->getMessage());
            $this->notifyUpdateFailed($exception->getMessage());

            return;
        } catch (Throwable $throwable) {
            $this->notifyUpdateFailed('An unexpected error occurred while updating the lead. Please try again.');

            throw $throwable;
        }

        $this->resetEditForm();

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

        $this->editingLeadId = $id;
        $this->editData = array_merge($this->defaultFormData(), $clientEditData);

        $this->updateLead();
    }

    public function confirmDeleteLead(int $leadId): void
    {
        if ($leadId <= 0) {
            return;
        }

        $lead = $this->therapistLeadRepository->find($leadId);

        if ($lead === null) {
            $this->notifyLeadNotFound();

            return;
        }

        $this->authorize('delete', $lead);

        try {
            if (! $this->therapistLeadRepository->delete($leadId)) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Therapist lead not found.');
            }
        } catch (ModelNotFoundException) {
            $this->notifyLeadNotFound();
            $this->dispatch('close-delete-lead-modal');

            return;
        } catch (Throwable $throwable) {
            Notification::make()
                ->title('Could not delete lead')
                ->body('An unexpected error occurred. Please try again.')
                ->danger()
                ->send();

            throw $throwable;
        }

        $this->resetPage('leadsPage');

        Notification::make()
            ->title('Lead deleted')
            ->success()
            ->send();

        $this->dispatch('close-delete-lead-modal');
    }

    private function buildFilterDto(): TherapistLeadFilterData
    {
        $search = trim($this->search);

        return new TherapistLeadFilterData(
            search: $search !== '' ? $search : null,
            status: $this->status !== 'all'
                ? TherapistLeadStatus::tryFrom($this->status)
                : null,
            source: $this->source !== 'all'
                ? TherapistLeadSource::tryFrom($this->source)
                : null,
            overdueOnly: $this->overdueOnly,
        );
    }

    private function normalizeStatusFilter(string $value): string
    {
        return TherapistLeadStatus::tryFrom($value) !== null ? $value : 'all';
    }

    private function normalizeSourceFilter(string $value): string
    {
        return TherapistLeadSource::tryFrom($value) !== null ? $value : 'all';
    }

    /**
     * @return array{
     *     name: string,
     *     phone: string,
     *     status: string,
     *     source: string,
     *     follow_up_date: string,
     *     notes: string
     * }
     */
    private function defaultFormData(): array
    {
        return [
            'name' => '',
            'phone' => '',
            'status' => TherapistLeadStatus::NotContacted->value,
            'source' => '',
            'follow_up_date' => '',
            'notes' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function createRules(): array
    {
        return [
            'createData.name' => ['required', 'string', 'min:1', 'max:255'],
            'createData.phone' => ['required', 'string', 'regex:'.AdminUserFieldGuard::E164_PATTERN],
            'createData.status' => ['required', 'string', Rule::in(TherapistLeadStatus::values())],
            'createData.source' => ['nullable', 'string', Rule::in(TherapistLeadSource::values())],
            'createData.follow_up_date' => ['nullable', 'date'],
            'createData.notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function editRules(): array
    {
        return [
            'editData.name' => ['required', 'string', 'min:1', 'max:255'],
            'editData.phone' => ['required', 'string', 'regex:'.AdminUserFieldGuard::E164_PATTERN],
            'editData.status' => ['required', 'string', Rule::in(TherapistLeadStatus::values())],
            'editData.source' => ['nullable', 'string', Rule::in(TherapistLeadSource::values())],
            'editData.follow_up_date' => ['nullable', 'date'],
            'editData.notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'createData.name.required' => 'Name is required.',
            'createData.phone.required' => 'Phone number is required.',
            'createData.phone.regex' => 'Phone number must be in E.164 format.',
            'createData.status.required' => 'Status is required.',
            'createData.status.in' => 'Please select a valid status.',
            'createData.source.in' => 'Please select a valid source.',
            'editData.name.required' => 'Name is required.',
            'editData.phone.required' => 'Phone number is required.',
            'editData.phone.regex' => 'Phone number must be in E.164 format.',
            'editData.status.required' => 'Status is required.',
            'editData.status.in' => 'Please select a valid status.',
            'editData.source.in' => 'Please select a valid source.',
        ];
    }

    private function notifyValidationFailure(ValidationException $exception): void
    {
        Notification::make()
            ->title('Please fix the highlighted fields')
            ->body($exception->validator->errors()->first() ?: 'Check the form and try again.')
            ->danger()
            ->send();
    }

    private function notifyCreateFailed(string $body): void
    {
        Notification::make()
            ->title('Could not create lead')
            ->body($body)
            ->danger()
            ->send();
    }

    private function notifyUpdateFailed(string $body): void
    {
        Notification::make()
            ->title('Could not update lead')
            ->body($body)
            ->danger()
            ->send();
    }

    private function notifyLeadNotFound(): void
    {
        Notification::make()
            ->title('Lead not found')
            ->body('That lead is no longer available.')
            ->danger()
            ->send();
    }
}
