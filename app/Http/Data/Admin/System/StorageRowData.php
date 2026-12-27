<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\System;

use App\Core\Support\ByteFormatter;
use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A therapist's storage use. */
#[MapOutputName(SnakeCaseMapper::class)]
final class StorageRowData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $initial,
        public ?string $email,
        public int $fileCount,
        public string $usedLabel,
        public string $quotaLabel,
        public float $usedPercent,
        public string $usedPercentLabel,
        /** normal, warning (80%+) or full (95%+) */
        public string $status,
    ) {}

    public static function forRow(object $therapist): self
    {
        $usedPercent = (float) ($therapist->used_percent ?? 0);
        $name = (string) $therapist->full_name;
        $quotaMb = (int) $therapist->max_storage;

        return new self(
            id: EncryptedId::encode((int) $therapist->id),
            name: $name,
            initial: $name === '' ? '' : mb_strtoupper(mb_substr($name, 0, 1)),
            email: filled($therapist->email) ? (string) $therapist->email : null,
            fileCount: (int) $therapist->file_count,
            usedLabel: ByteFormatter::compact((int) $therapist->storage_used_bytes),
            quotaLabel: $quotaMb >= 1024 ? round($quotaMb / 1024, 1).' GB' : $quotaMb.' MB',
            usedPercent: $usedPercent,
            usedPercentLabel: (string) ($therapist->used_percent ?? '0'),
            status: $usedPercent >= 95 ? 'full' : ($usedPercent >= 80 ? 'warning' : 'normal'),
        );
    }
}
