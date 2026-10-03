<?php

declare(strict_types=1);

namespace App\Domains\Users\Repositories;

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use DateTimeInterface;
use Illuminate\Support\Collection;

final class UserPresenceRepository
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

    /**
     * @return Collection<int, User>
     */
    public function listTherapistsSeenSince(DateTimeInterface $since): Collection
    {
        return User::query()
            ->where('role', UserRole::Therapist)
            ->where('last_seen_at', '>=', $since)
            ->select(['id', 'first_name', 'middle_name', 'last_name', 'last_seen_at'])
            ->orderByDesc('last_seen_at')
            ->get();
    }

    /**
     * @param  list<int>  $ids
     * @return list<string>
     */
    public function listTherapistNamesByIds(array $ids): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0,
        )));

        if ($normalized === []) {
            return [];
        }

        return User::query()
            ->where('role', UserRole::Therapist)
            ->whereIn('id', $normalized)
            ->select(['id', 'first_name', 'middle_name', 'last_name'])
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->map(static fn (User $user): string => $user->fullName() ?? '')
            ->filter(static fn (string $name): bool => $name !== '')
            ->values()
            ->all();
    }
}
