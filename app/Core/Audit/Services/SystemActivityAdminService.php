<?php

declare(strict_types=1);

namespace App\Core\Audit\Services;

use App\Core\Audit\Enums\AuditActorType;
use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Presentation\ActivityEntityResolverRegistry;
use App\Core\Audit\Presentation\ActivityPresenterRegistry;
use App\Core\Audit\Presentation\ActivityResolutionContext;
use App\Core\Audit\Repositories\AuditLogRepository;
use App\Core\Audit\Support\ActivityLabels;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Str;

final class SystemActivityAdminService
{
    /** @var array<string, list<string>> */
    private const PANEL_PREFIXES = [
        'admin' => ['admin.', 'settings.', 'system.', 'storage.'],
        'physio' => ['therapist.', 'exercise.', 'injury.', 'appointment.', 'reminder.'],
        'patient' => ['patient.'],
        'auth' => ['auth.', 'password_recovery.', 'device.', 'user.'],
    ];

    public function __construct(
        private readonly AuditLogRepository $auditLogRepository,
        private readonly ActivityLabels $activityLabels,
        private readonly ActivityPresenterRegistry $presenterRegistry,
        private readonly ActivityEntityResolverRegistry $entityResolverRegistry,
    ) {}

    public function actionOptions(?string $panelCategory = null): array
    {
        $counts = $this->auditLogRepository->countByAction();
        $actions = collect($this->auditLogRepository->listDistinctActions())
            ->filter(fn (string $action): bool => $this->matchesPanelCategory($action, $panelCategory))
            ->values()
            ->all();

        return $this->appendCounts($this->activityLabels->labelActionOptions($actions), $counts);
    }

    public function actorOptions(): array
    {
        return cache()->remember(
            'audit_logs:actors',
            60,
            fn (): array => AuditLog::query()
                ->whereNotNull('user_id')
                ->with(['user:id,first_name,middle_name,last_name,email,role'])
                ->select('user_id')
                ->distinct()
                ->orderBy('user_id')
                ->get()
                ->mapWithKeys(function (AuditLog $log): array {
                    $user = $log->user;

                    if ($user === null) {
                        return [];
                    }

                    return [(string) $user->id => $this->formatActor($user)];
                })
                ->all(),
        );
    }

    public function entityTypeOptions(): array
    {
        $entityTypes = AuditLog::query()
            ->whereNotNull('entity_type')
            ->distinct()
            ->orderBy('entity_type')
            ->pluck('entity_type')
            ->all();

        return $this->appendCounts(
            $this->activityLabels->labelEntityOptions(array_map('strval', $entityTypes)),
            $this->auditLogRepository->countByEntityType(),
        );
    }

    public function panelCategoryOptions(): array
    {
        return [
            'all' => 'All panels',
            'admin' => 'Admin',
            'physio' => 'Physio',
            'patient' => 'Patient',
            'auth' => 'Auth-shared',
        ];
    }

    public function findPresented(int $id): ?array
    {
        $log = $this->auditLogRepository->find($id);

        if ($log === null) {
            return null;
        }

        return $this->present($log, ActivityResolutionContext::forPage(collect([$log]), $this->entityResolverRegistry));
    }

    /**
     * Keyset pagination on (created_at DESC, id DESC) — no OFFSET, no full COUNT.
     */
    public function paginate(
        int $perPage,
        ?Cursor $cursor,
        ?string $search,
        string $panelCategory,
        string $action,
        string $actorId,
        string $entityType,
        string $datePreset,
        ?string $dateFrom,
        ?string $dateTo,
    ): CursorPaginator {
        $panelCategory = array_key_exists($panelCategory, self::PANEL_PREFIXES) ? $panelCategory : 'all';
        $action = $action !== '' ? $action : 'all';
        $actorId = $actorId !== '' ? $actorId : 'all';
        $entityType = $entityType !== '' ? $entityType : 'all';

        $perPage = max(1, $perPage);

        $query = AuditLog::query();
        $this->applyFilters($query, $search, $panelCategory, $action, $actorId, $entityType, $datePreset, $dateFrom, $dateTo);
        $query->orderByDesc($query->qualifyColumn('created_at'))
            ->orderByDesc($query->qualifyColumn('id'));

        /** @var CursorPaginator $paginator */
        $paginator = $query->cursorPaginate($perPage, ['*'], 'cursor', $cursor);

        return $this->presentCursorPaginator($paginator);
    }

    private function applyFilters(
        Builder $query,
        ?string $search,
        string $panelCategory,
        string $action,
        string $actorId,
        string $entityType,
        string $datePreset,
        ?string $dateFrom,
        ?string $dateTo,
    ): void {
        if ($search !== null && trim($search) !== '') {
            $term = '%'.$this->escapeLike(trim($search)).'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where($q->qualifyColumn('action'), 'like', $term)
                    ->orWhere($q->qualifyColumn('entity_type'), 'like', $term)
                    ->orWhereHas('user', function (Builder $uq) use ($term): void {
                        $uq->where('email', 'like', $term)
                            ->orWhere('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term);
                    });
                $this->entityResolverRegistry->applySearch($q, $term);
            });
        }

        if ($panelCategory !== 'all') {
            $prefixes = self::PANEL_PREFIXES[$panelCategory] ?? [];
            $query->where(function (Builder $q) use ($prefixes): void {
                foreach ($prefixes as $prefix) {
                    $q->orWhere($q->qualifyColumn('action'), 'like', $this->escapeLike($prefix).'%');
                }
            });
        }

        if ($action !== 'all') {
            $query->where($query->qualifyColumn('action'), $action);
        }

        if ($actorId === 'system') {
            // No user, and not a patient acting through a booking link (spec 21.4).
            $query->whereNull($query->qualifyColumn('user_id'))
                ->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('actor_type'))->orWhere($q->qualifyColumn('actor_type'), '!=', AuditActorType::Patient->value));
        } elseif ($actorId === 'patient') {
            $query->whereNull($query->qualifyColumn('user_id'))->where($query->qualifyColumn('actor_type'), AuditActorType::Patient->value);
        } elseif ($actorId !== 'all' && ctype_digit($actorId)) {
            $query->where($query->qualifyColumn('user_id'), (int) $actorId);
        }

        if ($entityType !== 'all') {
            $query->where($query->qualifyColumn('entity_type'), $entityType);
        }

        $now = Carbon::now();
        match ($datePreset) {
            '24h' => $query->where($query->qualifyColumn('created_at'), '>=', $now->copy()->subDay()),
            '7d' => $query->where($query->qualifyColumn('created_at'), '>=', $now->copy()->subDays(7)),
            '30d' => $query->where($query->qualifyColumn('created_at'), '>=', $now->copy()->subDays(30)),
            'custom' => $this->applyCustomDateRange($query, $dateFrom, $dateTo),
            default => null,
        };
    }

    private function applyCustomDateRange(Builder $query, ?string $dateFrom, ?string $dateTo): void
    {
        if ($dateFrom !== null && $dateFrom !== '') {
            $query->where($query->qualifyColumn('created_at'), '>=', Carbon::parse($dateFrom)->startOfDay());
        }

        if ($dateTo !== null && $dateTo !== '') {
            $query->where($query->qualifyColumn('created_at'), '<=', Carbon::parse($dateTo)->endOfDay());
        }
    }

    private function matchesPanelCategory(string $action, ?string $panelCategory): bool
    {
        if ($panelCategory === null || $panelCategory === '' || $panelCategory === 'all') {
            return true;
        }

        foreach (self::PANEL_PREFIXES[$panelCategory] ?? [] as $prefix) {
            if (str_starts_with($action, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function presentCursorPaginator(CursorPaginator $paginator): CursorPaginator
    {
        $logs = $paginator->getCollection();
        $context = ActivityResolutionContext::forPage($logs, $this->entityResolverRegistry);

        $paginator->setCollection($logs->map(
            fn (AuditLog $log): array => $this->present($log, $context),
        ));

        return $paginator;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AuditLog $log, ActivityResolutionContext $context): array
    {
        $presentation = $this->presenterRegistry->present($log, $context);
        $entityType = (string) ($log->entity_type ?? '');
        $entityTypeLabel = $this->activityLabels->entityLabel($entityType);
        $entityId = $log->entity_id !== null ? (string) $log->entity_id : '-';

        return [
            'id' => (int) $log->id,
            // Keep created_at for cursor pagination after present() rewrites the collection.
            'created_at' => $log->created_at,
            'timestamp' => $log->created_at?->format('Y-m-d H:i') ?? '-',
            'actor' => $presentation['actor_name'],
            'actor_role' => $presentation['actor_role'],
            'action' => (string) $log->action,
            'action_label' => $presentation['badge_label'],
            'description' => $presentation['headline'],
            'about' => $presentation['about'],
            'details' => $presentation['details'],
            'changes' => $presentation['changes'],
            'entity_type' => $entityType !== '' ? $entityType : '-',
            'entity_type_label' => $entityTypeLabel,
            'entity_id' => $entityId,
            'entity_url' => $log->entity_id !== null && $log->entity_id > 0
                ? $this->entityResolverRegistry->url($entityType, (int) $log->entity_id)
                : null,
        ];
    }

    /**
     * @param  array<string, string>  $labels
     * @param  array<string, int>  $counts
     * @return array<string, string>
     */
    private function appendCounts(array $labels, array $counts): array
    {
        return collect($labels)
            ->mapWithKeys(fn (string $label, string $key): array => [$key => sprintf('%s (%s)', $label, number_format($counts[$key] ?? 0))])
            ->all();
    }

    private function formatActor(object $user): string
    {
        $name = trim($user->fullName());
        $role = $user->role !== null ? Str::headline($user->role->value) : 'User';

        return ($name !== '' ? $name : (string) $user->email).' ('.$role.')';
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
