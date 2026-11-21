<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentReminderTemplateResolver;
use App\Domains\Appointments\Support\ReminderMessageLogGuard;
use App\Domains\Appointments\Support\ReminderMessageSnapshot;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;

/**
 * A reminder was skipped before anything was handed to the channel, because the patient turned
 * reminders off or has no number to send to. The log gets one not-sent row for it, with the
 * appointment snapshot and no phone or text, so the skip shows up next to sent reminders.
 *
 * The job's open row is closed instead when there is one (a deferred send). No second row is
 * written while one with the same reason exists for the same appointment date and time, so
 * repeated skips (create, reschedule, re-arms, the batch, the job) leave one row.
 */
final class RecordReminderMessageNotSentAction
{
    public const string REASON_OPTED_OUT = 'opted_out';

    public const string REASON_NO_CONTACT = 'no_contact';

    public function __construct(
        private readonly IAppointmentReminderMessageRepository $messages,
        private readonly AppointmentReminderTemplateResolver $templateResolver,
        private readonly CloseReminderMessageAction $closeMessage,
    ) {}

    /**
     * @param  Closure(): ?TherapistLocation  $location  resolved inside the log guard, so a lookup failure is swallowed too
     */
    public function execute(AppointmentSchedule $appointment, Closure $location, string $reason, ?string $jobId = null): void
    {
        ReminderMessageLogGuard::attempt('not_sent', function () use ($appointment, $location, $reason, $jobId): void {
            $appointmentId = (int) $appointment->id;

            if ($jobId !== null && $this->messages->findOpenForJob($appointmentId, $jobId) !== null) {
                $this->closeMessage->execute($appointmentId, $jobId, $reason);

                return;
            }

            $snapshot = ReminderMessageSnapshot::of($appointment, $location());

            if ($this->messages->hasNotSent($appointmentId, $reason, $snapshot['appointment_date'], $snapshot['appointment_time'])) {
                return;
            }

            $now = CarbonImmutable::now();
            $message = new AppointmentReminderMessage([
                ...$snapshot,
                'correlation_id' => (string) Str::uuid(),
                'source' => AppointmentReminderMessage::SOURCE_LIVE,
                'job_id' => $jobId,
                'provider' => WhatsAppProvider::META,
                'template' => $this->templateResolver->resolve($appointment->location_type)->templateName,
                'language' => WhatsAppTemplate::LANGUAGE,
                'attempts' => 0,
                'occurred_at' => $now,
                'closed_at' => $now,
                'closed_reason' => $reason,
            ]);

            ReminderMessageStatusResolver::refresh($message);
            $this->messages->save($message);

            $this->messages->appendEvent($message, hash('sha256', $message->correlation_id.'|closed'), [
                'type' => ReminderMessageEventType::NotSent,
                'occurred_at' => $now,
                'received_at' => $now,
                'detail' => ['reason' => $reason, 'final' => true],
            ]);
        });
    }
}
