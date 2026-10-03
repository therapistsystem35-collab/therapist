<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Audit;

use App\Core\Audit\Presentation\AbstractActivityEntityResolver;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class InjuryActivityEntityResolver extends AbstractActivityEntityResolver
{
    public function canonicalType(): string
    {
        return 'injury';
    }

    public function entityTypes(): array
    {
        return ['injury', Injury::class];
    }

    public function resolve(array $ids): array
    {
        return DB::table('injuries as i')
            ->leftJoin('patients as p', 'p.user_id', '=', 'i.user_id')
            ->leftJoin('users as u', 'u.id', '=', 'i.user_id')
            ->whereIn('i.id', $ids)
            ->get(['i.id', 'i.title', 'p.deleted_at as patient_deleted_at', 'u.first_name', 'u.middle_name', 'u.last_name', 'u.email'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id, 'kind' => 'case', 'name' => $this->personName($row),
                'title' => trim((string) $row->title), 'deleted' => $row->patient_deleted_at !== null,
            ])->mapWithKeys(static fn (array $row): array => [$row['id'] => $row])->all();
    }

    public function applySearch(Builder $query, string $likeTerm): void
    {
        $types = $this->entityTypes();
        $query->orWhere(function (Builder $entityQuery) use ($likeTerm, $types): void {
            $entityQuery->whereIn($entityQuery->qualifyColumn('entity_type'), $types)
                ->whereExists(function ($subjectQuery) use ($entityQuery, $likeTerm): void {
                    $subjectQuery->selectRaw('1')->from('injuries as search_injuries')
                        ->whereColumn('search_injuries.id', $entityQuery->qualifyColumn('entity_id'))
                        ->where('search_injuries.title', 'like', $likeTerm);
                });
        });
    }
}
