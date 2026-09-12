<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Repositories;

use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ITherapistRepository
{
    public function findById(int $id): TherapistProfile;

    public function find(int $id): ?TherapistProfile;

    /**
     * Admin therapist detail: profile + user + subscriptions/plan for header cards.
     */
    public function findByIdForAdminDetail(int $id): ?TherapistProfile;

    public function findByUserId(int $userId): ?TherapistProfile;

    public function getAll(): Collection;

    /**
     * paginate() is intentional — therapist count is bounded (50–200 max).
     * Admin needs total count + page jumping. cursorPaginate() would remove that.
     */
    public function filterTherapists(FilterTherapistsDTO $dto, int $page = 1): LengthAwarePaginator;

    public function create(User $user, array $profileData): TherapistProfile;

    public function update(TherapistProfile $profile, array $data): TherapistProfile;

    public function updatePanelTheme(TherapistProfile $profile, string $theme): TherapistProfile;

    public function updateReminderDisplayName(int $therapistProfileId, ?string $name): void;

    public function updateReminderTiming(int $therapistProfileId, string $reminderMode, ?string $reminderTime): void;

    public function delete(TherapistProfile $profile): bool;

    /**
     * @return array{total: int, active: int, expiring_soon: int}
     */
    public function countByStatus(): array;

    public function countActiveSubscriptions(): int;

    public function countExpiringInSevenDayWindow(): int;

    public function countExpiredSubscriptions(): int;

    public function countPendingActivation(): int;
}
