<?php

declare(strict_types=1);

namespace App\Domains\TherapistLeads\Repositories\Contracts;

use App\Domains\TherapistLeads\DTOs\CreateTherapistLeadData;
use App\Domains\TherapistLeads\DTOs\TherapistLeadFilterData;
use App\Domains\TherapistLeads\DTOs\UpdateTherapistLeadData;
use App\Domains\TherapistLeads\Models\TherapistLead;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ITherapistLeadRepository
{
    public function paginate(
        TherapistLeadFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator;

    public function find(int $id): ?TherapistLead;

    public function existsByPhoneDigits(string $phoneDigits, ?int $excludeLeadId = null): bool;

    public function create(
        CreateTherapistLeadData $data,
        string $normalizedPhone,
        string $phoneDigits,
        ?\DateTimeInterface $lastContactedAt,
    ): TherapistLead;

    public function update(
        TherapistLead $lead,
        UpdateTherapistLeadData $data,
        string $normalizedPhone,
        string $phoneDigits,
        ?\DateTimeInterface $lastContactedAt,
    ): TherapistLead;

    public function delete(int $id): bool;
}
