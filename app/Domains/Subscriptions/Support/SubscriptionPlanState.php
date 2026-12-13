<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Where a therapist's plan stands: active, expiring (within a week), grace, read only, cancelled
 * with time left, or none. One definition for the admin's rows, filter and counts.
 */
final class SubscriptionPlanState
{
    public const array FILTERABLE = ['active', 'expiring', 'grace', 'read_only', 'cancelled'];

    private const int EXPIRING_DAYS = 7;

    /**
     * `days` is the time left (grace days left while in grace), or days since the end when read only.
     *
     * @return array{state: string, days: int|null}
     */
    public static function of(?Carbon $endsAt, bool $cancelled): array
    {
        if ($endsAt === null) {
            return ['state' => 'none', 'days' => null];
        }

        $now = now();
        $days = static fn (Carbon $from, Carbon $to): float => ($to->getTimestamp() - $from->getTimestamp()) / 86400;

        if ($endsAt->lt($now)) {
            $graceEndsAt = $endsAt->copy()->addDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS);

            return $now->lte($graceEndsAt)
                ? ['state' => 'grace', 'days' => (int) ceil($days($now, $graceEndsAt))]
                : ['state' => 'read_only', 'days' => (int) floor($days($endsAt, $now))];
        }

        $left = (int) ceil($days($now, $endsAt));

        return ['state' => match (true) {
            $cancelled => 'cancelled',
            $endsAt->lte($now->copy()->addDays(self::EXPIRING_DAYS)) => 'expiring',
            default => 'active',
        }, 'days' => $left];
    }

    /** Narrows a therapist profile query to one of FILTERABLE. */
    public static function filter(Builder $profiles, string $state): Builder
    {
        $now = now();
        $graceStart = $now->copy()->subDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS);
        $weekAhead = $now->copy()->addDays(self::EXPIRING_DAYS);
        $cancelled = static fn ($query) => $query->selectRaw('1')
            ->from((new Subscription)->getTable().' as latest')
            ->whereColumn('latest.therapist_id', 'therapist_profiles.user_id')
            ->whereNotNull('latest.plan_id')
            ->where('latest.status', SubscriptionStatus::Cancelled->value)
            ->whereNotExists(static fn ($newer) => $newer->selectRaw('1')
                ->from((new Subscription)->getTable().' as newer')
                ->whereColumn('newer.therapist_id', 'latest.therapist_id')
                ->whereNotNull('newer.plan_id')
                ->whereColumn('newer.id', '>', 'latest.id'));

        return match ($state) {
            'active' => $profiles->where('subscription_ends_at', '>', $weekAhead)->whereNotExists($cancelled),
            'expiring' => $profiles->where('subscription_ends_at', '>=', $now)->where('subscription_ends_at', '<=', $weekAhead)->whereNotExists($cancelled),
            'cancelled' => $profiles->where('subscription_ends_at', '>=', $now)->whereExists($cancelled),
            'grace' => $profiles->where('subscription_ends_at', '<', $now)->where('subscription_ends_at', '>=', $graceStart),
            'read_only' => $profiles->where('subscription_ends_at', '<', $graceStart),
            default => $profiles,
        };
    }
}
