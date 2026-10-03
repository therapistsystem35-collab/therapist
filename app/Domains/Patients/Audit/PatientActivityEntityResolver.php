<?php

declare(strict_types=1);

namespace App\Domains\Patients\Audit;

use App\Core\Audit\Presentation\AbstractActivityEntityResolver;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Filament\Admin\Pages\PatientDetail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class PatientActivityEntityResolver extends AbstractActivityEntityResolver
{
    public function canonicalType(): string
    {
        return 'patient';
    }

    public function entityTypes(): array
    {
        return ['patient', Patient::class];
    }

    public function resolve(array $ids): array
    {
        return DB::table('patients as p')->leftJoin('users as u', 'u.id', '=', 'p.user_id')->whereIn('p.id', $ids)
            ->get(['p.id', 'p.deleted_at', 'u.first_name', 'u.middle_name', 'u.last_name', 'u.email'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id, 'kind' => 'patient', 'name' => $this->personName($row),
                'deleted' => $row->deleted_at !== null,
            ])->mapWithKeys(static fn (array $row): array => [$row['id'] => $row])->all();
    }

    public function applySearch(Builder $query, string $likeTerm): void
    {
        $types = $this->entityTypes();
        $query->orWhere(function (Builder $entityQuery) use ($likeTerm, $types): void {
            $entityQuery->whereIn($entityQuery->qualifyColumn('entity_type'), $types)
                ->whereExists(function ($subjectQuery) use ($entityQuery, $likeTerm): void {
                    $subjectQuery->selectRaw('1')->from('patients as search_patients')
                        ->join('users as search_patient_users', 'search_patient_users.id', '=', 'search_patients.user_id')
                        ->whereColumn('search_patients.id', $entityQuery->qualifyColumn('entity_id'))
                        ->where(function ($nameQuery) use ($likeTerm): void {
                            $nameQuery->where('search_patient_users.first_name', 'like', $likeTerm)
                                ->orWhere('search_patient_users.middle_name', 'like', $likeTerm)
                                ->orWhere('search_patient_users.last_name', 'like', $likeTerm);
                        });
                });
        });
    }

    public function url(int $id): ?string
    {
        return PatientDetail::getUrl(['patient' => EncryptedId::encode($id)], panel: 'admin');
    }
}
