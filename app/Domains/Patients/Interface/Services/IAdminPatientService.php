<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;
use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Users\Models\User;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

interface IAdminPatientService
{
    public function list(
        AdminPatientFilterData $filters,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator;

    public function count(AdminPatientFilterData $filters): int;

    public function stats(): array;

    public function find(int $patientId): User;

    public function setActiveStatus(int $patientId, bool $active): void;

    public function unlinkPatientRelationship(int $patientId, int $adminUserId): void;

    public function describeRelationshipClinicalData(int $patientId): RelationshipClinicalDataCounts;

    public function updateIdentity(int $userId, AdminUpdatePatientIdentityData $data, ?int $patientRecordId = null): void;

    public function searchUsersForCreate(array $criteria): array;
}
