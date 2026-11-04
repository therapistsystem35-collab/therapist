<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Support\ReminderMessageLogGuard;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use App\Domains\Automation\Events\WhatsAppTemplateRefused;

/**
 * The Graph API refused the reminder. The row keeps Meta's code and message; a retry of the same
 * job that Meta then accepts moves it on, and the refusal stays on the timeline.
 */
final class RecordReminderMessageRefusedAction
{
    public function __construct(private readonly IAppointmentReminderMessageRepository $messages) {}

    public function execute(WhatsAppTemplateRefused $event): void
    {
        ReminderMessageLogGuard::attempt('refused', function () use ($event): void {
            $this->messages->withLockedByCorrelation($event->correlationId, function (AppointmentReminderMessage $message) use ($event): void {
                $code = $event->graphCode !== null ? (string) $event->graphCode : null;

                $message->rejected_at = $event->refusedAt;
                $message->error_code = $code;
                $message->error_title = null;
                $message->error_message = mb_substr($event->message, 0, 2000);
                $message->error_details = $event->traceId !== null ? 'Meta trace id '.$event->traceId : null;
                ReminderMessageStatusResolver::refresh($message);
                $this->messages->save($message);

                $this->messages->appendEvent($message, hash('sha256', $message->correlation_id.'|rejected|'.$message->attempts.'|'.$event->refusedAt->getTimestamp()), [
                    'type' => ReminderMessageEventType::Rejected,
                    'occurred_at' => $event->refusedAt,
                    'received_at' => $event->refusedAt,
                    'error_code' => $code,
                    'error_message' => mb_substr($event->message, 0, 2000),
                    'detail' => array_filter([
                        'attempt' => $message->attempts,
                        'graph_subcode' => $event->graphSubcode,
                        'http_status' => $event->httpStatus,
                        'trace_id' => $event->traceId,
                    ], static fn (mixed $value): bool => $value !== null),
                ]);
            });
        });
    }
}
