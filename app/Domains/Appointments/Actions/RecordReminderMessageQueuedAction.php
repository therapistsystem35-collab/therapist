<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Core\Logging\LogRedactor;
use App\Domains\Appointments\DTO\AppointmentReminderRecipientData;
use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\ReminderMessageLogGuard;
use App\Domains\Appointments\Support\ReminderMessageSnapshot;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Automation\Support\WhatsAppRecipientNumber;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * A reminder job is about to hand its message to the channel. Creates the reminder's log row with
 * snapshots of who it is from and to, or reuses the job's open row when this is a deferred or
 * retried run of the same job. Returns the correlation id for MessageData, or null when the log
 * could not be written (the send goes ahead regardless).
 */
final class RecordReminderMessageQueuedAction
{
    public function __construct(
        private readonly IAppointmentReminderMessageRepository $messages,
        private readonly WhatsAppRecipientNumber $recipientNumber,
    ) {}

    public function execute(
        AppointmentSchedule $appointment,
        AppointmentReminderRecipientData $recipient,
        WhatsAppTemplateMessage $template,
        ?TherapistLocation $location,
        string $jobId,
        int $attempt,
    ): ?string {
        return ReminderMessageLogGuard::attempt('queued', function () use ($appointment, $recipient, $template, $location, $jobId, $attempt): string {
            $now = CarbonImmutable::now();
            $open = $this->messages->findOpenForJob((int) $appointment->id, $jobId);

            if ($open !== null) {
                $open->attempts = max($open->attempts + 1, $attempt);
                $this->messages->save($open);

                return (string) $open->correlation_id;
            }

            $message = $this->messages->create([
                ...$this->snapshot($appointment, $recipient, $location),
                'correlation_id' => (string) Str::uuid(),
                'source' => AppointmentReminderMessage::SOURCE_LIVE,
                'job_id' => $jobId,
                'provider' => WhatsAppProvider::META,
                'template' => $template->template->metaName(),
                'language' => $template->language,
                'status' => ReminderMessageStatus::Queued,
                'attempts' => max(1, $attempt),
                'occurred_at' => $now,
                'queued_at' => $now,
                'last_status_at' => $now,
            ]);

            $this->messages->appendEvent($message, hash('sha256', $message->correlation_id.'|queued'), [
                'type' => ReminderMessageEventType::Queued,
                'occurred_at' => $now,
                'received_at' => $now,
            ]);

            return (string) $message->correlation_id;
        });
    }

    /**
     * The appointment snapshot plus who the reminder goes to, as it stands when it is sent.
     *
     * @return array<string, mixed>
     */
    private function snapshot(AppointmentSchedule $appointment, AppointmentReminderRecipientData $recipient, ?TherapistLocation $location): array
    {
        $e164 = $this->recipientNumber->toE164($recipient->phone);

        return [
            ...ReminderMessageSnapshot::of($appointment, $location),
            'recipient_user_id' => $recipient->recipientUserId,
            'recipient_kind' => $recipient->recipientKind,
            'recipient_name' => $recipient->recipientName,
            'recipient_phone' => $e164 ?? $recipient->phone,
            'recipient_hash' => $e164 !== null ? WhatsAppRecipientHash::fromE164($e164) : null,
            'recipient_masked' => LogRedactor::maskPhone($e164 ?? $recipient->phone),
        ];
    }
}
