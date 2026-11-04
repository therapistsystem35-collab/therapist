<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Support\ReminderMessageLogGuard;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use App\Domains\Automation\Events\WhatsAppStatusReceived;

/**
 * A Meta status for a reminder: appended to its timeline once (a repeated webhook delivery is a
 * no-op), its timestamp kept only if that status had none yet, and the status worked out again
 * from all timestamps under a row lock. Arrival order never matters.
 */
final class ApplyReminderMessageStatusAction
{
    private const array COLUMNS = [
        'sent' => 'sent_at',
        'delivered' => 'delivered_at',
        'read' => 'read_at',
        'failed' => 'failed_at',
    ];

    public function __construct(private readonly IAppointmentReminderMessageRepository $messages) {}

    public function execute(WhatsAppStatusReceived $event): void
    {
        $type = ReminderMessageEventType::fromMetaStatus($event->status);

        if ($type === null) {
            return;
        }

        ReminderMessageLogGuard::attempt('status', function () use ($event, $type): void {
            $this->messages->withLockedByWamid($event->wamid, function (AppointmentReminderMessage $message) use ($event, $type): void {
                $dedupeKey = hash('sha256', implode('|', [$event->wamid, $type->value, $event->occurredAt->getTimestamp(), $event->errorCode ?? '']));
                $appended = $this->messages->appendEvent($message, $dedupeKey, [
                    'type' => $type,
                    'occurred_at' => $event->occurredAt,
                    'received_at' => now(),
                    'error_code' => $event->errorCode !== null ? mb_substr($event->errorCode, 0, 32) : null,
                    'error_title' => $event->errorTitle !== null ? mb_substr($event->errorTitle, 0, 255) : null,
                    'error_message' => $event->errorMessage,
                    'error_details' => $event->errorDetails,
                    'detail' => array_filter([
                        'pricing' => $event->pricing,
                        'conversation_origin' => $event->conversationOrigin,
                    ], static fn (mixed $value): bool => $value !== null),
                    'raw' => $event->raw !== [] ? $event->raw : null,
                ]);

                if (! $appended) {
                    return;
                }

                $column = self::COLUMNS[$type->value];
                $message->{$column} ??= $event->occurredAt;

                if ($type === ReminderMessageEventType::Failed) {
                    $message->error_code = $event->errorCode !== null ? mb_substr($event->errorCode, 0, 32) : $message->error_code;
                    $message->error_title = $event->errorTitle !== null ? mb_substr($event->errorTitle, 0, 255) : $message->error_title;
                    $message->error_message = $event->errorMessage ?? $message->error_message;
                    $message->error_details = $event->errorDetails ?? $message->error_details;
                }

                if ($event->pricing !== null && $message->pricing_category === null) {
                    $message->pricing_category = $event->pricing['category'];
                    $message->pricing_model = $event->pricing['pricing_model'];
                    $message->pricing_type = $event->pricing['type'];
                    $message->billable = $event->pricing['billable'];
                }

                $message->conversation_origin ??= $event->conversationOrigin;
                ReminderMessageStatusResolver::refresh($message);
                $this->messages->save($message);
            });
        });
    }
}
