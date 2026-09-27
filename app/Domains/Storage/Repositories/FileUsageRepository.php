<?php

declare(strict_types=1);

namespace App\Domains\Storage\Repositories;

use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Storage\Models\FileUsage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class FileUsageRepository implements IFileUsageRepository
{
    public function record(RecordFileUsageData $data): FileUsage
    {
        return FileUsage::query()->create([
            'user_id' => $data->userId,
            'uploaded_by' => $data->uploadedBy,
            'source_type' => $data->sourceType,
            'source_id' => $data->sourceId,
            'file_name' => $data->fileName,
            'file_size' => $data->fileSize,
            'file_path' => $data->filePath,
        ]);
    }

    public function deleteForSource(string $sourceType, int $sourceId): void
    {
        FileUsage::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->delete();
    }

    public function listForUser(int $userId): Collection
    {
        return FileUsage::query()
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->get();
    }

    public function sumBytesForTherapist(int $therapistUserId): int
    {
        return (int) FileUsage::query()
            ->where('uploaded_by', $therapistUserId)
            ->sum('file_size');
    }

    public function countFilesForTherapist(int $therapistUserId): int
    {
        return (int) FileUsage::query()
            ->where('uploaded_by', $therapistUserId)
            ->count();
    }

    public function dailyBytesSeriesForTherapist(int $therapistUserId, Carbon $from, Carbon $to): array
    {
        $rows = FileUsage::query()
            ->where('uploaded_by', $therapistUserId)
            ->whereBetween(DB::raw('DATE(created_at)'), [$from->toDateString(), $to->toDateString()])
            ->selectRaw('DATE(created_at) AS activity_date, SUM(file_size) AS total_bytes')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('activity_date')
            ->get();

        $indexed = [];

        foreach ($rows as $row) {
            $indexed[Carbon::parse((string) $row->activity_date)->toDateString()] = (int) $row->total_bytes;
        }

        return $indexed;
    }
}
