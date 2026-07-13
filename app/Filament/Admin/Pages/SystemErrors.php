<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\System_Loggings\Interface\Repositories\ISystemErrorRepository;
use App\Domains\System_Loggings\Models\SystemError;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\WithPagination;
use UnitEnum;

class SystemErrors extends Page
{
    use WithPagination;

    public const ERRORS_PER_PAGE = 50;

    public const ERRORS_MAX_PAGES = 500;

    protected static ?string $slug = 'errors';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected string $view = 'filament.admin.pages.errors';

    protected static ?string $navigationLabel = 'Errors';

    protected static ?string $title = 'Errors';

    protected static ?int $navigationSort = 30;

    /** @var array<string, string> */
    protected array $extraBodyAttributes = [
        'class' => 'system-errors-page',
    ];

    public function mount(): void
    {
        $this->authorize('viewAny', SystemError::class);
    }

    public function deleteSystemError(int|string $id): void
    {
        $model = SystemError::query()->find($id);

        if ($model === null) {
            Notification::make()
                ->title('Not found')
                ->body('That error log no longer exists.')
                ->danger()
                ->send();

            return;
        }

        if (! Gate::allows('delete', $model)) {
            Notification::make()
                ->title('Forbidden')
                ->body('You cannot delete this record.')
                ->danger()
                ->send();

            return;
        }

        try {
            $deleted = $this->systemErrorRepository()->deleteById((int) $model->getKey());

            if (! $deleted) {
                Notification::make()
                    ->title('Could not delete')
                    ->body('The record may have already been removed.')
                    ->danger()
                    ->send();

                return;
            }

            Notification::make()
                ->title('Error log deleted')
                ->success()
                ->send();
        } catch (\Throwable $e) {
            report($e);

            Notification::make()
                ->title('Delete failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
        }
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    public function deleteSystemErrors(array $ids): void
    {
        if (! Gate::allows('viewAny', SystemError::class)) {
            Notification::make()
                ->title('Forbidden')
                ->body('You cannot delete error logs.')
                ->danger()
                ->send();

            return;
        }

        $cleanIds = array_values(array_unique(array_filter(array_map(
            static fn ($id): int => (int) $id,
            $ids,
        ), static fn (int $id): bool => $id > 0)));

        if ($cleanIds === []) {
            Notification::make()
                ->title('Nothing selected')
                ->body('Select at least one error log to delete.')
                ->danger()
                ->send();

            return;
        }

        try {
            $deleted = $this->systemErrorRepository()->deleteManyByIds($cleanIds);

            if ($deleted === 0) {
                Notification::make()
                    ->title('Could not delete')
                    ->body('The selected records may have already been removed.')
                    ->danger()
                    ->send();

                return;
            }

            Notification::make()
                ->title($deleted === 1 ? '1 error log deleted' : $deleted.' error logs deleted')
                ->success()
                ->send();
        } catch (\Throwable $e) {
            report($e);

            Notification::make()
                ->title('Delete failed')
                ->body('Something went wrong. Please try again.')
                ->danger()
                ->send();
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
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $paginator = $this->systemErrorRepository()->paginateForAdmin(
            page: $this->getPage(),
            perPage: self::ERRORS_PER_PAGE,
            maxPages: self::ERRORS_MAX_PAGES,
        );

        $errorRows = $paginator->getCollection()
            ->map(fn (SystemError $row): array => $this->formatErrorRow($row))
            ->values()
            ->all();

        /** @var array<string, array<string, mixed>> $errorsById */
        $errorsById = [];
        foreach ($errorRows as $errorRow) {
            $errorsById[(string) $errorRow['id']] = $errorRow;
        }

        return array_merge(parent::getViewData(), [
            'errorsPaginator' => $paginator,
            'errorRows' => $errorRows,
            'errorsById' => $errorsById,
            'insights' => $this->insightsCards(),
        ]);
    }

    private function systemErrorRepository(): ISystemErrorRepository
    {
        return app(ISystemErrorRepository::class);
    }

    /**
     * @return list<array{label: string, value: string, meta: string}>
     */
    private function insightsCards(): array
    {
        $repository = $this->systemErrorRepository();
        $now = Carbon::now();
        $startToday = $now->copy()->startOfDay();
        $weekAgo = $now->copy()->subDays(7)->startOfDay();

        return [
            [
                'label' => 'Total recorded',
                'value' => number_format($repository->countAll()),
                'meta' => 'All rows in system_errors',
            ],
            [
                'label' => 'Errors today',
                'value' => number_format($repository->countCreatedSince($startToday)),
                'meta' => 'Since midnight (app timezone)',
            ],
            [
                'label' => 'Last 7 days',
                'value' => number_format($repository->countCreatedSince($weekAgo)),
                'meta' => 'Rolling window',
            ],
            [
                'label' => 'With signed-in user (7 days)',
                'value' => number_format($repository->countWithUserSince($weekAgo)),
                'meta' => 'Errors where user_id is set',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatErrorRow(SystemError $row): array
    {
        $createdAt = $row->created_at;
        $trace = (string) $row->message_stack_trace;
        $firstLine = Str::before($trace, "\n");
        if ($firstLine === '') {
            $firstLine = '—';
        }

        $url = $row->url !== null && $row->url !== '' ? (string) $row->url : null;
        $userEmail = $row->user !== null ? (string) $row->user->email : null;
        $messagePreview = Str::limit($firstLine, 140);

        $searchHaystack = strtolower(trim(implode(' ', array_filter([
            $createdAt !== null ? $createdAt->format('Y-m-d H:i') : null,
            $url,
            $userEmail,
            $messagePreview,
        ]))));

        return [
            'id' => $row->getKey(),
            'datetime' => $createdAt !== null ? $createdAt->format('Y-m-d H:i') : '—',
            'datetime_full' => $createdAt !== null ? $createdAt->format('Y-m-d H:i:s') : '—',
            'url' => $url,
            'user' => $userEmail,
            'has_user' => $userEmail !== null,
            'message_preview' => $messagePreview,
            'message_stack_trace' => $trace,
            'search_haystack' => $searchHaystack,
        ];
    }
}
