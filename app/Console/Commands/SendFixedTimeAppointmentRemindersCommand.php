<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Actions\QueueFixedTimeAppointmentRemindersAction;
use Illuminate\Console\Command;

final class SendFixedTimeAppointmentRemindersCommand extends Command
{
    protected $signature = 'theralink:send-fixed-time-appointment-reminders';

    protected $description = 'Queues WhatsApp appointment reminders for therapists on a fixed daily time for appointments starting within the next 24 hours.';

    public function handle(QueueFixedTimeAppointmentRemindersAction $action): int
    {
        $result = $action->execute();

        foreach ($result['errors'] as $error) {
            $this->error($error);
        }

        $this->info(sprintf(
            'Matched %d fixed-time therapist(s) at %s; queued %d reminder(s).',
            $result['therapists_matched'],
            $result['zone_clocks'] !== [] ? implode(', ', $result['zone_clocks']) : 'no fixed-time zones',
            $result['queued'],
        ));

        return self::SUCCESS;
    }
}
