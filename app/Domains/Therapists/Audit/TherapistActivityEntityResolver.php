<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Audit;

use App\Core\Audit\Presentation\AbstractActivityEntityResolver;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class TherapistActivityEntityResolver extends AbstractActivityEntityResolver
{
    public function canonicalType(): string
    {
        return 'therapist';
    }

    public function entityTypes(): array
    {
        return ['therapist_profile', TherapistProfile::class];
    }

    public function resolve(array $ids): array
    {
        return DB::table('therapist_profiles as tp')->leftJoin('users as u', 'u.id', '=', 'tp.user_id')->whereIn('tp.id', $ids)
            ->get(['tp.id', 'u.first_name', 'u.middle_name', 'u.last_name', 'u.email', 'u.deleted_at'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id, 'kind' => 'therapist', 'name' => $this->personName($row),
                'deleted' => $row->deleted_at !== null,
            ])->mapWithKeys(static fn (array $row): array => [$row['id'] => $row])->all();
    }

    public function applySearch(Builder $query, string $likeTerm): void
    {
        $types = $this->entityTypes();
        $query->orWhere(function (Builder $entityQuery) use ($likeTerm, $types): void {
            $entityQuery->whereIn($entityQuery->qualifyColumn('entity_type'), $types)
                ->whereExists(function ($subjectQuery) use ($entityQuery, $likeTerm): void {
                    $subjectQuery->selectRaw('1')->from('therapist_profiles as search_therapists')
                        ->join('users as search_therapist_users', 'search_therapist_users.id', '=', 'search_therapists.user_id')
                        ->whereColumn('search_therapists.id', $entityQuery->qualifyColumn('entity_id'))
                        ->where(function ($nameQuery) use ($likeTerm): void {
                            $nameQuery->where('search_therapist_users.first_name', 'like', $likeTerm)
                                ->orWhere('search_therapist_users.middle_name', 'like', $likeTerm)
                                ->orWhere('search_therapist_users.last_name', 'like', $likeTerm);
                        });
                });
        });
    }

    public function url(int $id): ?string
    {
        return TherapistDetails::getUrl(['therapist_id' => encrypt($id)], panel: 'admin');
    }
}
