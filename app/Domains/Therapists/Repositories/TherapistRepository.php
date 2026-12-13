<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Core\Support\NameSearchService;
use App\Domains\Subscriptions\Support\SubscriptionPlanState;
use App\Domains\Subscriptions\Support\SubscriptionExpiryNotificationWindow;
use App\Domains\Therapists\DTO\FilterTherapistsDTO;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class TherapistRepository
{
    public function __construct(
        private readonly NameSearchService $nameSearchService,
    ) {}

    public function findById(int $id): TherapistProfile
    {
        return TherapistProfile::query()->findOrFail($id);
    }

    public function find(int $id): ?TherapistProfile
    {
        return TherapistProfile::query()->find($id);
    }

    public function findByIdForAdminDetail(int $id): ?TherapistProfile
    {
        return TherapistProfile::query()
            ->with([
                'user',
                'user.subscriptions.plan',
            ])
            ->find($id);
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

    public function filterTherapists(FilterTherapistsDTO $dto, int $page = 1): LengthAwarePaginator
    {
        $query = TherapistProfile::query()
            ->withLinkedUser()
            ->with([
                'user',
                'user.subscriptions.plan',
            ])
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
            ->when($dto->endingWithin !== null && $dto->endingWithin !== '', function ($query) use ($dto): void {
                [$from, $to] = $this->subscriptionEndingRange($dto->endingWithin);

                $query->whereNotNull('subscription_ends_at')
                    ->whereBetween('subscription_ends_at', [$from, $to]);
            })
            ->when($dto->planState !== null, fn ($query) => SubscriptionPlanState::filter($query, $dto->planState));

        if ($dto->search !== null && $dto->search !== '') {
            $term = $dto->search;
            $like = '%'.$term.'%';
            $nameTier = null;

            foreach ([1, 2, 3] as $tier) {
                $probe = clone $query;
                $probe->whereHas('user', function ($userQuery) use ($term, $tier): void {
                    $this->nameSearchService->applyTier(
                        $userQuery,
                        '',
                        $term,
                        includeMiddleName: true,
                        tier: $tier,
                    );
                });

                if ($probe->exists()) {
                    $nameTier = $tier;
                    break;
                }
            }

            $query->whereHas('user', function ($userQuery) use ($term, $like, $nameTier): void {
                $userQuery->where(function ($inner) use ($term, $like, $nameTier): void {
                    if ($nameTier !== null) {
                        $this->nameSearchService->applyTier(
                            $inner,
                            '',
                            $term,
                            includeMiddleName: true,
                            tier: $nameTier,
                        );
                    }

                    $inner->orWhereRaw('LOWER(email) LIKE LOWER(?)', [$like]);
                });
            });

            if ($nameTier !== null && $nameTier >= 2) {
                $query->join('users as name_search_users', 'name_search_users.id', '=', 'therapist_profiles.user_id');
                $this->nameSearchService->applyScoreOrdering(
                    $query,
                    'name_search_users.',
                    $term,
                    includeMiddleName: true,
                );
                $query->select('therapist_profiles.*');
            }
        }

        return $query
            ->orderBy('therapist_profiles.id', 'desc')
            ->paginate(perPage: 10, page: max(1, $page));
    }

    /**
     * Resolve the [from, to] datetime window for a subscription-ending filter.
     * The window always starts at the beginning of today so already-expired
     * rows from earlier in the period are excluded.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function subscriptionEndingRange(string $endingWithin): array
    {
        $from = Carbon::now()->startOfDay();

        $to = match ($endingWithin) {
            'today' => Carbon::now()->endOfDay(),
            'week' => Carbon::now()->endOfWeek(),
            'month' => Carbon::now()->endOfMonth(),
            default => Carbon::now()->endOfDay(),
        };

        return [$from, $to];
    }

    public function create(User $user, array $profileData): TherapistProfile
    {
        return $user->therapistProfile()->create($profileData);
    }

    /**
     * Locks the profile row and re-reads it into `$profile`. Everything that moves the end date calls
     * this first, inside its transaction, so two writers cannot both work from the same old date.
     */
    public function lockForUpdate(TherapistProfile $profile): TherapistProfile
    {
        $current = TherapistProfile::query()->lockForUpdate()->findOrFail($profile->getKey());
        $profile->setRawAttributes($current->getAttributes(), true);

        return $profile;
    }

    public function update(TherapistProfile $profile, array $data): TherapistProfile
    {
        $profile->update($data);

        return $profile->fresh();
    }

    public function updatePanelTheme(TherapistProfile $profile, string $theme): TherapistProfile
    {
        $profile->forceFill([
            'panel_theme' => $theme,
        ])->save();

        return $profile->fresh();
    }

    public function updateReminderDisplayName(int $therapistProfileId, ?string $name): void
    {
        TherapistProfile::query()
            ->whereKey($therapistProfileId)
            ->update(['reminder_display_name' => $name]);
    }

    public function updateReminderTiming(int $therapistProfileId, string $reminderMode, ?string $reminderTime): void
    {
        TherapistProfile::query()
            ->whereKey($therapistProfileId)
            ->update([
                'reminder_mode' => $reminderMode,
                'reminder_time' => $reminderTime,
            ]);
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
            ->whereNotNull('subscription_ends_at')
            ->whereBetween('subscription_ends_at', [
                now()->startOfDay(),
                now()->addDays(30)->endOfDay(),
            ])
            ->count();

        return [
            'total' => $total,
            'active' => $active,
            'expiring_soon' => $expiringSoon,
            'states' => collect(SubscriptionPlanState::FILTERABLE)->mapWithKeys(static fn (string $state): array => [
                $state => SubscriptionPlanState::filter(TherapistProfile::query()->withLinkedUser(), $state)->count(),
            ])->all(),
        ];
    }

    public function countActiveSubscriptions(): int
    {
        return TherapistProfile::query()
            ->withLinkedUser()
            ->whereNotNull('subscription_ends_at')
            ->where('subscription_ends_at', '>', now())
            ->count();
    }

    public function countExpiringInSevenDayWindow(): int
    {
        [$windowStart, $windowEnd] = SubscriptionExpiryNotificationWindow::sevenDayWindowBounds();

        return TherapistProfile::query()
            ->whereNotNull('subscription_ends_at')
            ->whereBetween('subscription_ends_at', [$windowStart, $windowEnd])
            ->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))
            ->count();
    }

    public function countExpiredSubscriptions(): int
    {
        return TherapistProfile::query()
            ->withLinkedUser()
            ->whereNotNull('subscription_ends_at')
            ->where('subscription_ends_at', '<=', now())
            ->count();
    }

    public function countPendingActivation(): int
    {
        return TherapistProfile::query()
            ->withLinkedUser()
            ->whereHas('user', fn ($query) => $query->whereNull('account_claimed_at'))
            ->count();
    }
}
