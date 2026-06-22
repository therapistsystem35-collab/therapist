<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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
        return TherapistProfile::query()
            ->withLinkedUser()
            ->with('user')
            ->get();
    }

    public function filterTherapists(FilterTherapistsDTO $dto): LengthAwarePaginator
    {
        return TherapistProfile::query()
            ->withLinkedUser()
            ->with([
                'user',
                'user.subscriptions.plan',
            ])
            ->when($dto->search !== null && $dto->search !== '', function ($query) use ($dto): void {
                $term = $dto->search;
                $query->whereHas('user', function ($userQuery) use ($term): void {
                    $userQuery->where(function ($inner) use ($term): void {
                        $inner->where('first_name', 'like', '%'.$term.'%')
                            ->orWhere('middle_name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhere('email', 'like', '%'.$term.'%');
                    });
                });
            })
            ->when($dto->status !== null && $dto->status !== '', function ($query) use ($dto): void {
                if ($dto->status === 'active') {
                    $query->whereHas('user', fn ($userQuery) => $userQuery->where('is_active', true));
                } elseif ($dto->status === 'suspended') {
                    $query->whereHas('user', fn ($userQuery) => $userQuery->where('is_active', false));
                }
            })
            ->when($dto->planId !== null, function ($query) use ($dto): void {
                $query->whereHas('user.subscriptions', function ($subQuery) use ($dto): void {
                    $subQuery->where('plan_id', $dto->planId);
                });
            })
            ->orderBy('id', 'desc')
            ->paginate(10);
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

    public function countByStatus(): array
    {
        $total = TherapistProfile::query()->withLinkedUser()->count();

        $active = TherapistProfile::query()
            ->withLinkedUser()
            ->whereHas('user', fn ($userQuery) => $userQuery->where('is_active', true))
            ->count();

        $expiringSoon = TherapistProfile::query()
            ->withLinkedUser()
            ->whereHas('user', fn ($userQuery) => $userQuery->where('is_active', true))
            ->whereHas('user.subscriptions', function ($subscriptionQuery): void {
                $subscriptionQuery
                    ->whereBetween('end_date', [
                        now()->toDateString(),
                        now()->addDays(30)->toDateString(),
                    ]);
            })
            ->count();

        return [
            'total' => $total,
            'active' => $active,
            'expiring_soon' => $expiringSoon,
        ];
    }
}
