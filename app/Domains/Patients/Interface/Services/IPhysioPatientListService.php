<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

interface IPhysioPatientListService
{
    public function listForTherapist(
        int $therapistUserId,
        PhysioPatientListFilterData $filters,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator;

    public function countForTherapist(int $therapistUserId, PhysioPatientListFilterData $filters): int;

    public function countCaseloadForTherapist(int $therapistUserId): int;

    public function countOpenCasesForTherapist(int $therapistUserId): int;

    public function countClosedCasesForTherapist(int $therapistUserId): int;
}
