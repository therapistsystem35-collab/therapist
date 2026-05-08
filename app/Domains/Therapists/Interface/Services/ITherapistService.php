<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Services;

use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Database\Eloquent\Collection;

interface ITherapistService
{
    public function createTherapist(CreateTherapistDTO $dto): TherapistProfile;

    public function updateTherapist(int $therapistId, UpdateTherapistDTO $dto): TherapistProfile;

    public function toggleTherapistStatus(int $therapistId, bool $isActive): void;

    public function deleteTherapist(int $therapistId): void;

    public function getAll(): Collection;

    public function findById(int $id): TherapistProfile;
}
