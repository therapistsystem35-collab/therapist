<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Illuminate\Support\Collection;

interface IAdminPatientAnalyticsRepository
{
    /**
     * New patient accounts per bucket: an account counts in the bucket of its
     * first link (platform view). With one therapist selected, rows are counted.
     *
     * @return Collection<int, object{bucket_key: string, aggregate: int}>
     */
    public function newAccountsSeries(AnalyticsPeriod $period): Collection;

    public function newAccountsCount(AnalyticsPeriod $period, bool $previous = false): int;

    /** Accounts (rows for one therapist) first linked before the period start. */
    public function accountsBaseline(AnalyticsPeriod $period): int;

    /** @return Collection<int, object{bucket_key: string, aggregate: int}> */
    public function casesOpenedSeries(AnalyticsPeriod $period): Collection;

    public function casesOpenedCount(AnalyticsPeriod $period, bool $previous = false): int;

    /** @return array<int, int> therapist user id => current patient rows */
    public function patientRowCountsByTherapist(AnalyticsPeriod $period): array;

    /** @return array<int, true> therapist user ids that ever linked a patient */
    public function therapistIdsWithPatients(): array;

    /** @return array<int, int> therapist user id => patient rows created in the period */
    public function newPatientRowsByTherapist(AnalyticsPeriod $period): array;

    /** @return array<int, int> therapist user id => cases opened in the period */
    public function casesOpenedByTherapist(AnalyticsPeriod $period): array;
}
