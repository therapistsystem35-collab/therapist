<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\DTO\Patient\PatientHardDeleteSummary;
use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;
use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface IAdminPatientService
{
    public function list(
        AdminPatientFilterData $filters,
        int $perPage = 20,
        int $page = 1,
    ): LengthAwarePaginator;

    public function count(AdminPatientFilterData $filters): int;

    public function stats(): array;

    public function find(int $patientId): User;

    public function setActiveStatus(int $patientId, bool $active): void;

    public function unlinkPatientRelationship(int $patientId, int $adminUserId): void;

    public function hardDeletePatient(int $patientId, int $adminUserId): void;

    public function describeHardDeleteImpact(int $patientId): PatientHardDeleteSummary;

    public function describeRelationshipClinicalData(int $patientId): RelationshipClinicalDataCounts;

    public function updateIdentity(int $userId, AdminUpdatePatientIdentityData $data, ?int $patientRecordId = null): void;

    public function searchUsersForCreate(array $criteria): array;

    /**
     * Whether the Add Patient search criteria clear the minimum-fields gate.
     *
     * Counted fields: phone (≥4 digits), first name, last name, DOB, email.
     * Middle name and gender never count.
     */
    public function hasSufficientSearchCriteria(array $criteria): bool;

    /**
     * User-facing message when {@see hasSufficientSearchCriteria()} is false.
     */
    public function insufficientSearchCriteriaMessage(): string;

    /**
     * @return Collection<int, \App\Domains\Patients\Models\GuardianPatient>
     */
    public function listGuardianLinks(int $patientId): Collection;
}
