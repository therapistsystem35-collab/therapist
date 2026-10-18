<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Actions;

use App\Core\Analytics\Support\AnalyticsPeriodResolver;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Analytics\Admin\Interface\Repositories\IUserActivityHoursRepository;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * Counts one more hit in the therapist's current hour, in their practice time
 * zone (Asia/Beirut when unset or invalid). Called from the existing throttled
 * last-seen write, so it adds no write path of its own. Never throws.
 */
final class RecordUserActivityHourAction
{
    public function __construct(
        private readonly IUserActivityHoursRepository $repository,
    ) {}

    public function execute(User $user): void
    {
        if (! $user->isTherapist()) {
            return;
        }

        try {
            $now = CarbonImmutable::now($this->practiceTimezone($user));

            $this->repository->record((int) $user->id, $now->toDateString(), (int) $now->format('G'));
        } catch (\Throwable $exception) {
            try {
                SystemErrorReporter::report('analytics.activity_hour_failed', 'warning', ['user_id' => (int) $user->id], $exception);
            } catch (\Throwable) {
                // Reporting must never throw.
            }
        }
    }

    private function practiceTimezone(User $user): string
    {
        $zone = (string) ($user->therapistProfile?->timezone ?? '');

        return $zone !== '' && in_array($zone, \DateTimeZone::listIdentifiers(), true)
            ? $zone
            : AnalyticsPeriodResolver::PLATFORM_TIMEZONE;
    }
}
