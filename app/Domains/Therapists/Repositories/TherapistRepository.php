<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;

class TherapistRepository implements ITherapistRepository
{
    public function findById(int $id): TherapistProfile
    {
        return TherapistProfile::query()->findOrFail($id);
    }

    public function findByUserId(int $userId): ?TherapistProfile
    {
        return TherapistProfile::where('user_id', $userId)->first();
    }

    public function getAll(): Collection
    {
        return TherapistProfile::with('user')->get();
    }

    public function create(User $user, array $profileData): TherapistProfile
    {
        return $user->therapistProfile()->create($profileData);
    }

    public function update(TherapistProfile $profile, array $data): TherapistProfile
    {
        $profile->update($data);

        return $profile->fresh();
    }

    public function delete(TherapistProfile $profile): bool
    {
        return $profile->delete();
    }
}
