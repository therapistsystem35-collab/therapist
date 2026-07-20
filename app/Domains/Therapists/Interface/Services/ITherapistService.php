<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Services;

use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ITherapistService
{
    public function createTherapist(CreateTherapistDTO $dto): TherapistProfile;

    public function updateTherapist(int $therapistId, UpdateTherapistDTO $dto): TherapistProfile;

    public function toggleTherapistStatus(int $therapistId, bool $isActive): void;

    public function deleteTherapist(int $therapistId): void;

    public function getAll(): Collection;

    public function getFilteredTherapists(FilterTherapistsDTO $dto, int $page = 1): LengthAwarePaginator;

    public function findById(int $id): TherapistProfile;

    /**
     * @return array{total: int, active: int, expiring_soon: int}
     */
    public function stats(): array;

    /**
     * @return array{active_count: int, expiring_seven_days: int}
     */
    public function subscriptionDashboardStats(): array;
}
