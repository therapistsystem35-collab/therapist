<?php

declare(strict_types=1);

namespace App\Domains\Users\Repositories;

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Interface\Repositories\IUserPresenceRepository;
use App\Domains\Users\Models\User;
use DateTimeInterface;

final class UserPresenceRepository implements IUserPresenceRepository
{
    /**
     * @return array{total: int, therapists: int, patients: int, admins: int}
     */
    public function countSeenSince(DateTimeInterface $since): array
    {
        $counts = User::query()
            ->where('last_seen_at', '>=', $since)
            ->selectRaw('role, COUNT(*) as aggregate')
            ->groupBy('role')
            ->pluck('aggregate', 'role');

        $admins = (int) ($counts[UserRole::Admin->value] ?? 0);
        $therapists = (int) ($counts[UserRole::Therapist->value] ?? 0);
        $patients = (int) ($counts[UserRole::Patient->value] ?? 0);

        return [
            'total' => $admins + $therapists + $patients,
            'therapists' => $therapists,
            'patients' => $patients,
            'admins' => $admins,
        ];
    }
}
