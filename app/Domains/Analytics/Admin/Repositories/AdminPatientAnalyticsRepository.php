<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminPatientAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminTherapistFactsRepository;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdminPatientAnalyticsRepository implements IAdminPatientAnalyticsRepository
{
    public function __construct(
        private readonly IAdminTherapistFactsRepository $facts,
    ) {}

    public function newAccountsSeries(AnalyticsPeriod $period): Collection
    {
        return DB::query()->fromSub($this->firstLinks($period), 'first_links')
            ->where('first_at', '>=', $period->storageFrom())
            ->where('first_at', '<', $period->storageTo())
            ->selectRaw(AnalyticsBuckets::keySql($period, 'first_at').' AS bucket_key')
            ->selectRaw('COUNT(*) AS aggregate')
            ->groupBy('bucket_key')
            ->get();
    }

    public function newAccountsCount(AnalyticsPeriod $period, bool $previous = false): int
    {
        return (int) DB::query()->fromSub($this->firstLinks($period), 'first_links')
            ->where('first_at', '>=', $previous ? $period->storagePreviousFrom() : $period->storageFrom())
            ->where('first_at', '<', $previous ? $period->storagePreviousTo() : $period->storageTo())
            ->count();
    }

    public function accountsBaseline(AnalyticsPeriod $period): int
    {
        return (int) DB::query()->fromSub($this->firstLinks($period), 'first_links')
            ->where('first_at', '<', $period->storageFrom())
            ->count();
    }

    public function casesOpenedSeries(AnalyticsPeriod $period): Collection
    {
        return $this->cases($period)
            ->where('injuries.created_at', '>=', $period->storageFrom())
            ->where('injuries.created_at', '<', $period->storageTo())
            ->selectRaw(AnalyticsBuckets::keySql($period, 'injuries.created_at').' AS bucket_key')
            ->selectRaw('COUNT(*) AS aggregate')
            ->groupBy('bucket_key')
            ->get();
    }

    public function casesOpenedCount(AnalyticsPeriod $period, bool $previous = false): int
    {
        return (int) $this->cases($period)
            ->where('injuries.created_at', '>=', $previous ? $period->storagePreviousFrom() : $period->storageFrom())
            ->where('injuries.created_at', '<', $previous ? $period->storagePreviousTo() : $period->storageTo())
            ->count();
    }

    public function patientRowCountsByTherapist(AnalyticsPeriod $period): array
    {
        return $this->patientRows($period)
            ->groupBy('patients.therapist_id')
            ->selectRaw('patients.therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function therapistIdsWithPatients(): array
    {
        return DB::table('patients')
            ->distinct()
            ->pluck('therapist_id')
            ->mapWithKeys(static fn (mixed $id): array => [(int) $id => true])
            ->all();
    }

    public function newPatientRowsByTherapist(AnalyticsPeriod $period): array
    {
        return $this->patientRows($period)
            ->where('patients.created_at', '>=', $period->storageFrom())
            ->where('patients.created_at', '<', $period->storageTo())
            ->groupBy('patients.therapist_id')
            ->selectRaw('patients.therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function casesOpenedByTherapist(AnalyticsPeriod $period): array
    {
        return $this->cases($period)
            ->where('injuries.created_at', '>=', $period->storageFrom())
            ->where('injuries.created_at', '<', $period->storageTo())
            ->groupBy('injuries.therapist_id')
            ->selectRaw('injuries.therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    /** Non-deleted patient rows whose account is not deleted, in the plan/therapist scope. */
    private function patientRows(AnalyticsPeriod $period): Builder
    {
        $query = DB::table('patients')
            ->join('users as patient_users', 'patient_users.id', '=', 'patients.user_id')
            ->whereNull('patients.deleted_at')
            ->whereNull('patient_users.deleted_at');

        return $this->facts->scopeOwnedFact($query, 'patients.therapist_id', $period);
    }

    /** One row per account (per row for one therapist) with the time of its first link. */
    private function firstLinks(AnalyticsPeriod $period): Builder
    {
        return $this->patientRows($period)
            ->groupBy('patients.user_id')
            ->selectRaw('patients.user_id, MIN(patients.created_at) AS first_at');
    }

    /** Cases are injuries counted by injuries.therapist_id. No clinical field is read. */
    private function cases(AnalyticsPeriod $period): Builder
    {
        return $this->facts->scopeOwnedFact(DB::table('injuries'), 'injuries.therapist_id', $period);
    }
}
