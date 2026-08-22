<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Contact\Actions\DeleteContactSubmissionAction;
use App\Domains\Contact\DTOs\ContactSubmissionFilterData;
use App\Domains\Contact\DTOs\DeleteContactSubmissionDTO;
use App\Domains\Contact\Enums\ContactEnquiryType;
use App\Domains\Contact\Services\Contracts\IContactSubmissionAdminService;
use App\Filament\Concerns\ValidatesCustomDateRangeApply;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;
use UnitEnum;

final class ContactSubmissions extends Page
{
    use ValidatesCustomDateRangeApply;
    use WithPagination;

    private const int PER_PAGE = 10;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Contact Submissions';

    protected static ?string $title = 'Contact Submissions';

    protected static ?int $navigationSort = 32;

    protected string $view = 'filament.admin.pages.contact-submissions';

    public string $search = '';

    public string $datePreset = 'all';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $appliedDateFrom = '';

    public string $appliedDateTo = '';

    public string $enquiryType = 'all';

    public bool $showDetailsModal = false;

    /** @var array<string, mixed> */
    #[Locked]
    public array $viewingSubmission = [];

    private IContactSubmissionAdminService $contactSubmissionService;

    private DeleteContactSubmissionAction $deleteContactSubmissionAction;

    public function boot(
        IContactSubmissionAdminService $contactSubmissionService,
        DeleteContactSubmissionAction $deleteContactSubmissionAction,
    ): void
    {
        $this->contactSubmissionService = $contactSubmissionService;
        $this->deleteContactSubmissionAction = $deleteContactSubmissionAction;
    }

    public function updatedSearch(string $value): void
    {
        $this->search = trim($value);
        $this->resetPage('contactSubmissionsPage');
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage('contactSubmissionsPage');
    }

    public function updatedEnquiryType(string $value): void
    {
        $this->enquiryType = ContactEnquiryType::tryFrom($value) !== null ? $value : 'all';
        $this->resetPage('contactSubmissionsPage');
    }

    public function updatedDatePreset(string $value): void
    {
        if ($value === 'custom') {
            return;
        }

        $this->setDatePreset($value);
    }

    public function setDatePreset(string $preset): void
    {
        if (! in_array($preset, ['all', 'last_7', 'last_30', 'last_90'], true)) {
            return;
        }

        $this->datePreset = $preset;
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->appliedDateFrom = '';
        $this->appliedDateTo = '';
        $this->resetPage('contactSubmissionsPage');
    }

    public function applyFilters(): void
    {
        $this->applyCustomDateRangeOrNotify(function (): void {
            $this->datePreset = 'custom';
            $this->appliedDateFrom = $this->dateFrom;
            $this->appliedDateTo = $this->dateTo;
            $this->resetPage('contactSubmissionsPage');
        });
    }

    public function clearDateRange(): void
    {
        $this->setDatePreset('all');
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->enquiryType = 'all';
        $this->datePreset = 'all';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->appliedDateFrom = '';
        $this->appliedDateTo = '';
        $this->resetPage('contactSubmissionsPage');
    }

    public function hasActiveFilters(): bool
    {
        return trim($this->search) !== ''
            || $this->enquiryType !== 'all'
            || $this->hasActiveDateFilter();
    }

    public function hasActiveDateFilter(): bool
    {
        if ($this->datePreset === 'all') {
            return false;
        }

        if ($this->datePreset === 'custom') {
            return $this->appliedDateFrom !== '' && $this->appliedDateTo !== '';
        }

        return true;
    }

    public function viewDetails(int $submissionId): void
    {
        $submission = $this->contactSubmissionService->find($submissionId);

        abort_if($submission === null, 404);

        $this->authorize('view', $submission);

        $this->contactSubmissionService->markAsViewed($submission);
        $this->dispatch('refresh-sidebar');

        $this->viewingSubmission = $this->contactSubmissionService->findPresented($submissionId) ?? [];
        $this->showDetailsModal = true;
    }

    public function deleteSubmission(): void
    {
        $submissionId = (int) ($this->viewingSubmission['id'] ?? 0);

        abort_if($submissionId <= 0, 404);

        $submission = $this->contactSubmissionService->find($submissionId);

        abort_if($submission === null, 404);

        $this->authorize('delete', $submission);

        $this->deleteContactSubmissionAction->execute(new DeleteContactSubmissionDTO($submissionId));

        $this->closeDetails();

        Notification::make()
            ->title('Contact submission deleted')
            ->success()
            ->send();
    }

    public function closeDetails(): void
    {
        $this->showDetailsModal = false;
        $this->viewingSubmission = [];
    }

    /** @return array<string, string> */
    public function getEnquiryTypeOptionsProperty(): array
    {
        return ContactEnquiryType::options();
    }

    public function getExportUrlProperty(): string
    {
        return route('filament.admin.exports.contact-submissions', array_filter([
            'search' => trim($this->search) !== '' ? trim($this->search) : null,
            'date_preset' => $this->datePreset !== 'all' ? $this->datePreset : null,
            'date_from' => $this->datePreset === 'custom' ? $this->appliedDateFrom : null,
            'date_to' => $this->datePreset === 'custom' ? $this->appliedDateTo : null,
            'enquiry_type' => ContactEnquiryType::tryFrom($this->enquiryType)?->value,
        ]));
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
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $filters = $this->currentFilter();
        $submissions = $this->contactSubmissionService->paginate(
            $filters,
            self::PER_PAGE,
            $this->getPage('contactSubmissionsPage'),
        );

        if ($submissions->isEmpty() && $submissions->total() > 0 && $this->getPage('contactSubmissionsPage') > 1) {
            $this->resetPage('contactSubmissionsPage');
            $submissions = $this->contactSubmissionService->paginate(
                $filters,
                self::PER_PAGE,
                $this->getPage('contactSubmissionsPage'),
            );
        }

        return [
            'submissions' => $submissions,
        ];
    }

    private function currentFilter(): ContactSubmissionFilterData
    {
        return $this->contactSubmissionService->buildFilter(
            search: $this->search,
            datePreset: $this->datePreset,
            dateFrom: $this->appliedDateFrom,
            dateTo: $this->appliedDateTo,
            enquiryType: $this->enquiryType,
        );
    }
}
