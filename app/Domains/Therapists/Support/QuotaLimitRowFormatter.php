<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Subscriptions\Support\SubscriptionTableRowFormatter;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;

final class QuotaLimitRowFormatter
{
    private const NOTES_LIMIT = 48;

    /**
     * @return array<string, mixed>
     */
    public static function formatRow(QuotaLimit $record): array
    {
        $type = (string) $record->type;
        $amount = (int) $record->number;

        return [
            'id' => (int) $record->id,
            'type' => $type,
            'type_label' => $type === QuotaLimitType::Storage->value ? 'Storage' : 'Patients',
            'amount' => self::formatAmount($type, $amount),
            'note' => SubscriptionTableRowFormatter::truncate($record->note, self::NOTES_LIMIT),
            'created_at' => self::formatCreatedAt($record),
        ];
    }

    public static function formatAmount(string $type, int $amount): string
    {
        if ($type === QuotaLimitType::Storage->value) {
            return $amount >= 1024
                ? '+'.number_format($amount / 1024, 1).' GB'
                : '+'.$amount.' MB';
        }

        return '+'.$amount;
    }

    private static function formatCreatedAt(QuotaLimit $record): string
    {
        if ($record->created_at === null) {
            return '—';
        }

        return $record->created_at->format('Y-m-d')."\u{00a0}".$record->created_at->format('H:i');
    }
}
