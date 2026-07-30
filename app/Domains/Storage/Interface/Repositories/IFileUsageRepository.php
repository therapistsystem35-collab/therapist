<?php

declare(strict_types=1);

namespace App\Domains\Storage\Interface\Repositories;

use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\Models\FileUsage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

interface IFileUsageRepository
{
    public function record(RecordFileUsageData $data): FileUsage;

    public function deleteForSource(string $sourceType, int $sourceId): void;

    public function listForUser(int $userId): Collection;

    public function sumBytesForTherapist(int $therapistUserId): int;

    public function countFilesForTherapist(int $therapistUserId): int;

    /**
     * Daily sum of uploaded bytes per date for usage trend charts.
     *
     * @return array<string, int> keyed by Y-m-d (bytes)
     */
    public function dailyBytesSeriesForTherapist(int $therapistUserId, Carbon $from, Carbon $to): array;
}
