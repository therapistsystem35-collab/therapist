<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Support;

use Illuminate\Support\Str;

/**
 * Client payload for Pattern A Alpine draft details modal (list page).
 *
 * @phpstan-type DiffRow array{field: string, label: string, previous: string, current: string, changed: bool}
 */
final class SystemActivityDetailsPayload
{
    /** @var array<string, string> */
    private const FIELD_LABELS = [
        'reffered_by' => 'Referred By',
        'medicationm_name' => 'Medication Name',
        'eequipment' => 'Equipment',
        'target_munscle' => 'Target Muscle',
        'difficulety_klevel' => 'Difficulty Level',
        'diagnose' => 'Diagnosis',
        'alchohol_use' => 'Alcohol Use',
    ];

    /**
     * @param  array<string, mixed>  $row  Presented activity row from SystemActivityAdminService
     * @return array<string, mixed>
     */
    public static function fromPresentedRow(array $row): array
    {
        $action = strtolower((string) ($row['action'] ?? ''));
        $category = self::categoryForAction($action);
        $snapshot = self::decodeJsonObject((string) ($row['new_values'] ?? ''));
        $description = (string) ($row['description'] ?? '');
        $entityDisplayName = (string) ($row['entity_type_label'] ?? '');

        if ($action === 'patient.document_uploaded' && self::nonEmptyString($snapshot['file_name'] ?? null)) {
            $entityDisplayName = trim((string) $snapshot['file_name']);
            $description = (string) ($row['actor'] ?? '').' uploaded a patient document: '.$entityDisplayName.'.';
        } elseif ($action === 'appointment.patient.changed' && self::nonEmptyString($snapshot['guest_patient_name'] ?? null)) {
            $entityDisplayName = trim((string) $snapshot['guest_patient_name']);
            $description = (string) ($row['actor'] ?? '').' changed the appointment patient to '.$entityDisplayName.'.';
        } elseif ($entityDisplayName === '') {
            $entityDisplayName = (string) ($row['entity_type_label'] ?? '-');
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'row_number' => $row['row_number'] ?? null,
            'timestamp' => (string) ($row['timestamp'] ?? '-'),
            'actor' => (string) ($row['actor'] ?? 'System'),
            'action' => (string) ($row['action'] ?? ''),
            'action_label' => (string) ($row['action_label'] ?? ''),
            'description' => $description,
            'category' => $category,
            'entity_type' => (string) ($row['entity_type'] ?? '-'),
            'entity_type_label' => (string) ($row['entity_type_label'] ?? '-'),
            'entity_id' => (string) ($row['entity_id'] ?? '-'),
            'entity_label' => (string) ($row['entity_label'] ?? '-'),
            'entity_url' => $row['entity_url'] ?? null,
            'entity_display_name' => $entityDisplayName,
            'diff_rows' => self::diffRows(
                (string) ($row['old_values'] ?? ''),
                (string) ($row['new_values'] ?? ''),
            ),
        ];
    }

    /**
     * @return list<DiffRow>
     */
    private static function diffRows(string $previousJson, string $currentJson): array
    {
        $old = self::decodeJsonObject($previousJson);
        $new = self::decodeJsonObject($currentJson);
        $fields = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));

        $rows = [];
        foreach ($fields as $field) {
            $fieldKey = (string) $field;
            $hasOld = array_key_exists($fieldKey, $old);
            $hasNew = array_key_exists($fieldKey, $new);
            $changed = $hasOld !== $hasNew || ($hasOld && $hasNew && $old[$fieldKey] !== $new[$fieldKey]);

            $rows[] = [
                'field' => $fieldKey,
                'label' => self::FIELD_LABELS[$fieldKey] ?? Str::headline($fieldKey),
                'previous' => $hasOld ? self::formatValue($old[$fieldKey]) : 'Not recorded',
                'current' => $hasNew ? self::formatValue($new[$fieldKey]) : 'Not recorded',
                'changed' => $changed,
            ];
        }

        return $rows;
    }

    private static function categoryForAction(string $action): string
    {
        return match (true) {
            preg_match('/failed|blocked|locked|deleted|removed|revoked|cancelled|unlinked/', $action) === 1 => 'danger',
            str_starts_with($action, 'auth.')
                || str_starts_with($action, 'device.')
                || str_contains($action, 'password')
                || str_contains($action, 'lockout') => 'security',
            str_contains($action, 'backup') || str_contains($action, 'export') => 'export',
            str_contains($action, 'reminder')
                || str_contains($action, 'auto_')
                || str_contains($action, 'skipped') => 'automation',
            preg_match('/created|uploaded|opened|added/', $action) === 1 => 'create',
            preg_match('/updated|changed|\.set$|assigned|approved|transferred/', $action) === 1 => 'update',
            default => 'neutral',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeJsonObject(string $value): array
    {
        if ($value === '' || $value === '-') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function formatValue(mixed $value): string
    {
        if ($value === null) {
            return 'Not set (null)';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if ($value === '') {
            return 'Empty text';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';
        }

        return (string) $value;
    }

    private static function nonEmptyString(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
