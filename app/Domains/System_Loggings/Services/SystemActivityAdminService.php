<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Services;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Interface\Repositories\IAuditLogRepository;
use App\Domains\System_Loggings\Interface\Services\ISystemActivityAdminService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\System_Loggings\Support\ActivityLabels;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final class SystemActivityAdminService implements ISystemActivityAdminService
{
    /** @var array<string, list<string>> */
    private const PANEL_PREFIXES = [
        'admin' => ['admin.', 'settings.', 'system.', 'storage.'],
        'physio' => ['therapist.', 'exercise.', 'injury.', 'appointment.', 'reminder.'],
        'patient' => ['patient.'],
        'auth' => ['auth.', 'password_recovery.', 'device.', 'user.'],
    ];

    public function __construct(
        private readonly IAuditLogRepository $auditLogRepository,
        private readonly ActivityLabels $activityLabels,
        private readonly ActivityDescriptionResolver $descriptionResolver,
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

        return $log !== null ? $this->present($log) : null;
    }

    public function paginate(
        int $page,
        int $perPage,
        int $maxPages,
        ?string $search,
        string $panelCategory,
        string $action,
        string $actorId,
        string $entityType,
        string $datePreset,
        ?string $dateFrom,
        ?string $dateTo,
    ): LengthAwarePaginator {
        $panelCategory = array_key_exists($panelCategory, self::PANEL_PREFIXES) ? $panelCategory : 'all';
        $action = $action !== '' ? $action : 'all';
        $actorId = $actorId !== '' ? $actorId : 'all';
        $entityType = $entityType !== '' ? $entityType : 'all';

        if ($panelCategory === 'all' && $actorId === 'all' && $entityType === 'all') {
            return $this->presentPaginator($this->auditLogRepository->paginateForAdminTable(
                $page,
                $perPage,
                $maxPages,
                $search,
                null,
                $action !== 'all' ? $action : null,
                $datePreset,
                $dateFrom,
                $dateTo,
            ));
        }

        return $this->presentPaginator($this->paginateAdvanced(
            $page,
            $perPage,
            $maxPages,
            $search,
            $panelCategory,
            $action,
            $actorId,
            $entityType,
            $datePreset,
            $dateFrom,
            $dateTo,
        ));
    }

    private function paginateAdvanced(
        int $page,
        int $perPage,
        int $maxPages,
        ?string $search,
        string $panelCategory,
        string $action,
        string $actorId,
        string $entityType,
        string $datePreset,
        ?string $dateFrom,
        ?string $dateTo,
    ): LengthAwarePaginator {
        $perPage = max(1, $perPage);
        $maxPages = max(1, $maxPages);
        $cap = $perPage * $maxPages;

        $query = AuditLog::query()->with(['user:id,first_name,middle_name,last_name,email,role']);
        $this->applyFilters($query, $search, $panelCategory, $action, $actorId, $entityType, $datePreset, $dateFrom, $dateTo);
        $query->orderByDesc($query->qualifyColumn('created_at'))
            ->orderByDesc($query->qualifyColumn('id'));

        $total = min((clone $query)->count(), $cap);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $lastPage));

        return new LengthAwarePaginator(
            (clone $query)->skip(($page - 1) * $perPage)->take($perPage)->get(),
            $total,
            $perPage,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'systemActivityPage',
            ],
        );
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
            $query->whereNull($query->qualifyColumn('user_id'));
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

    private function presentPaginator(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        $paginator->setPageName('systemActivityPage');
        $firstItem = $paginator->firstItem() ?? 1;

        $paginator->setCollection($paginator->getCollection()->map(
            fn (AuditLog $log, int $index): array => $this->present($log, $firstItem + $index),
        ));

        return $paginator;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AuditLog $log, ?int $rowNumber = null): array
    {
        $actor = $log->user !== null ? $this->formatActor($log->user) : 'System';
        $entityType = (string) ($log->entity_type ?? '');
        $entityTypeLabel = $this->activityLabels->entityLabel($entityType);
        $entityId = $log->entity_id !== null ? (string) $log->entity_id : '-';
        $entityLabel = $entityId !== '-' ? "{$entityTypeLabel} #{$entityId}" : $entityTypeLabel;

        return [
            'id' => (int) $log->id,
            'row_number' => $rowNumber,
            'timestamp' => $log->created_at?->format('Y-m-d H:i') ?? '-',
            'actor' => $actor,
            'action' => (string) $log->action,
            'action_label' => $this->activityLabels->actionLabel((string) $log->action),
            'description' => $this->descriptionResolver->describe($log, $actor),
            'entity_type' => $entityType !== '' ? $entityType : '-',
            'entity_type_label' => $entityTypeLabel,
            'entity_id' => $entityId,
            'entity_label' => $entityLabel,
            'entity_url' => $this->entityUrl($entityType, $log->entity_id),
            'old_values' => $this->formatJson($log->old_values),
            'new_values' => $this->formatJson($log->new_values),
            'old_values_summary' => $this->summarizeJson($log->old_values),
            'new_values_summary' => $this->summarizeJson($log->new_values),
        ];
    }

    /**
     * @param array<string, string> $labels
     * @param array<string, int> $counts
     *
     * @return array<string, string>
     */
    private function appendCounts(array $labels, array $counts): array
    {
        return collect($labels)
            ->mapWithKeys(fn (string $label, string $key): array => [$key => sprintf('%s (%s)', $label, number_format($counts[$key] ?? 0))])
            ->all();
    }

    private function entityUrl(string $entityType, ?int $entityId): ?string
    {
        if ($entityId === null || $entityId <= 0) {
            return null;
        }

        return match ($entityType) {
            'patient', Patient::class => PatientDetail::getUrl(['patient' => EncryptedId::encode($entityId)], panel: 'admin'),
            'therapist_profile', TherapistProfile::class => TherapistDetails::getUrl(['therapist_id' => encrypt($entityId)], panel: 'admin'),
            default => null,
        };
    }

    private function formatActor(User $user): string
    {
        $name = trim(UserNamePresenter::format($user));
        $role = $user->role !== null ? Str::headline($user->role->value) : 'User';

        return ($name !== '' ? $name : (string) $user->email).' ('.$role.')';
    }

    private function formatJson(mixed $value): string
    {
        if (! is_array($value) || $value === []) {
            return '-';
        }

        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '-';
    }

    private function summarizeJson(mixed $value): string
    {
        $formatted = $this->formatJson($value);

        return Str::limit(preg_replace('/\s+/', ' ', $formatted) ?? $formatted, 96);
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
