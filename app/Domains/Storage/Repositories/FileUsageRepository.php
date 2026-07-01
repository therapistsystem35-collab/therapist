<?php

declare(strict_types=1);

namespace App\Domains\Storage\Repositories;

use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Storage\Models\FileUsage;
use Illuminate\Database\Eloquent\Collection;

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
}
