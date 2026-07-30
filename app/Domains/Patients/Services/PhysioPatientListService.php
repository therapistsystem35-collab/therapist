<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Interface\Services\IPhysioPatientListService;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

final class PhysioPatientListService implements IPhysioPatientListService
{
    public function __construct(
        private readonly IPatientRepository $patientRepository,
    ) {}

    public function listForTherapist(
        int $therapistUserId,
        PhysioPatientListFilterData $filters,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator {
        return $this->patientRepository->listForTherapist(
            $therapistUserId,
            $filters,
            $perPage,
            $cursor,
        );
    }

    public function countForTherapist(int $therapistUserId, PhysioPatientListFilterData $filters): int
    {
        return $this->patientRepository->countForTherapist($therapistUserId, $filters);
    }

    public function countCaseloadForTherapist(int $therapistUserId): int
    {
        return $this->patientRepository->countForTherapist(
            $therapistUserId,
            new PhysioPatientListFilterData(),
        );
    }

    public function countOpenCasesForTherapist(int $therapistUserId): int
    {
        return $this->patientRepository->countOpenCasesForTherapist($therapistUserId);
    }

    public function countClosedCasesForTherapist(int $therapistUserId): int
    {
        return $this->patientRepository->countClosedCasesForTherapist($therapistUserId);
    }
}
