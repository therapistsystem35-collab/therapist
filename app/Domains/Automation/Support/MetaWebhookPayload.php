<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * Reads a WhatsApp Business Account webhook body down to what TheraLink acts on: delivery
 * statuses, who wrote in, and account events (quality and messaging limit, account updates).
 * Message text is dropped here and never queued or stored. Message changes for another phone
 * number id, and account changes for another WhatsApp Business Account, are skipped.
 */
final class MetaWebhookPayload
{
    /** Account-level fields. They carry no phone_number_id, so they are matched on the WABA id. */
    public const array ACCOUNT_FIELDS = ['phone_number_quality_update', 'account_update'];

    /**
     * @param  array<string, mixed>  $payload
     * @return array{statuses: list<array{id: string, status: string, timestamp: int, error_code: ?string, error_title: ?string}>, inbound: list<array{from: string, id: string, type: string}>, account: list<array{field: string, event: string, current_limit: ?string, max_daily_conversations_per_business: ?string}>}
     */
    public static function extract(array $payload, string $phoneNumberId, string $wabaId = ''): array
    {
        $statuses = [];
        $inbound = [];
        $account = [];

        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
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

                if ($field !== 'messages'
                    || (string) ($value['metadata']['phone_number_id'] ?? '') !== $phoneNumberId) {
                    continue;
                }

                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    $id = (string) ($status['id'] ?? '');

                    if ($id === '' || ! is_string($status['status'] ?? null)) {
                        continue;
                    }

                    $error = is_array($status['errors'][0] ?? null) ? $status['errors'][0] : [];

                    $statuses[] = [
                        'id' => $id,
                        'status' => $status['status'],
                        'timestamp' => (int) ($status['timestamp'] ?? 0),
                        'error_code' => isset($error['code']) ? (string) $error['code'] : null,
                        'error_title' => isset($error['title']) ? (string) $error['title'] : null,
                    ];
                }

                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $from = preg_replace('/\D+/', '', (string) ($message['from'] ?? '')) ?? '';

                    if ($from === '') {
                        continue;
                    }

                    $inbound[] = [
                        'from' => $from,
                        'id' => (string) ($message['id'] ?? ''),
                        'type' => (string) ($message['type'] ?? ''),
                    ];
                }
            }
        }

        return ['statuses' => $statuses, 'inbound' => $inbound, 'account' => $account];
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
