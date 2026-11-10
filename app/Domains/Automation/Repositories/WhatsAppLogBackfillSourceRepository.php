<?php

declare(strict_types=1);

namespace App\Domains\Automation\Repositories;

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\Interface\Repositories\IWhatsAppLogBackfillSourceRepository;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Models\WhatsAppOrphanEvent;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Therapists\Models\TherapistProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class WhatsAppLogBackfillSourceRepository implements IWhatsAppLogBackfillSourceRepository
{
    public function metaCutover(): ?CarbonImmutable
    {
        $first = OutboundMessage::query()->where('provider', WhatsAppProvider::META)->min('created_at');

        return $first !== null ? CarbonImmutable::parse((string) $first) : null;
    }

    public function reminderLogRows(CarbonInterface $from, CarbonInterface $to): iterable
    {
        return AppointmentReminderMessage::query()
            ->where('source', AppointmentReminderMessage::SOURCE_LIVE)
            ->where('provider', WhatsAppProvider::META)
            ->where(static fn ($query) => $query
                ->whereNotNull('wamid')
                ->orWhere('status', ReminderMessageStatus::Rejected->value))
            ->whereBetween('occurred_at', [$from, $to])
            ->orderBy('id')
            ->lazyById(500);
    }

    public function sendAudits(array $actions, CarbonInterface $from, CarbonInterface $to): iterable
    {
        return AuditLog::query()
            ->whereIn('action', $actions)
            ->whereNotNull('entity_id')
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('id')
            ->lazyById(500);
    }

    public function subscriptionExpiryDeliveries(CarbonInterface $from, CarbonInterface $to): iterable
    {
        return SubscriptionExpiryWhatsAppDelivery::query()
            ->whereIn('status', [SubscriptionExpiryWhatsAppDelivery::STATUS_SENT, SubscriptionExpiryWhatsAppDelivery::STATUS_FAILED])
            ->whereBetween('updated_at', [$from, $to])
            ->orderBy('id')
            ->lazyById(500);
    }

    public function hasProviderSid(string $wamid): bool
    {
        return OutboundMessage::query()->where('provider_sid', $wamid)->exists();
    }

    public function outboundNear(string $contextType, int $contextId, string $templateKey, CarbonInterface $at, int $seconds): bool
    {
        return OutboundMessage::query()
            ->where('context_type', $contextType)
            ->where('context_id', $contextId)
            ->where('template_key', $templateKey)
            ->whereBetween('created_at', [$at->copy()->subSeconds($seconds), $at->copy()->addSeconds($seconds)])
            ->exists();
    }

    public function patientUserId(int $patientId): ?int
    {
        $userId = Patient::withTrashed()->whereKey($patientId)->value('user_id');

        return $userId !== null ? (int) $userId : null;
    }

    public function appointmentTherapistId(int $appointmentId): ?int
    {
        $therapistId = AppointmentSchedule::query()->whereKey($appointmentId)->value('therapist_id');

        return $therapistId !== null ? (int) $therapistId : null;
    }

    public function therapistUserId(int $therapistProfileId): ?int
    {
        $userId = TherapistProfile::query()->whereKey($therapistProfileId)->value('user_id');

        return $userId !== null ? (int) $userId : null;
    }

    public function orphanCount(string $wamid): int
    {
        return WhatsAppOrphanEvent::query()->where('wamid', $wamid)->count();
    }
}
