<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\DTO\WhatsAppReminderFilterData;
use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Enums\ReminderMessageEventType;
use App\Domains\Appointments\Enums\ReminderMessageStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageReadRepository;
use App\Domains\Appointments\Models\AppointmentLinkClick;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentReminderMessageEvent;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Support\WhatsAppErrorExplanation;
use App\Domains\Automation\Support\WhatsAppTemplateCopy;
use App\Filament\Admin\Pages\PatientDetail;
use App\Filament\Admin\Pages\Therapist\TherapistDetails;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Everything the admin WhatsApp Reminders page shows, in plain language and with names instead of
 * ids. List rows never carry the phone number or the message; the detail view decrypts one row on
 * request. Button codes are never stored, so they can never be shown.
 */
final class WhatsAppReminderAdminService
{
    public const array PERIODS = ['today' => 'Today', '7d' => '7 days', '30d' => '30 days', '90d' => '90 days'];

    private const string DIVIDER = '━━━━━━━━━━';

    private const array NOT_SENT_REASONS = [
        'opted_out' => 'The patient turned appointment reminders off before it was sent.',
        'past_start' => 'Sending was delayed until after the appointment started, so it was not sent.',
        'no_contact' => 'No phone number was found for the patient or a guardian.',
        'reminders_disabled' => 'WhatsApp reminders were switched off in System Settings.',
        'replaced' => 'The appointment changed and a new reminder replaced this one.',
        'appointment_closed' => 'The appointment was cancelled, completed or removed before sending.',
    ];

    private const array DEFERRAL_REASONS = [
        'window_second' => 'the send limit per second was reached',
        'window_minute' => 'the send limit per minute was reached',
        'window_hour' => 'the send limit per hour was reached',
        'recipient_gap' => 'this number got another message moments before',
        'recipient_daily' => 'the daily limit of new numbers was reached',
        'recipients_95' => 'the daily limit of new numbers was nearly reached',
        'cooldown' => 'sending was paused after Meta asked to slow down',
        'meta_throughput' => 'Meta asked to slow down',
        'meta_pair_rate' => 'Meta asked to wait before messaging this number again',
    ];

    public function __construct(private readonly IAppointmentReminderMessageReadRepository $messages) {}

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function periodRange(string $preset, string $from = '', string $to = ''): array
    {
        $zone = (string) config('app.timezone');
        $now = CarbonImmutable::now($zone);

        if ($preset === 'custom' && $from !== '' && $to !== '') {
            return [CarbonImmutable::parse($from, $zone)->startOfDay(), CarbonImmutable::parse($to, $zone)->endOfDay()];
        }

        return match ($preset) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            '30d' => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
            '90d' => [$now->subDays(89)->startOfDay(), $now->endOfDay()],
            default => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
        };
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(WhatsAppReminderFilterData $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $paginator = $this->messages->paginate($filters, $page, $perPage);

        $paginator->setCollection($paginator->getCollection()->map(fn (AppointmentReminderMessage $message): array => $this->row($message)));

        return $paginator;
    }

    /**
     * The six summary cards. Each count uses the page's filters with its own status, so it always
     * equals the table total after clicking the card.
     *
     * @return array<string, mixed>
     */
    public function summary(WhatsAppReminderFilterData $filters): array
    {
        $sent = $this->messages->count($filters->withStatus('sent'));
        $delivered = $this->messages->count($filters->withStatus('delivered'));
        $read = $this->messages->count($filters->withStatus('read'));
        $rejected = $this->messages->count($filters->withStatus('rejected'));
        $failed = $this->messages->count($filters->withStatus('failed'));
        $decided = $sent + $rejected;
        $codes = $this->messages->problemCodeCounts($filters);
        $topCode = array_key_first($codes);
        $top = $topCode !== null ? WhatsAppErrorExplanation::for($topCode !== '' ? (string) $topCode : null) : null;

        return [
            'sent' => $sent,
            'delivered' => $delivered,
            'read' => $read,
            'read_percent' => $delivered > 0 ? (int) floor($read * 100 / $delivered) : null,
            'problems' => $rejected + $failed,
            'rejected' => $rejected,
            'failed' => $failed,
            'failure_rate' => $decided > 0 ? round(($rejected + $failed) * 100 / $decided, 1) : null,
            'top_reason' => $top !== null ? ['reason' => $top->reason, 'label' => $top->label, 'count' => (int) $codes[$topCode]] : null,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function therapistOptions(): array
    {
        return $this->messages->therapistOptions();
    }

    /**
     * Plain labels of the error reasons present in the log, keyed by reason.
     *
     * @return array<string, string>
     */
    public function errorReasonOptions(): array
    {
        $options = [];

        foreach ($this->messages->problemCodes() as $code) {
            $explanation = WhatsAppErrorExplanation::for($code !== '' ? $code : null);
            $options[$explanation->reason] = $explanation->label;
        }

        asort($options);

        return $options;
    }

    /**
     * Everything the detail view shows about one reminder, or null when it does not exist.
     *
     * @return array<string, mixed>|null
     */
    public function details(int $id): ?array
    {
        $message = $this->messages->findWithEvents($id);

        if ($message === null) {
            return null;
        }

        $status = $message->status;
        $clicks = $message->appointment_schedule_id !== null
            ? $this->messages->clicksForAppointment((int) $message->appointment_schedule_id)
            : collect();
        $therapistProfileId = $message->therapist_id !== null ? $this->messages->therapistProfileIdFor((int) $message->therapist_id) : null;
        $events = $message->events;

        return [
            ...$this->row($message),
            'message' => $this->messagePreview($message),
            'recipient_name' => $message->recipient_name,
            'recipient_kind_label' => $message->recipient_kind === 'guardian' ? 'Guardian of the patient' : 'The patient',
            'phone' => $message->recipient_phone,
            'therapist_url' => $therapistProfileId !== null ? TherapistDetails::getUrl(['therapist_id' => encrypt($therapistProfileId)], panel: 'admin') : null,
            'patient_url' => $message->patient_id !== null ? PatientDetail::getUrl(['patient' => EncryptedId::encode((int) $message->patient_id)], panel: 'admin') : null,
            'timeline' => $this->timeline($message, $events->all()),
            'problem' => $status->isProblem() ? $this->problem($message) : null,
            'not_sent_reason' => $status === ReminderMessageStatus::NotSent ? (self::NOT_SENT_REASONS[(string) $message->closed_reason] ?? 'The reminder was not sent.') : null,
            'taps' => $events
                ->filter(static fn (AppointmentReminderMessageEvent $event): bool => $event->type === ReminderMessageEventType::ButtonReply)
                ->map(fn (AppointmentReminderMessageEvent $event): array => [
                    'label' => (string) ($event->button_text ?? $event->button_payload ?? 'A button'),
                    'at' => $this->stamp($event->occurred_at),
                ])->values()->all(),
            'clicks' => $clicks->map(fn (AppointmentLinkClick $click): array => [
                'label' => $click->purpose === AppointmentLinkPurpose::Map ? 'Opened the map' : 'Opened the therapist contact',
                'at' => $this->stamp($click->clicked_at),
                'by_bot' => $click->user_agent_class === 'bot',
            ])->values()->all(),
            'pricing' => $message->pricing_category !== null || $message->billable !== null ? [
                'category' => $message->pricing_category !== null ? ucfirst(str_replace('_', ' ', (string) $message->pricing_category)) : 'Not reported',
                'billable' => $message->billable === null ? 'Not reported' : ($message->billable ? 'Yes' : 'No'),
                'model' => $message->pricing_model,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(AppointmentReminderMessage $message): array
    {
        $status = $message->status;
        $private = $message->template === WhatsAppTemplate::AppointmentReminderPrivate->metaName();
        $sentAt = $this->local($message->accepted_at ?? $message->occurred_at);
        $lastUpdate = $message->last_status_at !== null ? $this->local($message->last_status_at) : null;
        $explanation = $status->isProblem() ? WhatsAppErrorExplanation::for($message->error_code) : null;

        return [
            'id' => EncryptedId::encode((int) $message->id),
            'sent_label' => $sentAt->format('M j, Y g:i A'),
            'sent_date' => $sentAt->format($sentAt->isCurrentYear() ? 'M j' : 'M j, Y'),
            'sent_time' => $sentAt->format('g:i A'),
            'sent_iso' => $sentAt->toIso8601String(),
            'sent_relative' => $sentAt->diffForHumans(),
            'therapist_name' => $message->therapist_name ?: 'Therapist',
            'practice' => $private ? 'Private' : ($message->practice_name ?: 'Clinic'),
            'patient_name' => $message->patient_name ?: ($message->recipient_name ?: 'Patient'),
            'file_no' => $message->patient_file_no,
            'phone_masked' => $message->recipient_masked,
            'is_guardian' => $message->recipient_kind === 'guardian',
            'appointment_label' => $this->appointmentLabel($message),
            'location' => $private ? 'Private session' : ($message->location_label ?: 'Clinic'),
            'template_label' => $private ? 'Private' : 'Clinic',
            'template_name' => $private ? 'Private reminder' : 'Clinic reminder',
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_tone' => $status->tone(),
            'progress' => $status->progressStep(),
            'deferrals' => (int) $message->deferrals,
            'is_problem' => $status->isProblem(),
            'is_backfill' => $message->isBackfill(),
            'last_update_label' => $lastUpdate?->format('M j, g:i A'),
            'last_update_iso' => $lastUpdate?->toIso8601String(),
            'reason' => $explanation?->label,
        ];
    }

    private function appointmentLabel(AppointmentReminderMessage $message): ?string
    {
        if ($message->appointment_date === null) {
            return null;
        }

        $date = CarbonImmutable::parse($message->appointment_date->toDateString().' '.($message->appointment_time ?? '00:00:00'));

        return $date->format('D, M j, Y').($message->appointment_time !== null ? ' at '.$date->format('g:i A') : '');
    }

    /**
     * The message as the patient saw it, ready for the preview bubble. The body is escaped, then
     * WhatsApp's *bold* becomes <strong>; the Arabic half after the divider is rendered right to left.
     *
     * @return array<string, mixed>
     */
    private function messagePreview(AppointmentReminderMessage $message): array
    {
        $body = $message->rendered_text;
        $frame = $message->message_frame;
        $copy = WhatsAppTemplateCopy::forMetaName((string) $message->template);
        $parts = $body !== null ? explode(self::DIVIDER, $body, 2) : [];

        return [
            'stored' => $body !== null,
            'header' => $frame['header'] ?? $copy['header'] ?? null,
            'footer' => $frame['footer'] ?? $copy['footer'] ?? null,
            'buttons' => $frame['buttons'] ?? $copy['buttons'] ?? [],
            'ltr_html' => isset($parts[0]) ? self::whatsAppHtml($parts[0]) : null,
            'rtl_html' => isset($parts[1]) ? self::whatsAppHtml($parts[1]) : null,
            'copy_version' => $message->template_copy_version !== null ? substr((string) $message->template_copy_version, 0, 12) : null,
        ];
    }

    private static function whatsAppHtml(string $text): string
    {
        $escaped = e(trim($text));
        $bold = (string) preg_replace('/\*([^*\n]+)\*/u', '<strong>$1</strong>', $escaped);

        return nl2br($bold, false);
    }

    /**
     * Each step in order of Meta's own timestamp. "Read: not reported" is added after a delivery
     * with no read: WhatsApp only reports reads when the patient has read receipts on.
     *
     * @param  list<AppointmentReminderMessageEvent>  $events
     * @return list<array<string, mixed>>
     */
    private function timeline(AppointmentReminderMessage $message, array $events): array
    {
        $rawCutoff = CarbonImmutable::now()->subDays((int) config('whatsapp_reminder_log.raw_payload_retention_days'));
        $steps = array_map(fn (AppointmentReminderMessageEvent $event): array => [
            'key' => (string) $event->id,
            'type' => $event->type->value,
            'label' => $this->eventLabel($event),
            'tone' => $this->eventTone($event->type),
            'at' => $this->stamp($event->occurred_at),
            'at_iso' => $this->local($event->occurred_at)->toIso8601String(),
            'note' => $this->eventNote($event),
            'raw' => $event->raw !== null ? (string) json_encode($event->raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            'raw_pruned' => $event->raw === null && in_array($event->type, [ReminderMessageEventType::Sent, ReminderMessageEventType::Delivered, ReminderMessageEventType::Read, ReminderMessageEventType::Failed], true)
                && $event->received_at !== null && $event->received_at->lessThan($rawCutoff),
            'hint' => null,
        ], array_values(array_filter($events, static fn (AppointmentReminderMessageEvent $event): bool => $event->type !== ReminderMessageEventType::ButtonReply)));

        if ($message->isBackfill() && $steps === []) {
            foreach (['accepted_at' => 'Accepted by Meta', 'delivered_at' => 'Delivered', 'read_at' => 'Read', 'failed_at' => 'Failed', 'rejected_at' => 'Rejected by Meta'] as $column => $label) {
                if ($message->{$column} !== null) {
                    $steps[] = ['key' => $column, 'type' => $column, 'label' => $label, 'tone' => str_contains($column, 'failed') || str_contains($column, 'rejected') ? 'red' : 'blue', 'at' => $this->stamp($message->{$column}), 'at_iso' => $this->local($message->{$column})->toIso8601String(), 'note' => null, 'raw' => null, 'raw_pruned' => false, 'hint' => null];
                }
            }
        }

        if (($message->delivered_at !== null || $message->status === ReminderMessageStatus::Delivered) && $message->read_at === null && $message->failed_at === null) {
            $steps[] = [
                'key' => 'read-not-reported',
                'type' => 'read_not_reported',
                'label' => 'Read: not reported',
                'tone' => 'muted',
                'at' => null,
                'at_iso' => null,
                'note' => null,
                'raw' => null,
                'raw_pruned' => false,
                'hint' => 'WhatsApp only reports reads when the patient has read receipts on. This does not mean the message is unread.',
            ];
        }

        return $steps;
    }

    private function eventLabel(AppointmentReminderMessageEvent $event): string
    {
        if ($event->type === ReminderMessageEventType::Deferred) {
            $count = (int) ($event->detail['deferral'] ?? 1);

            return $count > 1 ? 'Delayed ('.$count.' times)' : 'Delayed';
        }

        return $event->type->label();
    }

    private function eventNote(AppointmentReminderMessageEvent $event): ?string
    {
        return match ($event->type) {
            ReminderMessageEventType::Deferred => 'Held back because '.(self::DEFERRAL_REASONS[(string) ($event->detail['reason'] ?? '')] ?? 'of the send limits').'. Retried after '.self::seconds((int) ($event->detail['retry_in_seconds'] ?? 0)).'.',
            ReminderMessageEventType::Rejected, ReminderMessageEventType::Failed => WhatsAppErrorExplanation::for($event->error_code)->label,
            ReminderMessageEventType::NotSent => self::NOT_SENT_REASONS[(string) ($event->detail['reason'] ?? '')] ?? null,
            ReminderMessageEventType::Accepted => (int) ($event->detail['attempt'] ?? 1) > 1 ? 'Accepted on try '.(int) $event->detail['attempt'].'.' : null,
            default => null,
        };
    }

    private function eventTone(ReminderMessageEventType $type): string
    {
        return match ($type) {
            ReminderMessageEventType::Queued, ReminderMessageEventType::Deferred => 'amber',
            ReminderMessageEventType::Accepted, ReminderMessageEventType::Sent => 'blue',
            ReminderMessageEventType::Delivered => 'teal',
            ReminderMessageEventType::Read => 'green',
            ReminderMessageEventType::Rejected, ReminderMessageEventType::Failed => 'red',
            default => 'muted',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function problem(AppointmentReminderMessage $message): array
    {
        $explanation = WhatsAppErrorExplanation::for($message->error_code);

        return [
            'stage' => $message->status === ReminderMessageStatus::Rejected ? 'Rejected by Meta before sending' : 'Failed after Meta sent it',
            'label' => $explanation->label,
            'explanation' => $explanation->explanation,
            'what_to_do' => $explanation->whatToDo,
            'code' => $message->error_code,
            'title' => $message->error_title,
            'message' => $message->error_message,
            'details' => $message->error_details,
            'reference_url' => WhatsAppErrorExplanation::META_REFERENCE_URL,
        ];
    }

    private function stamp(?CarbonInterface $at): ?string
    {
        return $at !== null ? $this->local($at)->format('M j, Y g:i:s A T') : null;
    }

    private function local(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone((string) config('app.timezone'));
    }

    private static function seconds(int $seconds): string
    {
        return match (true) {
            $seconds <= 0 => 'a short wait',
            $seconds < 120 => $seconds.' seconds',
            $seconds < 7200 => (int) round($seconds / 60).' minutes',
            default => (int) round($seconds / 3600).' hours',
        };
    }
}
