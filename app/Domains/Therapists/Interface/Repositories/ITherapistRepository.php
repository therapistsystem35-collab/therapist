<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Repositories;

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface ITherapistRepository
{
    public function findById(int $id): TherapistProfile;

    public function findByUserId(int $userId): ?TherapistProfile;

    public function getAll(): Collection;

    public function create(User $user, array $profileData): TherapistProfile;

    public function update(TherapistProfile $profile, array $data): TherapistProfile;

    public function delete(TherapistProfile $profile): bool;
}
