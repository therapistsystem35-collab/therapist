<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\System_Loggings\Interface\Repositories\IAuditLogRepository;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\WithPagination;
use UnitEnum;

class ActivityLogs extends Page
{
    use WithPagination;

    private const LOGS_PER_PAGE = 50;

    private const LOGS_MAX_PAGES = 200;

    protected static ?string $slug = 'logs';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'SYSTEM';

    protected string $view = 'filament.admin.pages.logs';

    protected static ?string $navigationLabel = 'Logs';

    protected static ?string $title = 'Logs';

    protected ?string $heading = null;

    protected ?string $subheading = null;

    protected static ?int $navigationSort = 31;

    protected array $extraBodyAttributes = [
        'class' => 'activity-logs-page',
    ];

    public string $filterSearch = '';

    public string $filterRole = '';

    public string $filterActionKey = '';

    public string $filterDatePreset = 'all';

    public ?string $filterDateFrom = null;

    public ?string $filterDateTo = null;

    public function mount(): void
    {
        $this->authorize('viewAny', AuditLog::class);
    }

    public function updatedFilterSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterRole(): void
    {
        $this->resetPage();
    }

    public function updatedFilterActionKey(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDatePreset(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDateTo(): void
    {
        $this->resetPage();
    }

    public function deleteAuditLog(int|string $id): void
    {
        $model = AuditLog::query()->find($id);

        if ($model === null) {
            Notification::make()
                ->title('Not found')
                ->body('That audit log no longer exists.')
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
            $deleted = $this->auditLogRepository()->deleteById((int) $model->getKey());

            if (! $deleted) {
                Notification::make()
                    ->title('Could not delete')
                    ->body('The record may have already been removed.')
                    ->danger()
                    ->send();

                return;
            }

            Notification::make()
                ->title('Audit log deleted')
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
    public function deleteAuditLogs(array $ids): void
    {
        if (! Gate::allows('viewAny', AuditLog::class)) {
            Notification::make()
                ->title('Forbidden')
                ->body('You cannot delete audit logs.')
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
                ->body('Select at least one audit log to delete.')
                ->danger()
                ->send();

            return;
        }

        try {
            $deleted = $this->auditLogRepository()->deleteManyByIds($cleanIds);

            if ($deleted === 0) {
                Notification::make()
                    ->title('Could not delete')
                    ->body('The selected records may have already been removed.')
                    ->danger()
                    ->send();

                return;
            }

            Notification::make()
                ->title($deleted === 1 ? '1 audit log deleted' : $deleted.' audit logs deleted')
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

    public function hasActiveFilters(): bool
    {
        return $this->filterSearch !== ''
            || $this->filterRole !== ''
            || $this->filterActionKey !== ''
            || $this->filterDatePreset !== 'all'
            || filled($this->filterDateFrom)
            || filled($this->filterDateTo);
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
        $paginator = $this->auditLogRepository()->paginateForAdminTable(
            page: $this->getPage(),
            perPage: self::LOGS_PER_PAGE,
            maxPages: self::LOGS_MAX_PAGES,
            search: $this->filterSearch !== '' ? $this->filterSearch : null,
            roleFilter: $this->filterRole !== '' ? $this->filterRole : null,
            actionKey: $this->filterActionKey !== '' ? $this->filterActionKey : null,
            datePreset: $this->filterDatePreset,
            dateFrom: $this->filterDateFrom,
            dateTo: $this->filterDateTo,
        );

        $logRows = $paginator->getCollection()
            ->map(fn (AuditLog $log): array => $this->formatLogRow($log))
            ->values()
            ->all();

        $actionFilterOptions = [];
        foreach ($this->auditLogRepository()->listDistinctActions() as $action) {
            $actionFilterOptions[] = [
                'value' => $action,
                'label' => $this->actionLabel($action),
            ];
        }

        return array_merge(parent::getViewData(), [
            'logsPaginator' => $paginator,
            'logRows' => $logRows,
            'actionFilterOptions' => $actionFilterOptions,
            'insights' => $this->insightsCards(),
            'filtersActive' => $this->hasActiveFilters(),
        ]);
    }

    private function auditLogRepository(): IAuditLogRepository
    {
        return app(IAuditLogRepository::class);
    }

    /**
     * @return list<array{label: string, value: string, meta: string}>
     */
    private function insightsCards(): array
    {
        $now = Carbon::now();
        $startToday = $now->copy()->startOfDay();
        $weekAgo = $now->copy()->subDays(7)->startOfDay();

        $repository = $this->auditLogRepository();

        $eventsToday = $repository->countCreatedSince($startToday);
        $planEventsWeek = $repository->countActionLikeSince('subscription_plan.%', $weekAgo);
        $withUserWeek = $repository->countWithUserSince($weekAgo);
        $systemWeek = $repository->countWithoutUserSince($weekAgo);

        return [
            [
                'label' => 'Events today',
                'value' => number_format($eventsToday),
                'meta' => 'All audit records since midnight',
            ],
            [
                'label' => 'Plan changes (7 days)',
                'value' => number_format($planEventsWeek),
                'meta' => 'subscription_plan.* actions',
            ],
            [
                'label' => 'Signed-in actors (7 days)',
                'value' => number_format($withUserWeek),
                'meta' => 'Events tied to a user account',
            ],
            [
                'label' => 'System-origin (7 days)',
                'value' => number_format($systemWeek),
                'meta' => 'Events without user_id',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatLogRow(AuditLog $log): array
    {
        $createdAt = $log->created_at;
        $actionRaw = (string) $log->action;

        [$statusLabel, $badge] = $this->statusForAction($actionRaw);

        $oldValues = $log->old_values;
        $newValues = $log->new_values;

        return [
            'id' => $log->getKey(),
            'timestamp' => $createdAt !== null ? $createdAt->getTimestamp() : 0,
            'datetime' => $createdAt !== null ? $createdAt->format('Y-m-d H:i') : '—',
            'datetime_full' => $createdAt !== null ? $createdAt->format('Y-m-d H:i:s') : '—',
            'user' => $log->user !== null ? (string) $log->user->email : '—',
            'role' => $this->roleLabel($log->user),
            'action' => $this->actionLabel($actionRaw),
            'action_key' => $actionRaw,
            'target' => $this->formatAuditTarget($log),
            'status' => $statusLabel,
            'badge' => $badge,
            'entity_type' => $log->entity_type,
            'entity_id' => $log->entity_id,
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'old_pretty' => $this->prettyJson($oldValues),
            'new_pretty' => $this->prettyJson($newValues),
        ];
    }

    private function prettyJson(?array $values): string
    {
        if (! is_array($values) || count($values) === 0) {
            return '—';
        }

        $encoded = json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded !== false ? $encoded : '—';
    }

    private function roleLabel(?User $user): string
    {
        if ($user === null) {
            return 'System';
        }

        return match ($user->role) {
            UserRole::Admin => 'Admin',
            UserRole::Therapist => 'Therapist',
            UserRole::Patient => 'Patient',
        };
    }

    private function actionLabel(string $action): string
    {
        return match ($action) {
            'subscription_plan.created' => 'Subscription plan created',
            'subscription_plan.updated' => 'Subscription plan updated',
            'subscription_plan.deleted' => 'Subscription plan deleted',
            default => Str::headline(str_replace(['.', '_'], [' ', ' '], $action)),
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function statusForAction(string $action): array
    {
        return match ($action) {
            'subscription_plan.deleted' => ['Deleted', 'danger'],
            'subscription_plan.created' => ['Created', 'success'],
            'subscription_plan.updated' => ['Updated', 'neutral'],
            default => ['Recorded', 'neutral'],
        };
    }

    private function formatAuditTarget(AuditLog $log): string
    {
        $type = $log->entity_type !== null && $log->entity_type !== ''
            ? class_basename((string) $log->entity_type)
            : 'Unknown';

        $idPart = $log->entity_id !== null ? '#'.$log->entity_id : '';

        $nameSuffix = '';
        if ($log->entity_type === SubscriptionPlan::class) {
            $payload = $log->new_values ?? $log->old_values;
            if (is_array($payload) && isset($payload['name']) && $payload['name'] !== '') {
                $nameSuffix = ' · '.(string) $payload['name'];
            }
        }

        return trim($type.' '.$idPart.$nameSuffix);
    }
}
