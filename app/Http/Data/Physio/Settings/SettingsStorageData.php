<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use App\Core\Support\ByteFormatter;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The storage meter on the settings page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SettingsStorageData extends Data
{
    public function __construct(
        public string $usedLabel,
        public float $usedPercent,
        public string $status,
        public string $usedCompact,
        public int $fileCount,
        public string $remainingLabel,
    ) {}

    /** @param  array<string, mixed>  $stats  StorageService::getStats() */
    public static function forStats(array $stats): self
    {
        return new self(
            usedLabel: (string) $stats['used_label'],
            usedPercent: (float) $stats['used_percent'],
            status: (string) $stats['status'],
            usedCompact: ByteFormatter::compact((int) $stats['used_bytes']),
            fileCount: (int) $stats['file_count'],
            remainingLabel: (string) $stats['remaining_label'],
        );
    }
}
