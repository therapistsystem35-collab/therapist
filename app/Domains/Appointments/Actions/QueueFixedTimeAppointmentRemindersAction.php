<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\CarbonInterface;
use Throwable;

final class QueueFixedTimeAppointmentRemindersAction
{
    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly AppointmentReminderService $reminderService,
        private readonly FeatureAccessService $featureAccessService,
    ) {}

    /**
     * @return array{therapists_matched: int, queued: int, hhmm: string, errors: list<string>}
     */
    public function execute(): array
    {
        $now = now(config('app.timezone'));
        $hhmm = $now->format('H:i');

        $profiles = TherapistProfile::query()
            ->where('reminder_mode', ReminderMode::FixedTime->value)
            ->whereNotNull('reminder_time')
            ->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))
            ->with('user')
            ->get()
            ->filter(fn (TherapistProfile $profile): bool => $this->reminderTimeMatchesMinute(
                $profile->reminder_time,
                $hhmm,
            ));

        $therapistsMatched = 0;
        $queued = 0;
        $errors = [];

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

            $appointments = $this->reminderRepository
                ->findUnsentScheduledForFixedTimeBatch($therapistUserId, $now);

            foreach ($appointments as $appointment) {
                if (! $appointment instanceof AppointmentSchedule) {
                    continue;
                }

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

        return [
            'therapists_matched' => $therapistsMatched,
            'queued' => $queued,
            'hhmm' => $hhmm,
            'errors' => $errors,
        ];
    }

    private function reminderTimeMatchesMinute(mixed $reminderTime, string $hhmm): bool
    {
        $raw = match (true) {
            is_string($reminderTime) => trim($reminderTime),
            $reminderTime instanceof CarbonInterface => $reminderTime->format('H:i:s'),
            default => '',
        };

        if ($raw === '') {
            return false;
        }

        return substr($raw, 0, 5) === $hhmm;
    }
}
