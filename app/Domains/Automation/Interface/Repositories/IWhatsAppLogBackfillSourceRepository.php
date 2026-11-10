<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Repositories;

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Read only: where Meta-era WhatsApp sends left a trace outside outbound_messages. Nothing here
 * writes; whatsapp:backfill-log only inserts into outbound_messages.
 */
interface IWhatsAppLogBackfillSourceRepository
{
    /** When the first Meta row was logged: the start of the Meta era, or null before it. */
    public function metaCutover(): ?CarbonImmutable;

    /**
     * Live Meta reminder log rows Meta accepted (with a wamid) or refused, oldest first.
     *
     * @return iterable<int, AppointmentReminderMessage>
     */
    public function reminderLogRows(CarbonInterface $from, CarbonInterface $to): iterable;

    /**
     * Audit rows of WhatsApp sends (reminders, activation, login ready), oldest first.
     *
     * @param  list<string>  $actions
     * @return iterable<int, AuditLog>
     */
    public function sendAudits(array $actions, CarbonInterface $from, CarbonInterface $to): iterable;

    /**
     * Subscription expiry deliveries that were sent or failed, oldest first.
     *
     * @return iterable<int, SubscriptionExpiryWhatsAppDelivery>
     */
    public function subscriptionExpiryDeliveries(CarbonInterface $from, CarbonInterface $to): iterable;

    public function hasProviderSid(string $wamid): bool;

    /** An outbound row of this context and template key within $seconds of $at, any provider. */
    public function outboundNear(string $contextType, int $contextId, string $templateKey, CarbonInterface $at, int $seconds): bool;

    public function patientUserId(int $patientId): ?int;

    public function appointmentTherapistId(int $appointmentId): ?int;

    public function therapistUserId(int $therapistProfileId): ?int;

    /** How many orphan webhook events wait for this wamid. */
    public function orphanCount(string $wamid): int;
}
