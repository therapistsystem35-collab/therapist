<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Subscriptions\Interface\Services\IFeatureAccessService;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Illuminate\Console\Command;
use Throwable;

final class SendFixedTimeAppointmentRemindersCommand extends Command
{
    protected $signature = 'theralink:send-fixed-time-appointment-reminders';

    protected $description = 'Queues WhatsApp appointment reminders for therapists on a fixed daily time for appointments starting within the next 24 hours.';

    public function __construct(
        private readonly IAppointmentReminderRepository $reminderRepository,
        private readonly IAppointmentReminderService $reminderService,
        private readonly IFeatureAccessService $featureAccessService,
    ) {
        parent::__construct();
    }

    public function handle(): int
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
                    $this->error(sprintf(
                        'Failed to queue reminder for appointment %d: %s',
                        (int) $appointment->id,
                        $failure->getMessage(),
                    ));
                }
            }
        }

        $this->info(sprintf(
            'Matched %d fixed-time therapist(s) at %s; queued %d reminder(s).',
<<<<<<< HEAD
            $result['therapists_matched'],
            $result['zone_clocks'] !== [] ? implode(', ', $result['zone_clocks']) : 'no fixed-time zones',
            $result['queued'],
=======
            $therapistsMatched,
            $hhmm,
            $queued,
>>>>>>> wip/rescue-20260925
        ));

        return self::SUCCESS;
    }

    private function reminderTimeMatchesMinute(mixed $reminderTime, string $hhmm): bool
    {
        $raw = match (true) {
            is_string($reminderTime) => trim($reminderTime),
            $reminderTime instanceof \Carbon\CarbonInterface => $reminderTime->format('H:i:s'),
            default => '',
        };

        if ($raw === '') {
            return false;
        }

        return substr($raw, 0, 5) === $hhmm;
    }
}
