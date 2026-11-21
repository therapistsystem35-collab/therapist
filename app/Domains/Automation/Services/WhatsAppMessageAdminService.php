<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Core\Support\EncryptedId;
use App\Core\Support\PeriodPresetRange;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\WhatsAppMessageFilterData;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageReadRepository;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Support\WhatsAppErrorExplanation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Everything the admin WhatsApp Messages page shows, from outbound_messages, the one log every
 * message type is written to. A reminder row also carries what the reminder log knows (patient,
 * appointment), joined on its wamid; the page adds the reminder's own detail (text, timeline,
 * taps) with withReminder(). List rows never carry a phone number or message text.
 */
final class WhatsAppMessageAdminService
{
    public const array PERIODS = PeriodPresetRange::PRESETS;

    /** @var array<string, string> template key => label */
    private const array TYPE_LABELS = [
        'reminder_clinic' => 'Clinic reminder',
        'reminder_private' => 'Private reminder',
        'activation' => 'Activation link',
        'login_ready' => 'Login ready',
        'otp' => 'Verification code',
        'account_locked' => 'Account locked',
        'subscription_expiry' => 'Subscription expiry',
        'booking_confirmed' => 'Booking confirmed',
        OutboundMessage::TEMPLATE_AUTO_REPLY => 'Auto reply',
    ];

    public function __construct(private readonly IOutboundMessageReadRepository $messages) {}

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable}
     */
    public function periodRange(string $preset, string $from = '', string $to = ''): array
    {
        return PeriodPresetRange::range($preset, CarbonImmutable::now((string) config('app.timezone')), $from, $to);
    }

    /** The first day the All period covers, for its label. */
    public function firstMessageAt(): ?CarbonImmutable
    {
        return $this->messages->firstMessageAt()?->setTimezone((string) config('app.timezone'));
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(WhatsAppMessageFilterData $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $paginator = $this->messages->paginate($filters, $page, $perPage);
        $messages = $paginator->getCollection();
        $reminders = $this->messages->remindersFor($messages);
        $names = $this->messages->userNames($messages
            ->flatMap(static fn (OutboundMessage $message): array => array_filter([$message->therapist_id, $message->user_id ?? self::contextUserId($message)]))
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all());

        $paginator->setCollection($messages->map(fn (OutboundMessage $message): array => $this->row($message, $reminders[(int) $message->id] ?? null, $names)));

        return $paginator;
    }

    /**
     * The summary cards. Each count uses the page's filters with its own status, so it always
     * equals the table total after clicking the card.
     *
     * @return array<string, mixed>
     */
    public function summary(WhatsAppMessageFilterData $filters): array
    {
        $sent = $this->messages->count($filters->withStatus('sent'));
        $delivered = $this->messages->count($filters->withStatus('delivered'));
        $read = $this->messages->count($filters->withStatus('read'));
        $notSent = $this->messages->count($filters->withStatus('not_sent'));
        $failed = $this->messages->count($filters->withStatus('failed'));
        $decided = $sent + $notSent;
        $codes = $this->messages->problemCodeCounts($filters);
        $topCode = array_key_first($codes);
        $top = $topCode !== null ? WhatsAppErrorExplanation::for($topCode !== '' ? (string) $topCode : null) : null;

        return [
            'sent' => $sent,
            'delivered' => $delivered,
            'read' => $read,
            'read_percent' => $delivered > 0 ? (int) floor($read * 100 / $delivered) : null,
            'problems' => $notSent + $failed,
            'not_sent' => $notSent,
            'failed' => $failed,
            'failure_rate' => $decided > 0 ? round(($notSent + $failed) * 100 / $decided, 1) : null,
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
     * Everything the detail view shows about one message from its outbound row, or null when it
     * does not exist. `reminder_id` names the reminder log row behind a reminder, for the caller
     * to add with withReminder(); it is never sent to the browser.
     *
     * @return array<string, mixed>|null
     */
    public function details(int $id): ?array
    {
        $message = $this->messages->find($id);

        if ($message === null) {
            return null;
        }

        $reminder = $this->messages->remindersFor([$message])[(int) $message->id] ?? null;
        $names = $this->messages->userNames(array_values(array_filter([
            $message->therapist_id !== null ? (int) $message->therapist_id : null,
            $message->user_id !== null ? (int) $message->user_id : self::contextUserId($message),
        ])));
        $row = $this->row($message, $reminder, $names);

        return [
            ...$row,
            'reminder_id' => $reminder !== null ? (int) $reminder->id : null,
            'is_reminder' => false,
            'type_name' => $row['type_label'],
            'template_name' => $row['type_label'],
            'recipient_kind_label' => $row['to_name'],
            'phone' => null,
            'message' => [
                'stored' => false,
                'missing_note' => 'The text of this message is not stored. It used the approved '.$row['type_label'].' template.',
                'buttons' => [],
            ],
            'timeline' => $this->timeline($message),
            'problem' => $message->status === OutboundMessage::STATUS_FAILED ? $this->problem($message) : null,
            'taps' => (int) $message->button_taps > 0 ? [[
                'label' => ($message->last_button_text ?? 'A button').((int) $message->button_taps > 1 ? ' (last of '.(int) $message->button_taps.' taps)' : ''),
                'at' => $this->stamp($message->last_button_at),
            ]] : [],
            'clicks' => [],
            'pricing' => $message->pricing_category !== null || $message->billable !== null ? [
                'category' => $message->pricing_category !== null ? ucfirst(str_replace('_', ' ', (string) $message->pricing_category)) : 'Not reported',
                'billable' => $message->billable === null ? 'Not reported' : ($message->billable ? 'Yes' : 'No'),
            ] : null,
        ];
    }

    /**
     * A reminder's detail: the reminder log knows more about it, so its text, phone, timeline and
     * actions win, while this row's id, status and type, which the list shows, stay.
     *
     * @param  array<string, mixed>  $message  details()
     * @param  array<string, mixed>  $reminder  WhatsAppReminderAdminService::details()
     * @return array<string, mixed>
     */
    public static function withReminder(array $message, array $reminder): array
    {
        return [
            ...$reminder,
            ...array_intersect_key($message, array_flip(['id', 'status', 'status_label', 'status_tone', 'progress', 'is_problem', 'is_backfill', 'type_label', 'type_key', 'is_private', 'from_name', 'from_note', 'to_name', 'to_note'])),
            'is_reminder' => true,
            'problem' => $message['problem'] ?? $reminder['problem'],
            'pricing' => $reminder['pricing'] ?? $message['pricing'],
            'message' => [...$reminder['message'], 'missing_note' => 'Message text was not stored for reminders sent before detailed logging.'],
        ];
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function row(OutboundMessage $message, ?AppointmentReminderMessage $reminder, array $names): array
    {
        [$status, $label, $tone, $progress] = self::status($message);
        $templateKey = (string) $message->template_key;
        $sentAt = $this->local($message->created_at);
        $lastUpdate = $message->last_status_at ?? $message->failed_at ?? $message->read_at ?? $message->delivered_at ?? $message->sent_at;
        $lastUpdate = $lastUpdate !== null ? $this->local($lastUpdate) : null;
        $recipientId = $message->user_id !== null ? (int) $message->user_id : self::contextUserId($message);
        $private = $templateKey === 'reminder_private';

        return [
            'id' => EncryptedId::encode((int) $message->id),
            'sent_label' => $sentAt->format('M j, Y g:i A'),
            'sent_date' => $sentAt->format($sentAt->isCurrentYear() ? 'M j' : 'M j, Y'),
            'sent_time' => $sentAt->format('g:i A'),
            'sent_iso' => $sentAt->toIso8601String(),
            'sent_relative' => $sentAt->diffForHumans(),
            'from_name' => $message->therapist_id !== null ? ($names[(int) $message->therapist_id] ?? $reminder?->therapist_name ?? 'Therapist') : 'TheraLink',
            'from_note' => $reminder !== null ? ($private ? 'Private' : ($reminder->practice_name ?: 'Clinic')) : '',
            'to_name' => $reminder?->patient_name ?: ($reminder?->recipient_name ?: ($recipientId !== null ? ($names[$recipientId] ?? 'User #'.$recipientId) : self::unknownRecipient($templateKey))),
            'to_note' => $reminder !== null ? collect([$reminder->patient_file_no, $reminder->recipient_masked])->filter()->join(' · ') : '',
            'is_guardian' => $reminder?->recipient_kind === 'guardian',
            'type_key' => $templateKey,
            'type_label' => self::TYPE_LABELS[$templateKey] ?? 'Other',
            'is_private' => $private,
            'about_label' => $reminder !== null ? $this->appointmentLabel($reminder) : null,
            'about_title' => $reminder !== null ? $this->appointmentLabel($reminder, full: true) : null,
            'about_note' => $reminder !== null ? ($private ? 'Private session' : ($reminder->location_label ?: 'Clinic')) : '',
            'status' => $status,
            'status_label' => $label,
            'status_tone' => $tone,
            'progress' => $progress,
            'is_problem' => $message->status === OutboundMessage::STATUS_FAILED,
            'is_backfill' => $message->isBackfill(),
            'last_update_label' => $lastUpdate !== null ? self::shortStamp($lastUpdate, $sentAt) : null,
            'last_update_title' => $lastUpdate?->format('M j, Y g:i A'),
            'last_update_relative' => $lastUpdate?->diffForHumans(),
            'last_update_iso' => $lastUpdate?->toIso8601String(),
            'status_title' => $this->statusSteps($message, $label, $sentAt),
            'reason' => $message->status === OutboundMessage::STATUS_FAILED ? WhatsAppErrorExplanation::for($message->error_code)->label : null,
        ];
    }

    /**
     * Key, label, badge tone and how many of sent, delivered, read it reached. A failed row with
     * a wamid failed after Meta accepted it; without one it never left.
     *
     * @return array{0: string, 1: string, 2: string, 3: int}
     */
    private static function status(OutboundMessage $message): array
    {
        return match ((string) $message->status) {
            OutboundMessage::STATUS_QUEUED => ['queued', 'Queued', 'amber', 0],
            OutboundMessage::STATUS_SENT => ['sent', 'Sent', 'blue', 1],
            OutboundMessage::STATUS_DELIVERED => ['delivered', 'Delivered', 'teal', 2],
            OutboundMessage::STATUS_READ => ['read', 'Read', 'green', 3],
            OutboundMessage::STATUS_FAILED => $message->provider_sid !== null
                ? ['failed', 'Failed', 'red', $message->delivered_at !== null ? 2 : 1]
                : ['not_sent', 'Not sent', 'red', 0],
            default => [(string) $message->status, ucfirst((string) $message->status), 'muted', 0],
        };
    }

    private static function contextUserId(OutboundMessage $message): ?int
    {
        return $message->context_type === MessageContext::USER && $message->context_id !== null ? (int) $message->context_id : null;
    }

    private static function unknownRecipient(string $templateKey): string
    {
        return $templateKey === OutboundMessage::TEMPLATE_AUTO_REPLY ? 'Someone who wrote in' : 'Not recorded';
    }

    /**
     * The appointment on one line: "Today · 7:00 PM", "Mon, Nov 16 · 7:00 PM", the year only when
     * it is not this year. Full is the long form for the tooltip. Date and time are the wall clock
     * of the appointment's own timezone, so "today" is judged there too.
     */
    private function appointmentLabel(AppointmentReminderMessage $reminder, bool $full = false): ?string
    {
        if ($reminder->appointment_date === null) {
            return null;
        }

        $timezone = $reminder->appointment_timezone ?: (string) config('app.timezone');
        $date = CarbonImmutable::parse($reminder->appointment_date->toDateString().' '.($reminder->appointment_time ?? '00:00:00'), $timezone);
        $hasTime = $reminder->appointment_time !== null;

        if ($full) {
            return $date->format('l, F j, Y').($hasTime ? ' at '.$date->format('g:i A') : '');
        }

        $today = CarbonImmutable::now($timezone)->startOfDay();
        $day = match ($date->toDateString()) {
            $today->toDateString() => 'Today',
            $today->addDay()->toDateString() => 'Tomorrow',
            default => $date->format($date->year === $today->year ? 'D, M j' : 'D, M j, Y'),
        };

        return $day.($hasTime ? ' · '.$date->format('g:i A') : '');
    }

    /**
     * When it reached each step, for the status badge's tooltip, one step per line. A step on the
     * day it was sent shows only its time.
     */
    private function statusSteps(OutboundMessage $message, string $label, CarbonImmutable $sentAt): string
    {
        $failedLabel = $message->status === OutboundMessage::STATUS_FAILED && $message->provider_sid === null ? 'Not sent' : 'Failed';
        $lines = [];

        foreach (['sent_at' => 'Sent', 'delivered_at' => 'Delivered', 'read_at' => 'Read', 'failed_at' => $failedLabel] as $column => $step) {
            if ($message->{$column} !== null) {
                $lines[] = $step.': '.self::shortStamp($this->local($message->{$column}), $sentAt);
            }
        }

        if ($lines === [] && $message->queued_at !== null) {
            $lines[] = 'Queued: '.self::shortStamp($this->local($message->queued_at), $sentAt);
        }

        return $lines !== [] ? implode("\n", $lines) : $label;
    }

    /** Only the time on the reference's day, else the date too; the year only when it differs. */
    private static function shortStamp(CarbonImmutable $at, CarbonImmutable $reference): string
    {
        if ($at->isSameDay($reference)) {
            return $at->format('g:i A');
        }

        return $at->format($at->isCurrentYear() ? 'M j, g:i A' : 'M j, Y, g:i A');
    }

    /**
     * The steps the outbound row recorded, in order. "Read: not reported" follows a delivery with
     * no read: WhatsApp only reports reads when the recipient has read receipts on.
     *
     * @return list<array<string, mixed>>
     */
    private function timeline(OutboundMessage $message): array
    {
        $notSent = $message->status === OutboundMessage::STATUS_FAILED && $message->provider_sid === null;
        $steps = [];

        foreach ([
            'queued_at' => ['Queued', 'amber'],
            'sent_at' => ['Accepted by Meta', 'blue'],
            'delivered_at' => ['Delivered', 'teal'],
            'read_at' => ['Read', 'green'],
            'failed_at' => [$notSent ? 'Not sent' : 'Failed', 'red'],
        ] as $column => [$label, $tone]) {
            if ($message->{$column} === null) {
                continue;
            }

            $steps[] = [
                'key' => $column,
                'type' => $column,
                'label' => $label,
                'tone' => $tone,
                'at' => $this->stamp($message->{$column}),
                'at_iso' => $this->local($message->{$column})->toIso8601String(),
                'note' => $column === 'failed_at' ? WhatsAppErrorExplanation::for($message->error_code)->label : null,
                'raw' => null,
                'raw_pruned' => false,
                'hint' => null,
            ];
        }

        if ($message->delivered_at !== null && $message->read_at === null && $message->status !== OutboundMessage::STATUS_FAILED) {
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
                'hint' => 'WhatsApp only reports reads when the recipient has read receipts on. This does not mean the message is unread.',
            ];
        }

        return $steps;
    }

    /**
     * @return array<string, mixed>
     */
    private function problem(OutboundMessage $message): array
    {
        $explanation = WhatsAppErrorExplanation::for($message->error_code);

        return [
            'stage' => $message->provider_sid === null ? 'Not sent: it never reached the recipient' : 'Failed after Meta sent it',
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
}
