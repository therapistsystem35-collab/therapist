<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Services;

use App\Domains\Therapists\DTO\TherapistLocationData;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface ITherapistLocationService
{
    public function allForProfile(int $therapistProfileId): Collection;

    public function find(int $id): ?TherapistLocation;

    public function locationsForTherapistUser(User $therapistUser): Collection;

    public function defaultLocationForTherapistUser(User $therapistUser): ?TherapistLocation;

    public function create(int $therapistProfileId, TherapistLocationData $data): TherapistLocation;

    public function update(TherapistLocation $location, TherapistLocationData $data): TherapistLocation;

    public function delete(TherapistLocation $location): void;

    public function setDefault(TherapistLocation $location): TherapistLocation;
}
