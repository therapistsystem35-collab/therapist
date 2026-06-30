<?php

declare(strict_types=1);

namespace App\Domains\Storage\Interface\Repositories;

use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\Models\FileUsage;
use Illuminate\Database\Eloquent\Collection;

interface IFileUsageRepository
{
    public function record(RecordFileUsageData $data): FileUsage;

    public function listForUser(int $userId): Collection;

    public function sumBytesForTherapist(int $therapistUserId): int;
}
