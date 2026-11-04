<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Core\Audit\Models\AuditLog;
use App\Domains\Appointments\DTO\ReminderMessageBackfillResult;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use App\Domains\Appointments\Interface\Repositories\IReminderBackfillSourceRepository;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\ReminderMessageSnapshot;
use App\Domains\Appointments\Support\ReminderMessageStatusResolver;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Automation\Support\WhatsAppTemplateKey;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Brings reminders sent before the WhatsApp Reminders log into it, as "Recorded before detailed
 * logging" rows. Read only on every source (outbound_messages, audit_logs, the appointment); it
 * only inserts into appointment_reminder_messages, and an existing row is never touched. Safe to
 * run again: a row's backfill key (or wamid) is inserted once.
 *
 * Never rebuilds the message text or the phone from today's data: those columns stay empty, and
 * the page says so. Names, file number and place come from the appointment as it is now.
 *
 * Meta rows first (they carry the wamid and Meta's statuses), then reminder audit rows that no
 * logged reminder covers: Twilio sends and sends whose outbound row is missing.
 */
final class BackfillReminderMessageLogAction
{
    /** Two records of one send are this close in time. */
    private const int SAME_SEND_SECONDS = 600;

    private const int TWILIO_MATCH_SECONDS = 120;

    public function __construct(
        private readonly IReminderBackfillSourceRepository $sources,
        private readonly IAppointmentReminderMessageRepository $messages,
    ) {}

    public function execute(CarbonImmutable $from, CarbonImmutable $to, bool $write): ReminderMessageBackfillResult
    {
        $tally = ['outbound_seen' => 0, 'audits_seen' => 0, 'inserted' => 0, 'existing' => 0, 'covered' => 0, 'planned' => []];
        /** @var array<int, list<int>> $covered appointment id => send times already covered in this run */
        $covered = [];

        foreach ($this->sources->reminderOutboundMessages($from, $to) as $outbound) {
            $tally['outbound_seen']++;
            $this->consider((int) $outbound->context_id, CarbonImmutable::instance($outbound->created_at), fn (): AppointmentReminderMessage => $this->fromOutbound($outbound), 'outbound', $write, $covered, $tally);
        }

        foreach ($this->sources->reminderAudits($from, $to) as $audit) {
            $tally['audits_seen']++;
            $at = CarbonImmutable::instance($audit->created_at);
            $this->consider((int) $audit->entity_id, $at, fn (): AppointmentReminderMessage => $this->fromAudit($audit, (int) $audit->entity_id, $at), 'audit', $write, $covered, $tally);
        }

        return new ReminderMessageBackfillResult(
            outboundSeen: $tally['outbound_seen'],
            auditsSeen: $tally['audits_seen'],
            inserted: $tally['inserted'],
            skippedExisting: $tally['existing'],
            skippedCovered: $tally['covered'],
            planned: $tally['planned'],
        );
    }

    /**
     * One source record: skipped when the log (or this run) already has that send, else inserted
     * (or, in a dry run, counted).
     *
     * @param  callable(): AppointmentReminderMessage  $build
     * @param  array<int, list<int>>  $covered
     * @param  array{outbound_seen: int, audits_seen: int, inserted: int, existing: int, covered: int, planned: array<string, array<string, int>>}  $tally
     */
    private function consider(int $appointmentId, CarbonImmutable $at, callable $build, string $source, bool $write, array &$covered, array &$tally): void
    {
        if ($this->coveredInRun($covered, $appointmentId, $at) || $this->messages->existsNear($appointmentId, $at, self::SAME_SEND_SECONDS)) {
            $tally['covered']++;

            return;
        }

        $row = $build();
        ReminderMessageStatusResolver::refresh($row);
        $covered[$appointmentId][] = $at->getTimestamp();

        if ($write && ! $this->messages->insertBackfill($row)) {
            $tally['existing']++;

            return;
        }

        $tally['inserted'] += $write ? 1 : 0;
        $tally['planned'][$source][$row->status->value] = ($tally['planned'][$source][$row->status->value] ?? 0) + 1;
    }

    private function fromOutbound(OutboundMessage $outbound): AppointmentReminderMessage
    {
        $appointment = $this->appointment((int) $outbound->context_id);
        $at = CarbonImmutable::instance($outbound->created_at);
        $audit = $this->sources->sentAuditNear((int) $outbound->context_id, $at, self::SAME_SEND_SECONDS);
        $refused = $outbound->provider_sid === null && $outbound->status === OutboundMessage::STATUS_FAILED;

        return $this->row([
            ...($appointment !== null ? ReminderMessageSnapshot::of($appointment, $appointment->therapistLocation) : ['appointment_schedule_id' => null]),
            'backfill_key' => 'outbound:'.$outbound->id,
            'therapist_id' => $outbound->therapist_id ?? $appointment?->therapist_id,
            'recipient_kind' => $audit?->new_values['recipient_kind'] ?? null,
            'recipient_hash' => $outbound->recipient_hash,
            'provider' => WhatsAppProvider::META,
            'template' => WhatsAppTemplateKey::metaNameFor((string) $outbound->template_key) ?? WhatsAppTemplate::AppointmentReminder->metaName(),
            'wamid' => $outbound->provider_sid,
            'occurred_at' => $at,
            'accepted_at' => $refused ? null : ($outbound->sent_at ?? $at),
            'rejected_at' => $refused ? ($outbound->failed_at ?? $at) : null,
            'delivered_at' => $outbound->delivered_at,
            'read_at' => $outbound->read_at,
            'failed_at' => $refused ? null : $outbound->failed_at,
            'error_code' => $outbound->error_code,
            'error_title' => $outbound->error_title,
        ]);
    }

    private function fromAudit(AuditLog $audit, int $appointmentId, CarbonImmutable $at): AppointmentReminderMessage
    {
        $values = is_array($audit->new_values) ? $audit->new_values : [];
        $appointment = $this->appointment($appointmentId);
        $private = ($values['location_type'] ?? $appointment?->location_type->value) === 'private';
        $templateKey = $private ? 'reminder_private' : 'reminder_clinic';
        $failed = $audit->action === 'reminder.failed_final';
        $twilio = ! empty($values['content_sid']);
        $twilioRow = $twilio && $appointment?->therapist_id !== null
            ? $this->sources->twilioOutboundNear((int) $appointment->therapist_id, $templateKey, $at, self::TWILIO_MATCH_SECONDS)
            : null;
        $start = isset($values['appointment_start']) && is_string($values['appointment_start'])
            ? CarbonImmutable::parse($values['appointment_start'])
            : null;

        return $this->row([
            ...($appointment !== null ? ReminderMessageSnapshot::of($appointment, $appointment->therapistLocation) : ['appointment_schedule_id' => null]),
            ...($start !== null ? [
                'appointment_date' => $start->setTimezone($appointment?->timezone ?? (string) config('app.timezone'))->toDateString(),
                'appointment_time' => $start->setTimezone($appointment?->timezone ?? (string) config('app.timezone'))->format('H:i:s'),
            ] : []),
            'backfill_key' => 'audit:'.$audit->id,
            'recipient_kind' => $values['recipient_kind'] ?? null,
            'recipient_hash' => $twilioRow?->recipient_hash,
            'provider' => $twilio ? 'twilio' : WhatsAppProvider::META,
            'template' => WhatsAppTemplateKey::metaNameFor($templateKey) ?? WhatsAppTemplate::AppointmentReminder->metaName(),
            'occurred_at' => $at,
            'accepted_at' => $failed ? null : $at,
            'rejected_at' => $failed ? $at : null,
            'delivered_at' => $twilioRow?->delivered_at,
            'failed_at' => $failed ? null : $twilioRow?->failed_at,
            'error_code' => $failed ? null : $twilioRow?->error_code,
            'error_message' => $failed && isset($values['error']) ? mb_substr((string) $values['error'], 0, 2000) : null,
            'closed_at' => $failed ? $at : null,
            'closed_reason' => $failed ? ReminderMessageStatusResolver::FINAL_FAILURE : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function row(array $attributes): AppointmentReminderMessage
    {
        $row = new AppointmentReminderMessage;
        $row->forceFill([
            ...$attributes,
            'correlation_id' => (string) Str::uuid(),
            'source' => AppointmentReminderMessage::SOURCE_BACKFILL,
            'language' => WhatsAppTemplate::LANGUAGE,
        ]);

        return $row;
    }

    private function appointment(int $id): ?AppointmentSchedule
    {
        return AppointmentSchedule::query()
            ->with(['therapist.therapistProfile', 'patient', 'therapistLocation' => static fn ($query) => $query->withTrashed()])
            ->find($id);
    }

    /**
     * @param  array<int, list<int>>  $covered
     */
    private function coveredInRun(array $covered, int $appointmentId, CarbonInterface $at): bool
    {
        foreach ($covered[$appointmentId] ?? [] as $timestamp) {
            if (abs($timestamp - $at->getTimestamp()) <= self::SAME_SEND_SECONDS) {
                return true;
            }
        }

        return false;
    }
}
