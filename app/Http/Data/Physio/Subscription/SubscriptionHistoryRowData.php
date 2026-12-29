<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Optional;

/** A row of the plan history: a subscription or days an admin granted. */
#[MapName(SnakeCaseMapper::class)]
final class SubscriptionHistoryRowData extends Data
{
    public function __construct(
        public string $id,
        /** subscription or validity_days */
        public string $recordType,
        public TextWithTitleData $planName,
        public string $duration,
        public string $totalPrice,
        public TextWithTitleData $discount,
        /** Y-m-d H:i, or — (subscription rows only). */
        public string|Optional $cancelledAt,
        public TextWithTitleData $notes,
        public string $statusLabel,
        /** success, info, gray or danger */
        public string $statusVariant,
        public bool $hasNotes,
        public string $notesFull,
        /** Y-m-d and H:i joined by a no-break space, or — when the record has no timestamp. */
        public string $createdAt,
        public ?string $dateLabel,
        public ?string $timeLabel,
        /** The PDF receipt of a confirmed payment. */
        public ?string $receiptUrl,
    ) {}
}
