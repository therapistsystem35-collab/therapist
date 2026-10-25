<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Observers;

use App\Domains\Analytics\Admin\Services\AdminAnalyticsSectionCache;
use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Infrastructure cache-invalidation observer.
 * Bumps the Admin Analytics cache version when a therapist account is created,
 * deleted or restored. Other updates (last seen, profile edits) never bump:
 * they would invalidate every admin's cache every two minutes.
 */
final class TherapistAnalyticsCacheObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private readonly AdminAnalyticsSectionCache $cache,
    ) {}

    public function created(User $user): void
    {
        $this->bump($user);
    }

    /**
     * Accounts are created without a role in memory and then given one through
     * UserService::assignRole(), so "therapist created" usually arrives here as
     * a role change. Only a change to therapist counts; patients and admins
     * created the same way never bump.
     */
    public function updated(User $user): void
    {
        if ($user->wasChanged('role') && $user->isTherapist()) {
            $this->cache->bumpVersion();
        }
    }

    public function deleted(User $user): void
    {
        $this->bump($user);
    }

    public function restored(User $user): void
    {
        $this->bump($user);
    }

    public function forceDeleted(User $user): void
    {
        $this->bump($user);
    }

    private function bump(User $user): void
    {
        if ($user->isTherapist()) {
            $this->cache->bumpVersion();
            AdminDashboardService::forgetCaches();
        }
    }
}
