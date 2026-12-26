<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Audit;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Presentation\AbstractActivityEntityResolver;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SubscriptionPlanActivityEntityResolver extends AbstractActivityEntityResolver
{
    public function canonicalType(): string
    {
        return 'plan';
    }

    public function entityTypes(): array
    {
        return ['subscription_plan', SubscriptionPlan::class];
    }

    public function resolve(array $ids): array
    {
        return DB::table('subscription_plans')->whereIn('id', $ids)->get(['id', 'name'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id, 'kind' => 'plan', 'name' => (string) $row->name, 'deleted' => false,
            ])->mapWithKeys(static fn (array $row): array => [$row['id'] => $row])->all();
    }

    public function applySearch(Builder $query, string $likeTerm): void
    {
        $types = $this->entityTypes();
        $query->orWhere(function (Builder $entityQuery) use ($likeTerm, $types): void {
            $entityQuery->whereIn($entityQuery->qualifyColumn('entity_type'), $types)
                ->whereExists(function ($subjectQuery) use ($entityQuery, $likeTerm): void {
                    $subjectQuery->selectRaw('1')->from('subscription_plans as search_plans')
                        ->whereColumn('search_plans.id', $entityQuery->qualifyColumn('entity_id'))
                        ->where('search_plans.name', 'like', $likeTerm);
                });
        });
    }

    public function referencedIds(Collection $logs): array
    {
        return $logs->filter(static fn ($log): bool => (string) $log->action === AuditAction::TherapistSubscriptionAssigned->value)
            ->map(static fn ($log): int => (int) data_get($log->new_values, 'plan_id', 0))
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()->values()->all();
    }
}
