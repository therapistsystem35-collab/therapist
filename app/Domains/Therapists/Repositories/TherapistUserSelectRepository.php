<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Core\Support\Like;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class TherapistUserSelectRepository
{
    /**
     * Soft cap for admin select / combobox lists (SQL LIMIT + ORDER BY).
     * Typeahead ({@see suggestTherapistsForAdminFilter}) covers the long tail.
     */
    public const int SELECT_LIST_MAX = 200;

    /**
     * @return list<array{user_id: int, label: string}>
     */
    public function allTherapistsForAdminSelectOrderedByLabel(?int $includeUserId = null): array
    {
        $profiles = $this->profilesForSelectQuery()
            ->with(['user:id,first_name,middle_name,last_name,email'])
            ->orderBy('users.first_name')
            ->orderBy('users.last_name')
            ->orderBy('therapist_profiles.user_id')
            ->limit(self::SELECT_LIST_MAX)
            ->get(['therapist_profiles.*']);

        return $this->mapUserIdLabelRows($profiles, $includeUserId);
    }

    /**
     * @return list<array{user_id: int, label: string}>
     */
    public function activeTherapistsForAdminSelectOrderedByLabel(?int $includeUserId = null): array
    {
        $profiles = $this->profilesForSelectQuery()
            ->with(['user:id,first_name,middle_name,last_name,email,is_active,role'])
            ->where('users.is_active', true)
            ->where('users.role', UserRole::Therapist->value)
            ->orderBy('users.first_name')
            ->orderBy('users.last_name')
            ->orderBy('therapist_profiles.user_id')
            ->limit(self::SELECT_LIST_MAX)
            ->get(['therapist_profiles.*']);

        return $this->mapUserIdLabelRows($profiles, $includeUserId);
    }

    /**
     * @return list<array{profile_id: int, name: string, type: mixed, email: string, phone: string}>
     */
    public function activeTherapistsForPatientAssignCombobox(?int $includeProfileId = null): array
    {
        $profiles = $this->profilesForSelectQuery()
            ->with(['user:id,first_name,middle_name,last_name,email,phone,is_active,role'])
            ->where('users.is_active', true)
            ->where('users.role', UserRole::Therapist->value)
            ->orderBy('users.first_name')
            ->orderBy('users.last_name')
            ->orderBy('therapist_profiles.id')
            ->limit(self::SELECT_LIST_MAX)
            ->get(['therapist_profiles.*']);

        if ($includeProfileId !== null && $includeProfileId > 0
            && ! $profiles->contains(static fn (TherapistProfile $p): bool => (int) $p->id === $includeProfileId)
        ) {
            $extra = TherapistProfile::query()
                ->with(['user:id,first_name,middle_name,last_name,email,phone,is_active,role'])
                ->whereKey($includeProfileId)
                ->first();

            if ($extra !== null) {
                $profiles->push($extra);
            }
        }

        return $profiles
            ->map(static function (TherapistProfile $profile): array {
                $user = $profile->user;
                $name = trim($user?->fullName() ?? '');

                return [
                    'profile_id' => (int) $profile->id,
                    'name' => $name !== '' ? $name : '—',
                    'type' => $profile->type?->value,
                    'email' => (string) ($user?->email ?? ''),
                    'phone' => (string) ($user?->phone ?? ''),
                ];
            })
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

    /**
     * The full name of the therapist user `$userId` (`Therapist #id` when it is blank); null when no such therapist.
     */
    public function therapistNameForUserId(int $userId): ?string
    {
        $user = User::query()
            ->whereKey($userId)
            ->where('role', UserRole::Therapist->value)
            ->first(['id', 'first_name', 'middle_name', 'last_name']);

        if ($user === null) {
            return null;
        }

        $name = trim($user->fullName());

        return $name !== '' ? $name : 'Therapist #'.$userId;
    }

    public function isActiveTherapistUser(int $userId): bool
    {
        return $userId > 0 && User::query()
            ->whereKey($userId)
            ->where('is_active', true)
            ->where('role', UserRole::Therapist->value)
            ->exists();
    }

    public function suggestTherapistsForAdminFilter(string $term, int $limit = 8): array
    {
        if ($term === '') {
            return [];
        }

        $like = Like::contains(strtolower($term));
        $phoneLike = Like::contains($term);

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
                    'user_id' => (int) $profile->user_id,
                    'encrypted_id' => encrypt((int) $profile->id),
                    'name' => $name !== '' ? $name : '—',
                    'type' => $profile->type?->value,
                ];
            })
            ->values()
            ->all();
    }

    private function profilesForSelectQuery(): Builder
    {
        return TherapistProfile::query()
            ->join('users', 'users.id', '=', 'therapist_profiles.user_id')
            ->whereNull('users.deleted_at');
    }

    /**
     * @param  Collection<int, TherapistProfile>  $profiles
     * @return list<array{user_id: int, label: string}>
     */
    private function mapUserIdLabelRows(Collection $profiles, ?int $includeUserId): array
    {
        if ($includeUserId !== null && $includeUserId > 0
            && ! $profiles->contains(static fn (TherapistProfile $p): bool => (int) $p->user_id === $includeUserId)
        ) {
            $extra = TherapistProfile::query()
                ->with(['user:id,first_name,middle_name,last_name,email'])
                ->where('user_id', $includeUserId)
                ->first();

            if ($extra !== null) {
                $profiles->push($extra);
            }
        }

        return $profiles
            ->map(static function (TherapistProfile $profile): array {
                $user = $profile->user;
                $name = $user?->fullName() ?? '';
                $email = $user?->email ?? '';
                $label = $name !== '' && $email !== ''
                    ? $name.' · '.$email
                    : ($email !== '' ? $email : 'User #'.$profile->user_id);

                return [
                    'user_id' => (int) $profile->user_id,
                    'label' => $label,
                ];
            })
            ->values()
            ->all();
    }
}
