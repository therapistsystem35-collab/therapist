<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Repositories\PatientCaseMetricsRepository;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;
use App\Domains\Patients\Support\PatientPinOrder;
use App\Domains\Patients\Support\PhysioPatientListCacheInvalidator;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Cache;

final class PhysioPatientListService
{
    public function __construct(
        private readonly PhysioPatientListRepository $listRepository,
        private readonly PatientCaseMetricsRepository $metricsRepository,
    ) {}

    public function listForTherapist(
        int $therapistUserId,
        PhysioPatientListFilterData $filters,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator {
        return $this->listRepository->listForTherapist(
            $therapistUserId,
            $filters,
            $perPage,
            $cursor,
        );
    }

    public function countForTherapist(int $therapistUserId, PhysioPatientListFilterData $filters): int
    {
        $version = PhysioPatientListCacheInvalidator::currentVersion($therapistUserId);
        $cacheKey = PhysioPatientListCacheInvalidator::filteredCountKey(
            $therapistUserId,
            $version,
            $filters->cacheFingerprint(),
        );

        return (int) Cache::remember(
            $cacheKey,
            PhysioPatientListRepository::ACTIVE_COUNT_TTL_SECONDS,
            fn (): int => $this->listRepository->countForTherapist($therapistUserId, $filters),
        );
    }

    public function countCaseloadForTherapist(int $therapistUserId): int
    {
        return $this->countForTherapist($therapistUserId, new PhysioPatientListFilterData);
    }

    public function countOpenCasesForTherapist(int $therapistUserId): int
    {
        return $this->metricsRepository->countOpenCasesForTherapist($therapistUserId);
    }

    public function countClosedCasesForTherapist(int $therapistUserId): int
    {
        return $this->metricsRepository->countClosedCasesForTherapist($therapistUserId);
    }

    /**
     * The caseload line above the physio patients list.
     *
     * @return array{caseload: int, open_cases: int, closed_cases: int, pinned_count: int, pin_limit: int}
     */
    public function summaryForTherapist(int $therapistUserId): array
    {
        return [
            'caseload' => $this->countCaseloadForTherapist($therapistUserId),
            'open_cases' => $this->countOpenCasesForTherapist($therapistUserId),
            'closed_cases' => $this->countClosedCasesForTherapist($therapistUserId),
            'pinned_count' => PatientPinOrder::countForTherapist($therapistUserId),
            'pin_limit' => PatientPinOrder::MAX_PINNED,
        ];
    }
}
