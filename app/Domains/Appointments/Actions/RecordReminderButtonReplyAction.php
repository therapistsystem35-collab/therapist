<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Support\ReminderMessageLogGuard;
use App\Domains\Automation\Events\WhatsAppButtonReplied;

/**
 * The patient tapped a quick reply or reply button on a reminder: the tap goes on its timeline,
 * once per inbound message id.
 */
final class RecordReminderButtonReplyAction
{
    public function __construct(private readonly IAppointmentReminderMessageRepository $messages) {}

    public function execute(WhatsAppButtonReplied $event): void
    {
        ReminderMessageLogGuard::attempt('button_reply', function () use ($event): void {
            $this->messages->withLockedByWamid($event->contextWamid, function (AppointmentReminderMessage $message) use ($event): void {
                $this->messages->appendEvent($message, hash('sha256', 'button|'.$event->replyId), [
                    'type' => ReminderMessageEventType::ButtonReply,
                    'occurred_at' => $event->occurredAt,
                    'received_at' => now(),
                    'button_text' => $event->text,
                    'button_payload' => $event->payload,
                ]);
            });
        });
    }
}
