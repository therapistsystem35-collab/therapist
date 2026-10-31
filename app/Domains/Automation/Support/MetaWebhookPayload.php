<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * Reads a WhatsApp Business Account webhook body down to what TheraLink acts on: delivery
 * statuses and who wrote in. Message text is dropped here and never queued or stored. Changes
 * for another phone number id are skipped.
 */
final class MetaWebhookPayload
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{statuses: list<array{id: string, status: string, timestamp: int, error_code: ?string, error_title: ?string}>, inbound: list<array{from: string, id: string, type: string}>}
     */
    public static function extract(array $payload, string $phoneNumberId): array
    {
        $statuses = [];
        $inbound = [];

        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return ['statuses' => [], 'inbound' => []];
        }

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];

                if (($change['field'] ?? 'messages') !== 'messages'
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

        return ['statuses' => $statuses, 'inbound' => $inbound];
    }
}
