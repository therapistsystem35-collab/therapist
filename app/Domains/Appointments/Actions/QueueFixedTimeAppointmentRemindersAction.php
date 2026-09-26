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
use App\Domains\Users\Models\User;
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

            $profiles = $profilesQuery
                ->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))
                ->with('user')
                ->get();

            foreach ($profiles as $profile) {
                $therapistUserId = (int) $profile->user_id;
                $user = $profile->user;

                if ($user instanceof User && TherapistSubscriptionGuard::isLockedOut($user)) {
                    continue;
                }

                if (! $this->featureAccessService->hasAutomation($therapistUserId)) {
                    continue;
                }

                $therapistsMatched++;

                foreach ($this->appointmentsInWindow($therapistUserId, $zone, $instant) as $appointment) {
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
     * @return Collection<int, AppointmentSchedule>
     */
    private function appointmentsInWindow(int $therapistUserId, string $practiceZone, CarbonImmutable $instant): Collection
    {
        $windowEnd = $instant->addHours(self::WINDOW_HOURS);

        // A day of slack either side covers every zone offset; the filter is exact.
        $candidates = $this->reminderRepository->findUnsentScheduledBetweenDates(
            $therapistUserId,
            $instant->utc()->subDay()->toDateString(),
            $windowEnd->utc()->addDay()->toDateString(),
        );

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
}
