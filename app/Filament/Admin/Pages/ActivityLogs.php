<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Domains\Settings\Models\AdminSetting;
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

    public function mount(): void
    {
        $this->authorize('viewAny', AuditLog::class);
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
            search: null,
            roleFilter: null,
            actionKey: null,
            datePreset: 'all',
            dateFrom: null,
            dateTo: null,
        );

        $logRows = $paginator->getCollection()
            ->map(fn (AuditLog $log): array => $this->formatLogRow($log))
            ->values()
            ->all();

        $seenActions = [];
        $actionFilterOptions = [];

        foreach ($this->knownActionKeys() as $actionKey) {
            $seenActions[$actionKey] = true;
            $actionFilterOptions[] = [
                'value' => $actionKey,
                'label' => $this->actionLabel($actionKey),
            ];
        }

        foreach ($this->auditLogRepository()->listDistinctActions() as $actionKey) {
            if (isset($seenActions[$actionKey])) {
                continue;
            }
            $seenActions[$actionKey] = true;
            $actionFilterOptions[] = [
                'value' => $actionKey,
                'label' => $this->actionLabel($actionKey),
            ];
        }

        foreach ($logRows as $row) {
            $key = (string) ($row['action_key'] ?? '');
            if ($key === '' || isset($seenActions[$key])) {
                continue;
            }
            $seenActions[$key] = true;
            $actionFilterOptions[] = [
                'value' => $key,
                'label' => $this->actionLabel($key),
            ];
        }

        usort(
            $actionFilterOptions,
            static fn (array $a, array $b): int => strcasecmp((string) $a['label'], (string) $b['label']),
        );

        return array_merge(parent::getViewData(), [
            'logsPaginator' => $paginator,
            'logRows' => $logRows,
            'actionFilterOptions' => $actionFilterOptions,
            'insights' => $this->insightsCards(),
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
        $signedInWeek = User::query()
            ->where('last_login_at', '>=', $weekAgo)
            ->count();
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
                'value' => number_format($signedInWeek),
                'meta' => 'Users with last_login_at in range',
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

    /**
     * @return list<string>
     */
    private function knownActionKeys(): array
    {
        return [
            'auth.login.success',
            'auth.login.failed',
            'auth.login.locked',
            'auth.login.blocked',
            'patient.created',
            'patient.deactivated',
            'patient.reactivated',
            'patient.unlinked',
            'patient.user_orphan_cleanup',
            'patient.deleted',
            'patient.identity_updated',
            'patient.identity_field_updated',
            'therapist.created',
            'therapist.suspended',
            'therapist.reactivated',
            'therapist.plan_changed',
            'therapist.storage_quota_changed',
            'subscription_plan.created',
            'subscription_plan.updated',
            'subscription_plan.deleted',
            'settings.updated',
        ];
    }

    private function actionLabel(string $action): string
    {
        return match ($action) {
            'auth.login.success' => 'Auth login success',
            'auth.login.failed' => 'Auth login failed',
            'auth.login.locked' => 'Auth login locked',
            'auth.login.blocked' => 'Auth login blocked',
            'patient.created' => 'Patient created',
            'patient.deactivated' => 'Patient deactivated',
            'patient.reactivated' => 'Patient reactivated',
            'patient.unlinked' => 'Patient unlinked',
            'patient.user_orphan_cleanup' => 'Patient user orphan cleanup',
            'patient.deleted' => 'Patient deleted',
            'patient.identity_updated' => 'Patient identity updated',
            'patient.identity_field_updated' => 'Patient identity field updated',
            'therapist.created' => 'Therapist created',
            'therapist.suspended' => 'Therapist suspended',
            'therapist.reactivated' => 'Therapist reactivated',
            'therapist.plan_changed' => 'Therapist plan changed',
            'therapist.storage_quota_changed' => 'Therapist storage quota changed',
            'subscription_plan.created' => 'Subscription plan created',
            'subscription_plan.updated' => 'Subscription plan updated',
            'subscription_plan.deleted' => 'Subscription plan deleted',
            'settings.updated' => 'Settings updated',
            default => Str::headline(str_replace(['.', '_'], [' ', ' '], $action)),
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function statusForAction(string $action): array
    {
        return match ($action) {
            'subscription_plan.deleted', 'patient.deleted' => ['Deleted', 'danger'],
            'subscription_plan.created', 'patient.created', 'therapist.created' => ['Created', 'success'],
            'subscription_plan.updated', 'settings.updated', 'therapist.storage_quota_changed', 'therapist.plan_changed' => ['Updated', 'neutral'],
            'patient.deactivated', 'therapist.suspended' => ['Suspended', 'warning'],
            'patient.reactivated', 'therapist.reactivated' => ['Reactivated', 'success'],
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

        if ($log->entity_type === AdminSetting::class) {
            $nameSuffix = ' · Admin settings';
        }

        return trim($type.' '.$idPart.$nameSuffix);
    }
}
