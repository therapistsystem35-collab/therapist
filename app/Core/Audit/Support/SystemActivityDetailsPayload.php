<?php

declare(strict_types=1);

namespace App\Core\Audit\Support;

final class SystemActivityDetailsPayload
{
    /** @param array<string, mixed> $row @return array<string, mixed> */
    public static function fromPresentedRow(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'timestamp' => (string) ($row['timestamp'] ?? '-'),
            'actor' => (string) ($row['actor'] ?? 'TheraLink (automatic)'),
            'actor_role' => (string) ($row['actor_role'] ?? 'Automatic'),
            'action' => (string) ($row['action'] ?? ''),
            'action_label' => (string) ($row['action_label'] ?? 'Activity'),
            'description' => (string) ($row['description'] ?? ''),
            'about' => (string) ($row['about'] ?? ''),
            'category' => self::categoryForAction(strtolower((string) ($row['action'] ?? ''))),
            'entity_type' => (string) ($row['entity_type'] ?? '-'),
            'entity_id' => (string) ($row['entity_id'] ?? '-'),
            'entity_url' => $row['entity_url'] ?? null,
            'details' => array_values(is_array($row['details'] ?? null) ? $row['details'] : []),
            'changes' => array_values(is_array($row['changes'] ?? null) ? $row['changes'] : []),
        ];
    }

    private static function categoryForAction(string $action): string
    {
        return match (true) {
            preg_match('/failed|blocked|locked|deleted|removed|revoked|cancelled|unlinked/', $action) === 1 => 'danger',
            str_starts_with($action, 'auth.') || str_starts_with($action, 'device.') || str_contains($action, 'password') || str_contains($action, 'lockout') => 'security',
            str_contains($action, 'backup') || str_contains($action, 'export') => 'export',
            str_contains($action, 'reminder') || str_contains($action, 'auto_') || str_contains($action, 'skipped') => 'automation',
            preg_match('/created|uploaded|opened|added/', $action) === 1 => 'create',
            preg_match('/updated|changed|\.set$|assigned|approved|transferred/', $action) === 1 => 'update',
            default => 'neutral',
        };
    }
}
