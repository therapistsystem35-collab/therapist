<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * Reads a WhatsApp Business Account webhook body down to what TheraLink acts on: delivery
 * statuses, who wrote in, and account events (quality and messaging limit, account updates).
 * Message text is dropped here and never queued or stored. Message changes for another phone
 * number id, and account changes for another WhatsApp Business Account, are skipped.
 *
 * A status also keeps Meta's error message and details, the pricing, and the raw status object
 * without the recipient's number, for the WhatsApp message log. An inbound button tap keeps the
 * id of the message it answers (context.id) and the button's text and payload: a template button
 * label, never anything the patient typed.
 */
final class MetaWebhookPayload
{
    /** Account-level fields. They carry no phone_number_id, so they are matched on the WABA id. */
    public const array ACCOUNT_FIELDS = ['phone_number_quality_update', 'account_update'];

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<array{reason: string, received_phone_number_id?: string}>|null  $drops  Optional: filled with why parts of the payload were skipped (reasons and the business phone_number_id only).
     * @return array{statuses: list<array{id: string, status: string, timestamp: int, error_code: ?string, error_title: ?string, error_message: ?string, error_details: ?string, pricing: ?array{billable: ?bool, pricing_model: ?string, category: ?string, type: ?string}, conversation_origin: ?string, raw: array<string, mixed>}>, inbound: list<array{from: string, id: string, type: string, timestamp: int, context_id: ?string, button_text: ?string, button_payload: ?string}>, account: list<array{field: string, event: string, current_limit: ?string, max_daily_conversations_per_business: ?string}>}
     */
    public static function extract(array $payload, string $phoneNumberId, string $wabaId = '', ?array &$drops = null): array
    {
        $statuses = [];
        $inbound = [];
        $account = [];

        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            $drops[] = ['reason' => 'wrong_object'];

            return ['statuses' => [], 'inbound' => [], 'account' => []];
        }

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            $entryId = is_array($entry) ? (string) ($entry['id'] ?? '') : '';

            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                $field = (string) ($change['field'] ?? 'messages');

                if (in_array($field, self::ACCOUNT_FIELDS, true)) {
                    if ($wabaId !== '' && $entryId === $wabaId) {
                        $account[] = [
                            'field' => $field,
                            'event' => self::scalar($value['event'] ?? null) ?? '',
                            'current_limit' => self::scalar($value['current_limit'] ?? null),
                            'max_daily_conversations_per_business' => self::scalar($value['max_daily_conversations_per_business'] ?? null),
                        ];
                    }

                    continue;
                }

                if ($field !== 'messages') {
                    continue;
                }

                if ((string) ($value['metadata']['phone_number_id'] ?? '') !== $phoneNumberId) {
                    $drops[] = [
                        'reason' => 'phone_number_id_mismatch',
                        'received_phone_number_id' => mb_substr(preg_replace('/\D+/', '', (string) ($value['metadata']['phone_number_id'] ?? '')) ?? '', 0, 32),
                    ];

                    continue;
                }

                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    $id = (string) ($status['id'] ?? '');

                    if ($id === '' || ! is_string($status['status'] ?? null)) {
                        if ($id === '') {
                            $drops[] = ['reason' => 'empty_status_id'];
                        }

                        continue;
                    }

                    $error = is_array($status['errors'][0] ?? null) ? $status['errors'][0] : [];

                    $statuses[] = [
                        'id' => $id,
                        'status' => $status['status'],
                        'timestamp' => (int) ($status['timestamp'] ?? 0),
                        'error_code' => isset($error['code']) ? (string) $error['code'] : null,
                        'error_title' => isset($error['title']) ? (string) $error['title'] : null,
                        'error_message' => self::text($error['message'] ?? null),
                        'error_details' => self::text($error['error_data']['details'] ?? null),
                        'pricing' => self::pricing($status['pricing'] ?? null),
                        'conversation_origin' => self::scalar($status['conversation']['origin']['type'] ?? null),
                        'raw' => self::raw($status),
                    ];
                }

                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $from = preg_replace('/\D+/', '', (string) ($message['from'] ?? '')) ?? '';

                    if ($from === '') {
                        continue;
                    }

                    $reply = self::buttonReply($message);

                    $inbound[] = [
                        'from' => $from,
                        'id' => (string) ($message['id'] ?? ''),
                        'type' => (string) ($message['type'] ?? ''),
                        'timestamp' => (int) ($message['timestamp'] ?? 0),
                        'context_id' => self::text($message['context']['id'] ?? null),
                        'button_text' => $reply['text'],
                        'button_payload' => $reply['payload'],
                    ];
                }
            }
        }

        return ['statuses' => $statuses, 'inbound' => $inbound, 'account' => $account];
    }

    /**
     * A quick reply tap ("button") or an interactive reply button ("interactive.button_reply"):
     * the button's label and payload. Both null for any other message.
     *
     * @param  array<string, mixed>  $message
     * @return array{text: ?string, payload: ?string}
     */
    private static function buttonReply(array $message): array
    {
        $type = (string) ($message['type'] ?? '');

        if ($type === 'button') {
            return ['text' => self::text($message['button']['text'] ?? null, 255), 'payload' => self::text($message['button']['payload'] ?? null, 255)];
        }

        if ($type === 'interactive' && is_array($message['interactive']['button_reply'] ?? null)) {
            $reply = $message['interactive']['button_reply'];

            return ['text' => self::text($reply['title'] ?? null, 255), 'payload' => self::text($reply['id'] ?? null, 255)];
        }

        return ['text' => null, 'payload' => null];
    }

    /**
     * @return array{billable: ?bool, pricing_model: ?string, category: ?string, type: ?string}|null
     */
    private static function pricing(mixed $pricing): ?array
    {
        if (! is_array($pricing)) {
            return null;
        }

        return [
            'billable' => is_bool($pricing['billable'] ?? null) ? $pricing['billable'] : null,
            'pricing_model' => self::scalar($pricing['pricing_model'] ?? null),
            'category' => self::scalar($pricing['category'] ?? null),
            'type' => self::scalar($pricing['type'] ?? null),
        ];
    }

    /**
     * The status object as Meta sent it, minus the recipient's number. Too large an object is
     * replaced by a notice, so one odd payload cannot bloat the queue or the log.
     *
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private static function raw(array $status): array
    {
        unset($status['recipient_id']);

        $max = (int) config('whatsapp_reminder_log.raw_payload_max_bytes', 16384);

        return strlen((string) json_encode($status)) <= $max
            ? $status
            : ['notice' => 'Raw status was larger than '.$max.' bytes and was not kept.'];
    }

    /** Free text from the payload (an error message, a button label), trimmed and capped. */
    private static function text(mixed $value, int $max = 2000): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text !== '' ? mb_substr($text, 0, $max) : null;
    }

    /** A short scalar from the payload; anything else (an object, a long string) is dropped. */
    private static function scalar(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text !== '' && mb_strlen($text) <= 64 ? $text : null;
    }
}
