<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Enums\AppointmentLinkPurpose;
use App\Domains\Appointments\Models\AppointmentReminderMessage;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentLinkCodeService;
use App\Domains\Automation\Clients\MetaGraphDiagnosticClient;
use App\Domains\Automation\DTO\WhatsAppTemplateMessage;
use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Models\WhatsAppOrphanEvent;
use App\Domains\Automation\Support\WhatsAppTemplatePayloadBuilder;
use App\Domains\Patients\Models\Patient;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class WhatsAppDiagnoseCommand extends Command
{
    private const int META_TEXT_PARAMETER_LIMIT = 1024;

    protected $signature = 'whatsapp:diagnose
        {--wamid=* : WhatsApp message ID; repeat for multiple messages}
        {--days=14 : Analytics look-back in days (1-90)}
        {--country=LB : ISO 3166-1 alpha-2 country filter}';

    protected $description = 'Read-only end-to-end WhatsApp and Meta delivery diagnostic';

    /** @var array<string, array<string, mixed>> */
    private array $local = [];

    /** @var array<string, mixed> */
    private array $meta = [];

    public function handle(
        MetaGraphDiagnosticClient $graph,
        WhatsAppTemplatePayloadBuilder $payloads,
        AppointmentLinkCodeService $links,
    ): int {
        $wamids = array_values(array_unique(array_filter(array_map('trim', (array) $this->option('wamid')))));
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
        $country = strtoupper(trim((string) $this->option('country')));

        if ($wamids === []) {
            $this->error('At least one --wamid is required. Repeat the option to diagnose multiple messages.');

            return self::INVALID;
        }

        if (! is_int($days) || $days < 1 || $days > 90) {
            $this->error('--days must be an integer from 1 to 90 (Meta template analytics supports at most 90 days).');

            return self::INVALID;
        }

        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            $this->error('--country must be a two-letter ISO country code.');

            return self::INVALID;
        }

        $this->enforceSelectOnly(DB::connection());
        $this->info('WhatsApp diagnostic (READ ONLY)');
        $this->line('Generated: '.CarbonImmutable::now()->toIso8601String());
        $this->line('Graph version: '.(string) config('services.meta_whatsapp.api_version'));
        $this->line('Window: '.$days.' day(s); country: '.$country);
        $this->line('Credentials: loaded from config; access token and app secret are never printed.');

        $this->sectionA($wamids, $payloads, $links);
        $this->sectionB($graph, $days, $country);
        $this->sectionC($wamids);

        return self::SUCCESS;
    }

    /** @param list<string> $wamids */
    private function sectionA(array $wamids, WhatsAppTemplatePayloadBuilder $payloads, AppointmentLinkCodeService $links): void
    {
        $this->newLine();
        $this->info('SECTION A — OUR SIDE');

        foreach ($wamids as $wamid) {
            $this->newLine();
            $this->line('WAMID: '.$wamid);

            try {
                $reminder = AppointmentReminderMessage::query()
                    ->with(['events' => static fn ($query) => $query->orderBy('occurred_at')->orderBy('id')])
                    ->where('wamid', $wamid)
                    ->first();
                $outbound = OutboundMessage::query()->where('provider_sid', $wamid)->first();
                $orphans = WhatsAppOrphanEvent::query()->where('wamid', $wamid)->orderBy('occurred_at')->orderBy('id')->get();
            } catch (Throwable $e) {
                $this->line('Database read error: '.$e->getMessage());
                $this->local[$wamid] = ['database_error' => true];

                continue;
            }

            $facts = [
                'reminder' => $reminder,
                'outbound' => $outbound,
                'error_codes' => [],
                'payload_flags' => [],
                'event_types' => [],
            ];

            if ($reminder === null) {
                $this->line('Reminder record: not found.');
            } else {
                $appointment = $reminder->appointment_schedule_id !== null
                    ? AppointmentSchedule::query()->find((int) $reminder->appointment_schedule_id)
                    : null;
                $patient = $reminder->patient_id !== null
                    ? Patient::query()->withTrashed()->with('user')->find((int) $reminder->patient_id)
                    : null;

                $this->json('Patient / appointment / template', [
                    'patient' => [
                        'id' => $reminder->patient_id,
                        'name_at_send' => $reminder->patient_name,
                        'current_name' => $patient?->fullName(),
                        'stored_phone_current' => $patient?->user?->phone,
                    ],
                    'recipient' => [
                        'kind' => $reminder->recipient_kind,
                        'name_at_send' => $reminder->recipient_name,
                        'phone_at_send' => $reminder->recipient_phone,
                    ],
                    'appointment' => [
                        'id' => $reminder->appointment_schedule_id,
                        'date_at_send' => $reminder->appointment_date?->toDateString(),
                        'time_at_send' => $reminder->appointment_time,
                        'timezone_at_send' => $reminder->appointment_timezone,
                        'current_status' => $appointment?->status?->value,
                    ],
                    'template' => $reminder->template,
                    'language' => $reminder->language,
                ]);

                $payloadResult = $this->payloadFor($reminder, $payloads, $links);
                $facts['payload_flags'] = $payloadResult['flags'];
                $facts['payload_available'] = $payloadResult['payload'] !== null;
                $this->json('Exact payload reconstruction', $payloadResult);

                $events = $reminder->events->map(function ($event) use (&$facts): array {
                    $code = $event->error_code !== null ? (string) $event->error_code : null;
                    if ($code !== null) {
                        $facts['error_codes'][] = $code;
                    }
                    $facts['event_types'][] = $event->type->value;

                    return [
                        'type' => $event->type->value,
                        'occurred_at' => $event->occurred_at?->toIso8601String(),
                        'received_at' => $event->received_at?->toIso8601String(),
                        'error_code' => $code,
                        'error_title' => $event->error_title,
                        'error_message' => $event->error_message,
                        'error_details' => $event->error_details,
                        'detail' => $event->detail,
                        'raw' => $event->raw,
                    ];
                })->all();
                $this->json('Stored timeline (full retained raw status JSON)', $events);
            }

            $this->json('Stored Meta send response', [
                'available' => false,
                'reason' => 'The application stores the returned wamid only; contacts[0].input, contacts[0].wa_id, and messages[0].message_status were not persisted.',
                'wamid' => $outbound?->provider_sid ?? $reminder?->wamid,
                'outbound_status' => $outbound?->status,
            ]);

            if ($outbound?->error_code !== null) {
                $facts['error_codes'][] = (string) $outbound->error_code;
            }

            $this->json('Outbound message row', $outbound === null ? null : [
                'id' => $outbound->id,
                'template_key' => $outbound->template_key,
                'status' => $outbound->status,
                'error_code' => $outbound->error_code,
                'error_title' => $outbound->error_title,
                'error_message' => $outbound->error_message,
                'error_details' => $outbound->error_details,
                'sent_at' => $outbound->sent_at?->toIso8601String(),
                'delivered_at' => $outbound->delivered_at?->toIso8601String(),
                'read_at' => $outbound->read_at?->toIso8601String(),
                'failed_at' => $outbound->failed_at?->toIso8601String(),
            ]);
            $this->json('Orphan status events', $orphans->map(static fn ($event): array => [
                'type' => $event->type,
                'occurred_at' => $event->occurred_at?->toIso8601String(),
                'error_code' => $event->error_code,
                'error_title' => $event->error_title,
                'error_message' => $event->error_message,
                'error_details' => $event->error_details,
                'pricing_category' => $event->pricing_category,
                'billable' => $event->billable,
                'button_text' => $event->button_text,
                'raw' => $event->raw,
            ])->all());

            $storedDigits = preg_replace('/\D+/', '', (string) ($reminder?->recipient_phone ?? '')) ?? '';
            $this->json('WAMID prefix decode', $this->decodeWamid($wamid, $storedDigits));
            $this->json('meta_whatsapp_webhook.dropped log lines mentioning this WAMID', $this->matchingLogLines($wamid));
            $this->json('failed_jobs rows mentioning this WAMID', $this->rowsMentioning('failed_jobs', ['id', 'uuid', 'queue', 'failed_at', 'payload', 'exception'], $wamid));
            $this->json('system_errors rows mentioning this WAMID', $this->rowsMentioning('system_errors', ['id', 'created_at', 'message_stack_trace', 'url'], $wamid));

            $facts['error_codes'] = array_values(array_unique($facts['error_codes']));
            $this->local[$wamid] = $facts;
        }
    }

    private function sectionB(MetaGraphDiagnosticClient $graph, int $days, string $country): void
    {
        $this->newLine();
        $this->info('SECTION B — META SIDE (GET ONLY)');

        $phoneId = trim((string) config('services.meta_whatsapp.phone_number_id'));
        $wabaId = trim((string) config('services.meta_whatsapp.waba_id'));

        if ($phoneId === '' || $wabaId === '') {
            $this->line('Meta IDs missing from config; Graph reads cannot run.');
            $this->meta = ['configuration_error' => true];

            return;
        }

        $phone = $graph->get(rawurlencode($phoneId), ['fields' => implode(',', [
            'display_phone_number', 'verified_name', 'name_status', 'new_name_status', 'quality_rating',
            'messaging_limit_tier', 'status', 'code_verification_status', 'platform_type', 'throughput', 'health_status',
        ])]);
        $waba = $graph->get(rawurlencode($wabaId), [
            'fields' => 'name,account_review_status,health_status,business_verification_status',
        ]);
        $subscriptions = $graph->get(rawurlencode($wabaId).'/subscribed_apps');

        $this->graphResult('Phone number', $phone);
        $this->graphResult('WABA', $waba);
        $this->graphResult('Webhook subscription', $subscriptions);

        $templateNames = [
            WhatsAppTemplate::AppointmentReminder->metaName(),
            WhatsAppTemplate::AppointmentReminderPrivate->metaName(),
        ];
        $templates = [];
        $templateIds = [];

        foreach ($templateNames as $name) {
            $result = $graph->get(rawurlencode($wabaId).'/message_templates', [
                'name' => $name,
                'fields' => 'id,name,status,category,language,quality_score,rejected_reason,message_send_ttl_seconds',
                'limit' => 100,
            ]);
            $templates[$name] = $result;
            $this->graphResult('Template '.$name, $result);

            if ($result['ok'] && is_array($result['data'])) {
                foreach ((array) ($result['data']['data'] ?? []) as $template) {
                    if (is_array($template) && isset($template['id'])) {
                        $templateIds[] = (string) $template['id'];
                    }
                }
            }
        }

        $end = CarbonImmutable::now('UTC');
        $start = $end->subDays($days);
        $templateAnalytics = $templateIds === []
            ? ['ok' => false, 'http_status' => null, 'data' => null, 'error' => ['code' => null, 'subcode' => null, 'message' => 'No reminder template IDs were returned; analytics request skipped.', 'fbtrace_id' => null]]
            : $graph->get(rawurlencode($wabaId).'/template_analytics', [
                'start' => $start->getTimestamp(),
                'end' => $end->getTimestamp(),
                'granularity' => 'DAILY',
                'template_ids' => json_encode(array_values(array_unique($templateIds)), JSON_THROW_ON_ERROR),
                'metric_types' => json_encode(['SENT', 'DELIVERED', 'READ'], JSON_THROW_ON_ERROR),
            ]);

        $analyticsField = sprintf(
            'analytics.start(%d).end(%d).granularity(DAY).phone_numbers([%s]).country_codes(["%s"])',
            $start->getTimestamp(),
            $end->getTimestamp(),
            json_encode($phoneId, JSON_THROW_ON_ERROR),
            $country,
        );
        $messagingAnalytics = $graph->get(rawurlencode($wabaId), ['fields' => $analyticsField]);

        if (! $templateAnalytics['ok'] && $this->insightsNotEnabled($templateAnalytics)) {
            $this->line('Template analytics: insights are not enabled for this WABA. No enabling request was made.');
            $this->json('Template analytics Graph error', $templateAnalytics['error']);
        } else {
            $this->graphResult('Template analytics', $templateAnalytics);
        }
        $this->graphResult('Messaging analytics', $messagingAnalytics);

        $this->meta = compact('phone', 'waba', 'subscriptions', 'templates', 'templateAnalytics', 'messagingAnalytics');
        $this->json('health_status.can_send_message and error entities', [
            'phone' => $this->healthEvidence($phone),
            'waba' => $this->healthEvidence($waba),
        ]);
    }

    /** @param list<string> $wamids */
    private function sectionC(array $wamids): void
    {
        $this->newLine();
        $this->info('SECTION C — VERDICT');
        $health = $this->combinedHealth();
        $templateAssessment = $this->templateAssessment();
        $subscriptionProblem = ! (($this->meta['subscriptions']['ok'] ?? false) === true)
            || (array) data_get($this->meta, 'subscriptions.data.data', []) === [];

        foreach ($wamids as $wamid) {
            $facts = $this->local[$wamid] ?? [];
            $codes = (array) ($facts['error_codes'] ?? []);
            $events = (array) ($facts['event_types'] ?? []);
            $flags = (array) ($facts['payload_flags'] ?? []);
            $payloadAvailable = ($facts['payload_available'] ?? false) === true;
            $sentNotDelivered = in_array('sent', $events, true) && ! in_array('delivered', $events, true);
            $bucket = in_array('131026', $codes, true);

            $verdict = [
                'user_offline_beyond_ttl' => $this->cause(
                    $sentNotDelivered ? 'POSSIBLE_NOT_PROVABLE' : 'NO_SUPPORTING_EVIDENCE',
                    $sentNotDelivered ? 'Meta exposes no recipient online/offline state; a sent-without-delivered timeline is consistent with this but does not prove it.' : 'No stored sent-without-delivered sequence.',
                ),
                'user_blocked_business_number' => $this->cause(
                    $sentNotDelivered ? 'POSSIBLE_NOT_PROVABLE' : 'NO_SUPPORTING_EVIDENCE',
                    'Graph does not expose whether this user blocked this or another business number.',
                ),
                'latest_terms_not_accepted' => $this->cause(
                    $bucket ? 'CONSISTENT_WITH_META_BUCKET_ERROR' : 'NO_SUPPORTING_EVIDENCE',
                    $bucket ? '131026 includes this documented cause, but Meta does not distinguish it from the other causes in that bucket.' : 'No 131026 event was stored.',
                ),
                'outdated_whatsapp_client' => $this->cause(
                    $bucket ? 'CONSISTENT_WITH_META_BUCKET_ERROR' : 'NO_SUPPORTING_EVIDENCE',
                    $bucket ? '131026 includes this documented cause, but the client version is not exposed.' : 'No 131026 event was stored.',
                ),
                'experiment_group' => $this->cause(
                    in_array('130472', $codes, true) ? 'CONFIRMED_BY_ERROR_CODE' : 'NO_SUPPORTING_EVIDENCE',
                    in_array('130472', $codes, true) ? 'Meta returned 130472 for this message.' : 'No 130472 event was stored.',
                ),
                'restricted_country' => $this->cause(
                    in_array('130497', $codes, true) ? 'CONFIRMED_BY_ERROR_CODE' : 'NO_SUPPORTING_EVIDENCE',
                    in_array('130497', $codes, true) ? 'Meta returned 130497 for this message.' : 'No 130497 event was stored; do not infer a restriction from the country alone.',
                ),
                'sender_or_waba_health' => $this->cause($health['status'], $health['evidence']),
                'template_quality' => $this->cause($templateAssessment['status'], $templateAssessment['evidence']),
                'our_payload' => $this->cause(
                    ! $payloadAvailable ? 'UNAVAILABLE' : ($flags === [] ? 'NO_PROBLEM_FOUND' : 'PROBLEM_FOUND'),
                    ! $payloadAvailable ? 'The historical payload could not be fully reconstructed; see Section A unavailable_reasons.' : ($flags === [] ? 'The reconstructed final variables contain none of the requested whitespace or length violations.' : implode(' | ', $flags)),
                ),
                'our_webhook' => $this->cause($subscriptionProblem ? 'PROBLEM_OR_UNVERIFIED' : 'SUBSCRIPTION_PRESENT', $subscriptionProblem ? 'The subscribed_apps GET failed or returned no app; inspect Section B and any dropped log matches in Section A.' : 'Meta returned at least one subscribed app; stored status gaps can still reflect signature/routing/queue failures.'),
            ];

            $this->json($wamid, $verdict);
        }
    }

    /** @return array{payload: ?array<string, mixed>, flags: list<string>, unavailable_reasons: list<string>} */
    private function payloadFor(AppointmentReminderMessage $message, WhatsAppTemplatePayloadBuilder $payloads, AppointmentLinkCodeService $links): array
    {
        $reasons = [];
        $template = $this->templateByMetaName((string) $message->template);
        $phone = (string) ($message->recipient_phone ?? '');
        $body = $message->body_parameters;

        if ($template === null) {
            $reasons[] = 'Template enum not found for stored template name.';
        }
        if ($phone === '') {
            $reasons[] = 'Recipient phone snapshot is unavailable.';
        }
        if (! is_array($body)) {
            $reasons[] = 'Final body parameter snapshot is unavailable (for example, a backfill row).';
        }
        if ($message->appointment_schedule_id === null) {
            $reasons[] = 'Appointment ID is unavailable, so deterministic URL button suffixes cannot be reconstructed.';
        }

        $flags = [];
        foreach (is_array($body) ? $body : [] as $index => $value) {
            $value = (string) $value;
            foreach (["\n" => 'newline', "\r" => 'carriage return', "\t" => 'tab'] as $needle => $label) {
                if (str_contains($value, $needle)) {
                    $flags[] = 'body parameter '.($index + 1).' contains a '.$label;
                }
            }
            if (preg_match('/ {5,}/', $value) === 1) {
                $flags[] = 'body parameter '.($index + 1).' contains more than 4 consecutive spaces';
            }
            if (mb_strlen($value) > self::META_TEXT_PARAMETER_LIMIT) {
                $flags[] = 'body parameter '.($index + 1).' exceeds '.self::META_TEXT_PARAMETER_LIMIT.' characters';
            }
        }

        if ($reasons !== []) {
            return ['payload' => null, 'flags' => $flags, 'unavailable_reasons' => $reasons];
        }

        $appointmentId = (int) $message->appointment_schedule_id;
        $buttons = match ($template) {
            WhatsAppTemplate::AppointmentReminder, WhatsAppTemplate::BookingConfirmed => [
                0 => $links->codeForDiagnostic($appointmentId, AppointmentLinkPurpose::Map),
                1 => $links->codeForDiagnostic($appointmentId, AppointmentLinkPurpose::Contact),
            ],
            WhatsAppTemplate::AppointmentReminderPrivate => [
                0 => $links->codeForDiagnostic($appointmentId, AppointmentLinkPurpose::Contact),
            ],
            default => [],
        };
        $meta = new WhatsAppTemplateMessage($template, (string) $message->language, array_values($body), $buttons);

        return [
            'payload' => $payloads->build(ltrim($phone, '+'), $meta, array_values($body)),
            'flags' => $flags,
            'unavailable_reasons' => [],
            'to_format' => 'digits only, including country code; no leading + (the live channel applies ltrim("+"))',
            'parameter_limit_checked' => self::META_TEXT_PARAMETER_LIMIT,
        ];
    }

    /** @return array<string, mixed> */
    private function decodeWamid(string $wamid, string $storedDigits): array
    {
        if (! str_starts_with($wamid, 'wamid.HBg')) {
            return ['decoded' => false, 'reason' => 'WAMID does not have the legacy HBg base64 prefix; no value was guessed.'];
        }

        $encoded = substr($wamid, strlen('wamid.'));
        $encoded = strtr($encoded, '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $decoded = base64_decode($encoded, true);

        if ($decoded === false || preg_match('/[1-9]\d{6,14}/', $decoded, $match) !== 1) {
            return ['decoded' => false, 'reason' => 'Prefix decoded, but no E.164-length digit sequence was present.'];
        }

        return [
            'decoded' => true,
            'phone_digits' => $match[0],
            'stored_phone_digits' => $storedDigits !== '' ? $storedDigits : null,
            'matches_stored_phone' => $storedDigits !== '' ? hash_equals($storedDigits, $match[0]) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rowsMentioning(string $table, array $columns, string $wamid): array
    {
        try {
            $searchColumns = array_values(array_filter($columns, static fn (string $column): bool => ! in_array($column, ['id', 'uuid', 'queue', 'failed_at', 'created_at', 'url'], true)));
            $rows = DB::table($table)
                ->select($columns)
                ->where(function ($query) use ($searchColumns, $wamid): void {
                    foreach ($searchColumns as $index => $column) {
                        $method = $index === 0 ? 'where' : 'orWhere';
                        $query->{$method}($column, 'like', '%'.$wamid.'%');
                    }
                })
                ->orderByDesc(in_array('failed_at', $columns, true) ? 'failed_at' : 'created_at')
                ->limit(100)
                ->get();

            return $rows->map(static fn (object $row): array => (array) $row)->all();
        } catch (Throwable $e) {
            return [['read_error' => $e->getMessage()]];
        }
    }

    /** @return list<string> */
    private function matchingLogLines(string $wamid): array
    {
        $matches = [];
        foreach (glob(storage_path('logs/laravel*.log')) ?: [] as $file) {
            $handle = @fopen($file, 'rb');
            if ($handle === false) {
                continue;
            }
            while (($line = fgets($handle)) !== false && count($matches) < 100) {
                if (str_contains($line, 'meta_whatsapp_webhook.dropped') && str_contains($line, $wamid)) {
                    $matches[] = basename($file).': '.rtrim($line);
                }
            }
            fclose($handle);
        }

        return $matches;
    }

    private function enforceSelectOnly(Connection $connection): void
    {
        $connection->beforeExecuting(static function (string $query): void {
            $sql = ltrim($query);
            if (preg_match('/^(select|with\b.*\bselect)\b/is', $sql) !== 1) {
                throw new RuntimeException('whatsapp:diagnose blocked a non-SELECT database statement.');
            }
        });
    }

    /** @param array<string, mixed> $result */
    private function graphResult(string $label, array $result): void
    {
        if ($result['ok']) {
            $this->json($label, $result['data']);

            return;
        }

        $this->json($label.' ERROR (continued)', [
            'http_status' => $result['http_status'],
            'code' => $result['error']['code'],
            'subcode' => $result['error']['subcode'],
            'message' => $result['error']['message'],
            'fbtrace_id' => $result['error']['fbtrace_id'],
        ]);
    }

    private function json(string $label, mixed $value): void
    {
        $this->line($label.':');
        $encoded = json_encode($this->redactCredentials($value), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $this->line($encoded !== false ? $encoded : 'null');
    }

    private function redactCredentials(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $child): mixed => $this->redactCredentials($child), $value);
        }
        if (is_object($value)) {
            return $this->redactCredentials((array) $value);
        }
        if (! is_string($value)) {
            return $value;
        }

        foreach (['access_token', 'app_secret'] as $key) {
            $secret = (string) config('services.meta_whatsapp.'.$key);
            if ($secret !== '') {
                $value = str_replace($secret, '[REDACTED '.$key.']', $value);
            }
        }

        return $value;
    }

    private function templateByMetaName(string $name): ?WhatsAppTemplate
    {
        foreach (WhatsAppTemplate::cases() as $template) {
            if ($template->metaName() === $name) {
                return $template;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $result */
    private function insightsNotEnabled(array $result): bool
    {
        if ((int) data_get($result, 'error.code', 0) === 200007) {
            return true;
        }

        $message = strtolower((string) data_get($result, 'error.message', ''));

        return str_contains($message, 'insight') && (str_contains($message, 'enable') || str_contains($message, 'confirm'));
    }

    /** @param array<string, mixed> $result */
    private function healthEvidence(array $result): array
    {
        if (! ($result['ok'] ?? false)) {
            return ['can_send_message' => null, 'errors' => [], 'query_error' => $result['error'] ?? null];
        }

        $health = data_get($result, 'data.health_status');

        return [
            'can_send_message' => is_array($health) ? ($health['can_send_message'] ?? null) : null,
            'errors' => $this->findKeyRecursive($health, 'errors'),
        ];
    }

    /** @return list<mixed> */
    private function findKeyRecursive(mixed $value, string $wanted): array
    {
        $found = [];
        if (! is_array($value)) {
            return $found;
        }
        foreach ($value as $key => $child) {
            if ($key === $wanted) {
                $found[] = $child;
            }
            array_push($found, ...$this->findKeyRecursive($child, $wanted));
        }

        return $found;
    }

    /** @return array{status: string, evidence: string} */
    private function combinedHealth(): array
    {
        $phone = $this->healthEvidence((array) ($this->meta['phone'] ?? []));
        $waba = $this->healthEvidence((array) ($this->meta['waba'] ?? []));
        $statuses = array_filter([$phone['can_send_message'], $waba['can_send_message']]);

        if ($statuses === []) {
            return ['status' => 'UNVERIFIED', 'evidence' => 'Health fields were unavailable or their GET requests failed; see Section B errors.'];
        }
        $problem = array_values(array_filter($statuses, static fn (mixed $status): bool => strtoupper((string) $status) !== 'AVAILABLE'));

        return [
            'status' => $problem === [] ? 'NO_PROBLEM_EXPOSED' : 'PROBLEM_EXPOSED',
            'evidence' => 'can_send_message='.implode(', ', array_map('strval', $statuses)).'; errors='.json_encode([$phone['errors'], $waba['errors']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
    }

    /** @return array{status: string, evidence: string} */
    private function templateAssessment(): array
    {
        $problems = [];
        $unverified = [];
        foreach ((array) ($this->meta['templates'] ?? []) as $name => $result) {
            if (! ($result['ok'] ?? false)) {
                $unverified[] = $name.': query failed';

                continue;
            }
            foreach ((array) data_get($result, 'data.data', []) as $template) {
                $status = strtoupper((string) ($template['status'] ?? ''));
                $quality = strtoupper((string) data_get($template, 'quality_score.score', data_get($template, 'quality_score', '')));
                if ($status !== 'APPROVED' || in_array($quality, ['LOW', 'RED'], true)) {
                    $problems[] = $name.': status='.$status.', quality='.$quality.', rejected_reason='.(string) ($template['rejected_reason'] ?? '');
                }
            }
        }

        if ($problems !== []) {
            return ['status' => 'PROBLEM_EXPOSED', 'evidence' => implode(' | ', $problems)];
        }
        if ($unverified !== []) {
            return ['status' => 'UNVERIFIED', 'evidence' => implode(' | ', $unverified)];
        }

        return ['status' => 'NO_PROBLEM_EXPOSED', 'evidence' => 'Queried template records expose no non-approved or low/paused condition.'];
    }

    /** @return array{status: string, evidence: string} */
    private function cause(string $status, string $evidence): array
    {
        return compact('status', 'evidence');
    }
}
