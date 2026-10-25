<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Runs every minute. Each practice zone is matched on its own local clock:
 * a therapist's reminder_time means "this time where my practice is", so a
 * Freetown 08:00 batch fires at 08:00 Freetown, not 08:00 Beirut.
 */
final class QueueFixedTimeAppointmentRemindersAction
{
    private const int WINDOW_HOURS = 24;

    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly AppointmentReminderService $reminderService,
        private readonly FeatureAccessService $featureAccessService,
        private readonly IAppointmentClock $clock,
    ) {}

    /**
     * @return array{therapists_matched: int, queued: int, zone_clocks: list<string>, errors: list<string>}
     */
    public function execute(): array
    {
        $instant = $this->clock->storageNow();

        $therapistsMatched = 0;
        $queued = 0;
        $zoneClocks = [];
        $errors = [];

        foreach ($this->fixedTimeStoredZones() as $storedZone) {
            $zone = $this->clock->isValidZone(trim($storedZone)) ? trim($storedZone) : TherapistTimezone::DEFAULT;
            $localNow = $instant->setTimezone($zone);
            $zoneClocks[] = $zone.' '.$localNow->format('H:i');

            $profilesQuery = TherapistProfile::query()
                ->where('reminder_mode', ReminderMode::FixedTime->value)
                ->whereNotNull('reminder_time')
                ->where('timezone', $storedZone);

            $this->constrainReminderTimeToCurrentMinute($profilesQuery, $localNow);
            $this->constrainNotSubscriptionLockedOut($profilesQuery);

            $profiles = $profilesQuery
                ->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))
                ->get(['id', 'user_id', 'timezone', 'reminder_mode', 'reminder_time', 'subscription_ends_at']);

            if ($profiles->isEmpty()) {
                continue;
            }

            $therapistUserIds = $profiles
                ->map(static fn (TherapistProfile $profile): int => (int) $profile->user_id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->values()
                ->all();

            $this->featureAccessService->preloadSubscriptions($therapistUserIds);

            $eligibleUserIds = [];

            foreach ($therapistUserIds as $therapistUserId) {
                if ($this->featureAccessService->hasAutomation($therapistUserId)) {
                    $eligibleUserIds[] = $therapistUserId;
                }
            }

            if ($eligibleUserIds === []) {
                continue;
            }

            $windowEnd = $instant->addHours(self::WINDOW_HOURS);
            $candidatesByTherapist = $this->reminderRepository->findUnsentScheduledBetweenDatesForTherapists(
                $eligibleUserIds,
                $instant->utc()->subDay()->toDateString(),
                $windowEnd->utc()->addDay()->toDateString(),
            );

            $therapistsMatched += count($eligibleUserIds);

            foreach ($eligibleUserIds as $therapistUserId) {
                $candidates = $candidatesByTherapist->get($therapistUserId, new Collection);

                foreach ($this->filterAppointmentsInWindow($candidates, $zone, $instant, $windowEnd) as $appointment) {
                    try {
                        $this->reminderService->queueForFixedTimeBatch($appointment);
                        $queued++;
                    } catch (Throwable $failure) {
                        $errors[] = sprintf(
                            'Failed to queue reminder for appointment %d: %s',
                            (int) $appointment->id,
                            $failure->getMessage(),
                        );
                    }
                }
            }
        }

        return [
            'therapists_matched' => $therapistsMatched,
            'queued' => $queued,
            'zone_clocks' => $zoneClocks,
            'errors' => $errors,
        ];
    }

    /**
     * Raw stored values, so a profile with an unusable zone is still matched
     * (on the default zone's clock) instead of silently skipped.
     *
     * @return list<string>
     */
    private function fixedTimeStoredZones(): array
    {
        return TherapistProfile::query()
            ->where('reminder_mode', ReminderMode::FixedTime->value)
            ->whereNotNull('reminder_time')
            ->distinct()
            ->orderBy('timezone')
            ->pluck('timezone')
            ->map(static fn (mixed $zone): string => (string) $zone)
            ->values()
            ->all();
    }

    /**
     * Unsent scheduled rows whose start, read in the practice zone, is in
     * (now, now + 24h], ordered by start instant.
     *
     * @param  Collection<int, AppointmentSchedule>  $candidates
     * @return Collection<int, AppointmentSchedule>
     */
    private function filterAppointmentsInWindow(
        Collection $candidates,
        string $practiceZone,
        CarbonImmutable $instant,
        CarbonImmutable $windowEnd,
    ): Collection {
        return $candidates
            ->filter(static fn (mixed $appointment): bool => $appointment instanceof AppointmentSchedule)
            ->map(fn (AppointmentSchedule $appointment): array => [
                'appointment' => $appointment,
                'start' => $this->clock->startAt($appointment, $practiceZone)->getTimestamp(),
            ])
            ->filter(static fn (array $row): bool => $row['start'] > $instant->getTimestamp()
                && $row['start'] <= $windowEnd->getTimestamp())
            ->sortBy([
                ['start', 'asc'],
                static fn (array $a, array $b): int => $a['appointment']->id <=> $b['appointment']->id,
            ])
            ->map(static fn (array $row): AppointmentSchedule => $row['appointment'])
            ->values()
            ->toBase();
    }

    /**
     * Match HH:MM regardless of stored seconds (sargable range on reminder_time).
     *
     * @param  Builder<TherapistProfile>  $query
     */
    private function constrainReminderTimeToCurrentMinute(Builder $query, CarbonInterface $localNow): void
    {
        $minuteStart = $localNow->copy()->startOfMinute();
        $minuteEnd = $minuteStart->copy()->addMinute();

        $query->where('reminder_time', '>=', $minuteStart->format('H:i:s'));

        // 23:59 wraps to 00:00 next calendar day — only lower-bound is needed.
        if ($minuteEnd->isSameDay($minuteStart)) {
            $query->where('reminder_time', '<', $minuteEnd->format('H:i:s'));
        }
    }

    /**
     * Hard lockout = subscription_ends_at older than the post-expiry grace window
     * (TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS). Null ends_at is not locked.
     *
     * @param  Builder<TherapistProfile>  $query
     */
    private function constrainNotSubscriptionLockedOut(Builder $query): void
    {
        $lockoutBefore = now()->subDays(TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS);

        $query->where(static function (Builder $inner) use ($lockoutBefore): void {
            $inner->whereNull('subscription_ends_at')
                ->orWhere('subscription_ends_at', '>=', $lockoutBefore);
        });
    }
}
