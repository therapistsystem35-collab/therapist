<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\System_Loggings\Interface\Repositories\ISystemErrorRepository;
use App\Domains\System_Loggings\Models\SystemError;
use App\Domains\Users\Presenters\UserNamePresenter;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Livewire\WithPagination;
use UnitEnum;

final class SystemErrors extends Page
{
    use WithPagination;

    private const int PER_PAGE = 20;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Errors';

    protected static ?string $title = 'System Errors';

    protected static ?int $navigationSort = 31;

    protected string $view = 'filament.admin.pages.system-errors';

    private ISystemErrorRepository $systemErrorRepository;

    public function boot(ISystemErrorRepository $systemErrorRepository): void
    {
        $this->systemErrorRepository = $systemErrorRepository;
    }

    public function mount(): void
    {
        $this->authorize('viewAny', SystemError::class);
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
        $errors = $this->systemErrorRepository->paginate(
            page: $this->getPage('systemErrorsPage'),
            perPage: self::PER_PAGE,
        );

        if ($errors->isEmpty() && $errors->total() > 0 && $this->getPage('systemErrorsPage') > 1) {
            $this->resetPage('systemErrorsPage');
            $errors = $this->systemErrorRepository->paginate(
                page: $this->getPage('systemErrorsPage'),
                perPage: self::PER_PAGE,
            );
        }

        $errors->setPageName('systemErrorsPage');

        $presented = $errors->getCollection()->map(
            fn (SystemError $error): array => $this->present($error),
        );
        $errors->setCollection($presented);

        return [
            'errors' => $errors,
        ];
    }

    /**
     * @return array{
     *     id: int,
     *     datetime_full: string,
     *     url: string,
     *     user: string,
     *     message_stack_trace: string,
     *     preview: string
     * }
     */
    private function present(SystemError $error): array
    {
        $userLabel = 'System';
        if ($error->user !== null) {
            $name = trim(UserNamePresenter::format($error->user));
            $userLabel = $name !== '' ? $name : (string) $error->user->email;
        }

        $trace = (string) $error->message_stack_trace;

        return [
            'id' => (int) $error->id,
            'datetime_full' => $error->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s') ?? '—',
            'url' => (string) ($error->url ?? '—'),
            'user' => $userLabel,
            'message_stack_trace' => $trace,
            'preview' => Str::limit(preg_replace('/\s+/', ' ', $trace) ?? $trace, 120),
        ];
    }
}
