<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Repositories;

use App\Domains\Therapists\Models\TherapistLocation;
use Illuminate\Database\Eloquent\Collection;

interface ITherapistLocationRepository
{
    public function allForProfile(int $therapistProfileId): Collection;

    public function find(int $id): ?TherapistLocation;

    public function create(int $therapistProfileId, array $data): TherapistLocation;

    public function update(TherapistLocation $location, array $data): TherapistLocation;

    public function delete(TherapistLocation $location): void;

    public function setDefault(TherapistLocation $location): void;

    public function hasFutureAppointments(TherapistLocation $location): bool;
}
