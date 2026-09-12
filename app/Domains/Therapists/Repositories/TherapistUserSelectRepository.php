<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Domains\Therapists\Interface\Repositories\ITherapistUserSelectRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Presenters\UserNamePresenter;
use Illuminate\Database\Eloquent\Collection;

class TherapistUserSelectRepository implements ITherapistUserSelectRepository
{
    public function allTherapistsForAdminSelectOrderedByLabel(): array
    {
        /** @var Collection<int, TherapistProfile> $profiles */
        $profiles = TherapistProfile::query()
            ->with(['user:id,first_name,middle_name,last_name,email'])
            ->get();

        return $profiles
            ->map(static function (TherapistProfile $profile): array {
                $user = $profile->user;
                $name = UserNamePresenter::format($user);
                $email = $user?->email ?? '';
                $label = $name !== '' && $email !== ''
                    ? $name.' · '.$email
                    : ($email !== '' ? $email : 'User #'.$profile->user_id);

                return [
                    'user_id' => (int) $profile->user_id,
                    'label' => $label,
                ];
            })
            ->sortBy(static fn (array $row): string => $row['label'], SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    public function activeTherapistsForAdminSelectOrderedByLabel(): array
    {
        /** @var Collection<int, TherapistProfile> $profiles */
        $profiles = TherapistProfile::query()
            ->with(['user:id,first_name,middle_name,last_name,email,is_active,role'])
            ->whereHas('user', function ($query): void {
                $query
                    ->where('is_active', true)
                    ->where('role', UserRole::Therapist->value);
            })
            ->get();

        return $profiles
            ->map(static function (TherapistProfile $profile): array {
                $user = $profile->user;
                $name = UserNamePresenter::format($user);
                $email = $user?->email ?? '';
                $label = $name !== '' && $email !== ''
                    ? $name.' · '.$email
                    : ($email !== '' ? $email : 'User #'.$profile->user_id);

                return [
                    'user_id' => (int) $profile->user_id,
                    'label' => $label,
                ];
            })
            ->sortBy(static fn (array $row): string => $row['label'], SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    public function activeTherapistsForPatientAssignCombobox(): array
    {
        /** @var Collection<int, TherapistProfile> $profiles */
        $profiles = TherapistProfile::query()
            ->with(['user:id,first_name,middle_name,last_name,email,phone,is_active,role'])
            ->whereHas('user', function ($query): void {
                $query
                    ->where('is_active', true)
                    ->where('role', UserRole::Therapist->value);
            })
            ->get();

        return $profiles
            ->map(static function (TherapistProfile $profile): array {
                $user = $profile->user;
                $name = trim(UserNamePresenter::format($user));

                return [
                    'profile_id' => (int) $profile->id,
                    'name' => $name !== '' ? $name : '—',
                    'type' => $profile->type?->value,
                    'email' => (string) ($user?->email ?? ''),
                    'phone' => (string) ($user?->phone ?? ''),
                ];
            })
            ->sortBy(static fn (array $row): string => $row['name'], SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    public function userIdForProfileId(int $profileId): ?int
    {
        if ($profileId <= 0) {
            return null;
        }

        $userId = TherapistProfile::query()
            ->whereKey($profileId)
            ->value('user_id');

        if ($userId === null) {
            return null;
        }

        $resolved = (int) $userId;

        return $resolved > 0 ? $resolved : null;
    }

    public function suggestTherapistsForAdminFilter(string $term, int $limit = 8): array
    {
        if ($term === '') {
            return [];
        }

        $like = '%'.strtolower($term).'%';
        $phoneLike = '%'.$term.'%';

        $rows = TherapistProfile::withoutGlobalScopes()
            ->with('user')
            ->join('users', 'users.id', '=', 'therapist_profiles.user_id')
            ->where(function ($q) use ($like, $phoneLike): void {
                $q->whereRaw('LOWER(users.first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(users.last_name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE ?", [$like])
                    ->orWhere('users.phone', 'like', $phoneLike);
            })
            ->orderBy('users.first_name')
            ->select('therapist_profiles.*')
            ->limit($limit)
            ->get();

        return $rows
            ->map(static function (TherapistProfile $profile): array {
                $user = $profile->user;
                $name = trim(($user?->first_name ?? '').' '.($user?->last_name ?? ''));

                return [
                    'profile_id' => (int) $profile->id,
                    'encrypted_id' => encrypt((int) $profile->id),
                    'name' => $name !== '' ? $name : '—',
                    'type' => $profile->type?->value,
                ];
            })
            ->values()
            ->all();
    }
}
