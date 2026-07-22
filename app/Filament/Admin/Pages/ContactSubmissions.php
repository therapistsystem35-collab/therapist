<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Contact\DTOs\ContactSubmissionFilterData;
use App\Domains\Contact\Services\Contracts\IContactSubmissionAdminService;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\WithPagination;
use UnitEnum;

final class ContactSubmissions extends Page
{
    use WithPagination;

    private const int PER_PAGE = 10;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Contact Submissions';

    protected static ?string $title = 'Contact Submissions';

    protected static ?int $navigationSort = 32;

    protected string $view = 'filament.admin.pages.contact-submissions';

    public string $search = '';

    private IContactSubmissionAdminService $contactSubmissionService;

    public function boot(IContactSubmissionAdminService $contactSubmissionService): void
    {
        $this->contactSubmissionService = $contactSubmissionService;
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
        $search = trim($this->search);
        $submissions = $this->contactSubmissionService->paginate(
            new ContactSubmissionFilterData($search !== '' ? $search : null),
            self::PER_PAGE,
            $this->getPage('contactSubmissionsPage'),
        );

        if ($submissions->isEmpty() && $submissions->total() > 0 && $this->getPage('contactSubmissionsPage') > 1) {
            $this->resetPage('contactSubmissionsPage');
            $submissions = $this->contactSubmissionService->paginate(
                new ContactSubmissionFilterData($search !== '' ? $search : null),
                self::PER_PAGE,
                $this->getPage('contactSubmissionsPage'),
            );
        }

        return [
            'submissions' => $submissions,
        ];
    }
}
