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
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use UnitEnum;

class ActivityLogs extends Page
{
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
        $logRows = $this->formattedLogRows();

        return array_merge(parent::getViewData(), [
            'logRows' => $logRows,
            'actionFilterOptions' => $this->buildActionFilterOptions($logRows),
            'insights' => $this->insightsCards(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $logRows
     * @return list<array{value: string, label: string}>
     */
    private function buildActionFilterOptions(array $logRows): array
    {
        $map = [];
        foreach ($logRows as $row) {
            $key = (string) ($row['action_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $map[$key] ??= (string) ($row['action'] ?? $key);
        }
        ksort($map);

        $out = [];
        foreach ($map as $value => $label) {
            $out[] = ['value' => $value, 'label' => $label];
        }

        return $out;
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
     * @return list<array<string, mixed>>
     */
    private function formattedLogRows(): array
    {
        return $this->auditLogRepository()->listRecent(100)
            ->map(fn (AuditLog $log): array => $this->formatLogRow($log))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatLogRow(AuditLog $log): array
    {
        $createdAt = $log->created_at;
        $actionRaw = (string) $log->action;

        [$statusLabel, $badge] = $this->statusForAction($actionRaw);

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
            'old_values' => $log->old_values,
            'new_values' => $log->new_values,
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
        ];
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
