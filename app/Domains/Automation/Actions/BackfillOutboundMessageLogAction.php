<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\WhatsAppLogBackfillResult;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Interface\Repositories\IWhatsAppLogBackfillSourceRepository;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Automation\Support\WhatsAppTemplateKey;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\SubscriptionExpiryWhatsAppDelivery;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Puts Meta-era WhatsApp sends that outbound_messages is missing into it, so the admin WhatsApp
 * Messages page lists every message. Read only on every source; it only inserts into
 * outbound_messages, and an existing row is never touched. Safe to run again: a row's backfill
 * key and its wamid are each inserted once.
 *
 * Starts at the first Meta row (the Meta cutover), so no Twilio-era send is ever inserted, and
 * reminder audits that carry a Twilio content SID are skipped outright.
 *
 * Sources, in order: the reminder log (its wamid, or a refusal with no outbound row near it), the
 * send audits, the subscription expiry deliveries. A source record is skipped when an outbound row
 * of the same context and template exists within SAME_SEND_SECONDS. Orphan webhook events of an
 * inserted wamid are applied to that new row.
 */
final class BackfillOutboundMessageLogAction
{
    /** Two records of one send are this close in time. */
    public const int SAME_SEND_SECONDS = 600;

    public const string SOURCE_REMINDER_LOG = 'reminder_log';

    public const string SOURCE_AUDIT = 'audit';

    public const string SOURCE_SUBSCRIPTION_EXPIRY = 'subscription_expiry';

    /** @var array<string, string> audit action => template key */
    private const array AUDIT_ACTIONS = [
        'reminder.sent' => 'reminder',
        'reminder.failed_final' => 'reminder',
        'therapist.activation_message_sent' => 'activation',
        'therapist.activation_message_resent' => 'activation',
        'patient.portal_activation_sent' => 'activation',
        'patient.portal_activation_resent' => 'activation',
        'therapist.login_ready_message_sent' => 'login_ready',
        'patient.login_ready_message_sent' => 'login_ready',
    ];

    /** @var array{seen: array<string, int>, planned: array<string, array<string, int>>, covered: array<string, int>, inserted: int, existing: int, twilio: int, orphans: int} */
    private array $tally;

    /** @var array<string, list<int>> context and template key => send times handled in this run */
    private array $handled;

    public function __construct(
        private readonly IWhatsAppLogBackfillSourceRepository $sources,
        private readonly IOutboundMessageRepository $messages,
    ) {}

    public function execute(CarbonImmutable $from, CarbonImmutable $to, bool $write): WhatsAppLogBackfillResult
    {
        $this->tally = ['seen' => [], 'planned' => [], 'covered' => [], 'inserted' => 0, 'existing' => 0, 'twilio' => 0, 'orphans' => 0];
        $this->handled = [];
        $cutover = $this->sources->metaCutover();

        if ($cutover !== null && $cutover->lessThanOrEqualTo($to)) {
            $start = $from->greaterThan($cutover) ? $from : $cutover;

            foreach ($this->sources->reminderLogRows($start, $to) as $row) {
                $this->fromReminderLog($row, $write);
            }

            foreach ($this->sources->sendAudits(array_keys(self::AUDIT_ACTIONS), $start, $to) as $audit) {
                $this->fromAudit($audit, $write);
            }

            foreach ($this->sources->subscriptionExpiryDeliveries($start, $to) as $delivery) {
                $this->fromSubscriptionExpiry($delivery, $write);
            }
        }

        return new WhatsAppLogBackfillResult(
            metaCutover: $cutover,
            seen: $this->tally['seen'],
            planned: $this->tally['planned'],
            covered: $this->tally['covered'],
            inserted: $this->tally['inserted'],
            skippedExisting: $this->tally['existing'],
            skippedTwilio: $this->tally['twilio'],
            orphanEvents: $this->tally['orphans'],
        );
    }

    private function fromReminderLog(AppointmentReminderMessage $row, bool $write): void
    {
        $this->seen(self::SOURCE_REMINDER_LOG);
        $templateKey = WhatsAppTemplateKey::forMetaName((string) $row->template);
        $appointmentId = $row->appointment_schedule_id !== null ? (int) $row->appointment_schedule_id : null;
        $at = CarbonImmutable::instance($row->accepted_at ?? $row->rejected_at ?? $row->occurred_at);
        $wamid = $row->wamid !== null ? (string) $row->wamid : null;

        $covered = $wamid !== null
            ? $this->sources->hasProviderSid($wamid)
            : $appointmentId !== null && $this->alreadyLogged(MessageContext::APPOINTMENT, $appointmentId, $templateKey, $at);

        if ($covered) {
            $this->covered(self::SOURCE_REMINDER_LOG);

            return;
        }

        $status = match (true) {
            $wamid === null => OutboundMessage::STATUS_FAILED,
            $row->failed_at !== null => OutboundMessage::STATUS_FAILED,
            $row->read_at !== null => OutboundMessage::STATUS_READ,
            $row->delivered_at !== null => OutboundMessage::STATUS_DELIVERED,
            default => OutboundMessage::STATUS_SENT,
        };

        $this->insert(self::SOURCE_REMINDER_LOG, $appointmentId !== null ? [MessageContext::APPOINTMENT, $appointmentId] : null, $templateKey, $at, [
            'backfill_key' => 'arm:'.$row->id,
            'provider_sid' => $wamid,
            'therapist_id' => $row->therapist_id,
            'user_id' => $row->recipient_user_id,
            'template_key' => $templateKey,
            'context_type' => $appointmentId !== null ? MessageContext::APPOINTMENT : null,
            'context_id' => $appointmentId,
            'recipient_hash' => $row->recipient_hash,
            'status' => $status,
            'error_code' => $row->error_code,
            'error_title' => $row->error_title,
            'error_message' => $row->error_message,
            'error_details' => $row->error_details,
            'pricing_category' => $row->pricing_category,
            'billable' => $row->billable,
            'queued_at' => $row->queued_at ?? $row->occurred_at,
            'sent_at' => $row->accepted_at,
            'delivered_at' => $row->delivered_at,
            'read_at' => $row->read_at,
            'failed_at' => $row->failed_at ?? $row->rejected_at,
            'last_status_at' => $row->last_status_at ?? $at,
            'created_at' => $at,
        ], $write);
    }

    private function fromAudit(AuditLog $audit, bool $write): void
    {
        $this->seen(self::SOURCE_AUDIT);
        $values = is_array($audit->new_values) ? $audit->new_values : [];
        $action = (string) $audit->action;
        $at = CarbonImmutable::instance($audit->created_at);

        if (str_starts_with($action, 'reminder.') && ! empty($values['content_sid'])) {
            $this->tally['twilio']++;

            return;
        }

        $send = $this->auditSend($audit, $values);

        if ($send === null) {
            return;
        }

        [$userId, $therapistId, $templateKey, $contextType, $contextId] = $send;

        if ($this->alreadyLogged($contextType, $contextId, $templateKey, $at)) {
            $this->covered(self::SOURCE_AUDIT);

            return;
        }

        $failed = $action === 'reminder.failed_final';

        $this->insert(self::SOURCE_AUDIT, [$contextType, $contextId], $templateKey, $at, [
            'backfill_key' => 'audit:'.$audit->id,
            'therapist_id' => $therapistId,
            'user_id' => $userId,
            'template_key' => $templateKey,
            'context_type' => $contextType,
            'context_id' => $contextId,
            'status' => $failed ? OutboundMessage::STATUS_FAILED : OutboundMessage::STATUS_SENT,
            'error_message' => $failed && isset($values['error']) ? mb_substr((string) $values['error'], 0, 2000) : null,
            'queued_at' => $at,
            'sent_at' => $failed ? null : $at,
            'failed_at' => $failed ? $at : null,
            'last_status_at' => $at,
            'created_at' => $at,
        ], $write);
    }

    /**
     * Who and what an audit row is about: user, therapist, template key, context type and id.
     * Null when the record it points at is gone.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ?int, 1: ?int, 2: string, 3: string, 4: int}|null
     */
    private function auditSend(AuditLog $audit, array $values): ?array
    {
        $action = (string) $audit->action;
        $entityId = (int) $audit->entity_id;

        if (str_starts_with($action, 'reminder.')) {
            if ($audit->entity_type !== AppointmentSchedule::class) {
                return null;
            }

            $templateKey = ($values['location_type'] ?? null) === 'private' ? 'reminder_private' : 'reminder_clinic';

            return [null, $this->sources->appointmentTherapistId($entityId), $templateKey, MessageContext::APPOINTMENT, $entityId];
        }

        $userId = match (true) {
            $audit->entity_type === Patient::class => $this->sources->patientUserId($entityId),
            $audit->entity_type === User::class => $entityId,
            default => null,
        };

        if ($userId === null) {
            return null;
        }

        $therapistId = str_starts_with($action, 'therapist.') ? $userId : null;

        return [$userId, $therapistId, self::AUDIT_ACTIONS[$action], MessageContext::USER, $userId];
    }

    private function fromSubscriptionExpiry(SubscriptionExpiryWhatsAppDelivery $delivery, bool $write): void
    {
        $this->seen(self::SOURCE_SUBSCRIPTION_EXPIRY);
        $userId = $this->sources->therapistUserId((int) $delivery->therapist_profile_id);

        if ($userId === null) {
            return;
        }

        $failed = $delivery->status === SubscriptionExpiryWhatsAppDelivery::STATUS_FAILED;
        $at = CarbonImmutable::instance(($failed ? $delivery->failed_at : $delivery->sent_at) ?? $delivery->updated_at);
        $templateKey = 'subscription_expiry';

        if ($this->alreadyLogged(MessageContext::USER, $userId, $templateKey, $at)) {
            $this->covered(self::SOURCE_SUBSCRIPTION_EXPIRY);

            return;
        }

        $this->insert(self::SOURCE_SUBSCRIPTION_EXPIRY, [MessageContext::USER, $userId], $templateKey, $at, [
            'backfill_key' => 'subexp:'.$delivery->id,
            'therapist_id' => $userId,
            'user_id' => $userId,
            'template_key' => $templateKey,
            'context_type' => MessageContext::USER,
            'context_id' => $userId,
            'status' => $failed ? OutboundMessage::STATUS_FAILED : OutboundMessage::STATUS_SENT,
            'queued_at' => $at,
            'sent_at' => $failed ? null : $at,
            'failed_at' => $failed ? $at : null,
            'last_status_at' => $at,
            'created_at' => $at,
        ], $write);
    }

    /**
     * One row to insert (or, in a dry run, to count). Marks its send as handled for the rest of
     * the run, so a second record of the same send is skipped even when nothing is written.
     *
     * @param  array{0: string, 1: int}|null  $context
     * @param  array<string, mixed>  $attributes
     */
    private function insert(string $source, ?array $context, string $templateKey, CarbonInterface $at, array $attributes, bool $write): void
    {
        if ($context !== null) {
            $this->handled[$context[0].':'.$context[1].':'.$templateKey][] = $at->getTimestamp();
        }

        $wamid = $attributes['provider_sid'] ?? null;
        $attributes = [...$attributes, 'channel' => 'whatsapp', 'provider' => WhatsAppProvider::META];

        if ($write) {
            if (! $this->messages->insertBackfill($attributes)) {
                $this->tally['existing']++;

                return;
            }

            $this->tally['inserted']++;
            $this->tally['orphans'] += is_string($wamid) ? $this->messages->applyOrphanEvents($wamid) : 0;
        } elseif (is_string($wamid)) {
            $this->tally['orphans'] += $this->sources->orphanCount($wamid);
        }

        $status = (string) $attributes['status'];
        $this->tally['planned'][$source][$status] = ($this->tally['planned'][$source][$status] ?? 0) + 1;
    }

    private function alreadyLogged(string $contextType, int $contextId, string $templateKey, CarbonInterface $at): bool
    {
        foreach ($this->handled[$contextType.':'.$contextId.':'.$templateKey] ?? [] as $timestamp) {
            if (abs($timestamp - $at->getTimestamp()) <= self::SAME_SEND_SECONDS) {
                return true;
            }
        }

        return $this->sources->outboundNear($contextType, $contextId, $templateKey, $at, self::SAME_SEND_SECONDS);
    }

    private function seen(string $source): void
    {
        $this->tally['seen'][$source] = ($this->tally['seen'][$source] ?? 0) + 1;
    }

    private function covered(string $source): void
    {
        $this->tally['covered'][$source] = ($this->tally['covered'][$source] ?? 0) + 1;
    }
}
