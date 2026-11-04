<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Interface\Repositories\IReminderBackfillSourceRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Models\OutboundMessage;
use Carbon\CarbonInterface;

final class ReminderBackfillSourceRepository implements IReminderBackfillSourceRepository
{
    private const array TEMPLATE_KEYS = ['reminder_clinic', 'reminder_private'];

    private const array AUDIT_ACTIONS = ['reminder.sent', 'reminder.failed_final'];

    public function reminderOutboundMessages(CarbonInterface $from, CarbonInterface $to): iterable
    {
        return OutboundMessage::query()
            ->whereIn('template_key', self::TEMPLATE_KEYS)
            ->where('provider', 'meta')
            ->where('context_type', MessageContext::APPOINTMENT)
            ->whereNotNull('context_id')
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('id')
            ->lazyById(500);
    }

    public function reminderAudits(CarbonInterface $from, CarbonInterface $to): iterable
    {
        return AuditLog::query()
            ->whereIn('action', self::AUDIT_ACTIONS)
            ->where('entity_type', AppointmentSchedule::class)
            ->whereNotNull('entity_id')
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('id')
            ->lazyById(500);
    }

    public function sentAuditNear(int $appointmentId, CarbonInterface $at, int $seconds): ?AuditLog
    {
        /** @var AuditLog|null */
        return AuditLog::query()
            ->where('action', 'reminder.sent')
            ->where('entity_type', AppointmentSchedule::class)
            ->where('entity_id', $appointmentId)
            ->whereBetween('created_at', [$at->copy()->subSeconds($seconds), $at->copy()->addSeconds($seconds)])
            ->orderBy('id')
            ->first();
    }

    public function twilioOutboundNear(int $therapistId, string $templateKey, CarbonInterface $at, int $seconds): ?OutboundMessage
    {
        /** @var OutboundMessage|null */
        return OutboundMessage::query()
            ->where('provider', 'twilio')
            ->where('therapist_id', $therapistId)
            ->where('template_key', $templateKey)
            ->whereBetween('created_at', [$at->copy()->subSeconds($seconds), $at->copy()->addSeconds($seconds)])
            ->orderBy('id')
            ->first();
    }
}
