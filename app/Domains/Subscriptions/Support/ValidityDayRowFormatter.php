<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Models\AddValidityDay;

final class ValidityDayRowFormatter
{
    private const NOTES_LIMIT = 48;

    /**
     * @return array<string, mixed>
     */
    public static function formatRow(AddValidityDay $record): array
    {
        return [
            'id' => (int) $record->id,
            'days' => self::formatDays((int) $record->days),
            'notes' => SubscriptionTableRowFormatter::truncate($record->notes, self::NOTES_LIMIT),
            'created_at' => self::formatCreatedAt($record),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function formatHistoryRow(AddValidityDay $record): array
    {
        $notes = SubscriptionTableRowFormatter::truncate($record->notes, self::NOTES_LIMIT);
        $notesFull = $record->notes !== null ? trim($record->notes) : '';

        return [
            'id' => (int) $record->id,
            'record_type' => 'validity_days',
            'sort_at' => $record->created_at?->getTimestamp() ?? 0,
            'plan_name' => [
                'text' => 'Validity days',
                'title' => $notes['title'] !== '' ? $notes['title'] : ($notes['text'] !== '—' ? $notes['text'] : ''),
            ],
            'duration' => self::formatDays((int) $record->days),
            'total_price' => '—',
            'discount' => ['text' => '—', 'title' => ''],
            'status_label' => 'Granted',
            'status_variant' => 'info',
            'notes' => $notes,
            'notes_full' => $notesFull,
            'has_notes' => $notesFull !== '',
            'created_at' => self::formatCreatedAt($record),
        ];
    }

    public static function formatDays(int $days): string
    {
        return $days === 1 ? '1 day' : $days.' days';
    }

    private static function formatCreatedAt(AddValidityDay $record): string
    {
        if ($record->created_at === null) {
            return '—';
        }

        return $record->created_at->format('Y-m-d')."\u{00a0}".$record->created_at->format('H:i');
    }
}
