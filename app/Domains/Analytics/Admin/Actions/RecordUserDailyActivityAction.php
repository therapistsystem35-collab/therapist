<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Actions;

use App\Core\Analytics\Support\AnalyticsPeriodResolver;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Analytics\Admin\Interface\Repositories\IUserDailyActivityRepository;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Records that a therapist was seen today (Beirut date). A cache guard keeps
 * this to one write per user per day. It must never break a request.
 */
final class RecordUserDailyActivityAction
{
    public function __construct(
        private readonly IUserDailyActivityRepository $repository,
    ) {}

    public function execute(User $user): void
    {
        if (! $user->isTherapist()) {
            return;
        }

        try {
            $now = CarbonImmutable::now(AnalyticsPeriodResolver::PLATFORM_TIMEZONE);
            $date = $now->toDateString();

            if (! Cache::add('user-daily-activity:'.$user->id.':'.$date, 1, $now->endOfDay()->addMinutes(5))) {
                return;
            }

            $this->repository->record((int) $user->id, $date, $now->setTimezone((string) config('app.timezone')));
        } catch (\Throwable $exception) {
            try {
                SystemErrorReporter::report('analytics.daily_activity_failed', 'warning', [
                    'user_id' => (int) $user->id,
                ], $exception);
            } catch (\Throwable) {
                // Reporting must never throw.
            }
        }
    }
}
