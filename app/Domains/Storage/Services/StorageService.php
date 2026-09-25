<?php

declare(strict_types=1);

namespace App\Domains\Storage\Services;

use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Events\System\StorageThresholdReached;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Exceptions\QuotaBelowCurrentUsageException;
use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

final class StorageService implements IStorageService
{
    public const int MIN_QUOTA_MB = 1024;

    public const int MAX_QUOTA_MB = 102400;

    private const int USED_BYTES_CACHE_TTL = 60;

    private const string ADMIN_STATS_CACHE_KEY = 'admin:storage:stats';

    private const int ADMIN_STATS_CACHE_TTL = 60;

    public function __construct(
        private readonly IStorageRepository $repository,
        private readonly IAuditLogService $auditLogService,
        private readonly INotificationService $notificationService,
    ) {}

    public function getStats(int $therapistProfileId): array
    {
        $usedBytes = $this->cachedUsedBytes($therapistProfileId);
        $quotaMb = $this->repository->getQuotaMb($therapistProfileId);
        $isUnlimited = TherapistUsageFormatter::isUnlimited($quotaMb);
        $quotaBytes = $isUnlimited ? 0 : $quotaMb * 1024 * 1024;
        $fileCount = $this->repository->getFileCount($therapistProfileId);
        $usedPercent = $isUnlimited ? 0.0 : $this->calculateUsedPercent($usedBytes, $quotaBytes);
        $quotaLabel = $isUnlimited ? 'Unlimited' : $this->formatQuotaMb($quotaMb);

        return [
            'used_bytes' => $usedBytes,
            'quota_mb' => $quotaMb,
            'quota_bytes' => $quotaBytes,
            'file_count' => $fileCount,
            'used_percent' => $usedPercent,
            'usage_label' => $this->formatBytes($usedBytes),
            'quota_label' => $quotaLabel,
            'used_label' => $isUnlimited
                ? $this->formatBytes($usedBytes).' / Unlimited'
                : $this->formatBytes($usedBytes).' / '.$quotaLabel,
            'status' => $isUnlimited ? 'normal' : $this->resolveStatus($usedPercent),
            'remaining_label' => $isUnlimited
                ? 'Unlimited'
                : $this->formatBytes(max(0, $quotaBytes - $usedBytes)),
        ];
    }

    public function updateQuota(UpdateStorageQuotaData $data): void
    {
        if ($data->quotaMb < self::MIN_QUOTA_MB || $data->quotaMb > self::MAX_QUOTA_MB) {
            throw new InvalidArgumentException(
                'Storage quota must be between 1 GB (1024 MB) and 100 GB (102400 MB).',
            );
        }

        $usedBytes = $this->cachedUsedBytes($data->therapistProfileId);
        $quotaBytes = $data->quotaMb * 1024 * 1024;

        if ($quotaBytes < $usedBytes) {
            $usedMb = (int) ceil($usedBytes / (1024 * 1024));

            throw new QuotaBelowCurrentUsageException(
                "Storage quota cannot be set below current usage ({$usedMb} MB).",
            );
        }

        $oldQuotaMb = $this->repository->getQuotaMb($data->therapistProfileId);

        $this->repository->updateQuotaMb($data->therapistProfileId, $data->quotaMb);

        cache()->forget("therapist:{$data->therapistProfileId}:storage_used_bytes");
        cache()->forget(self::ADMIN_STATS_CACHE_KEY);

        if ($oldQuotaMb !== $data->quotaMb) {
            $profile = TherapistProfile::query()->find($data->therapistProfileId);

            if ($profile !== null) {
                $this->auditLogService->log(
                    'therapist.storage_quota_changed',
                    $profile,
                    null,
                    ['quota_mb' => $oldQuotaMb],
                    ['quota_mb' => $data->quotaMb],
                );
            }
        }
    }

    public function usedPercent(int $therapistProfileId): float
    {
        $usedBytes = $this->cachedUsedBytes($therapistProfileId);
        $quotaMb = $this->repository->getQuotaMb($therapistProfileId);
        $quotaBytes = $quotaMb * 1024 * 1024;

        return $this->calculateUsedPercent($usedBytes, $quotaBytes);
    }

    public function usedLabel(int $therapistProfileId): string
    {
        $usedBytes = $this->cachedUsedBytes($therapistProfileId);
        $quotaMb = $this->repository->getQuotaMb($therapistProfileId);
        $quotaBytes = $quotaMb * 1024 * 1024;

        return $this->formatBytes($usedBytes).' / '.$this->formatQuotaMb($quotaMb);
    }

    public function status(int $therapistProfileId): string
    {
        return $this->resolveStatus($this->usedPercent($therapistProfileId));
    }

    public function getSystemStats(): array
    {
        return cache()->remember(
            self::ADMIN_STATS_CACHE_KEY,
            self::ADMIN_STATS_CACHE_TTL,
            fn (): array => $this->repository->getSystemStats(),
        );
    }

    public function listTherapistsWithUsage(string $search): Collection
    {
        // Cache only the no-search (empty string) case — it is the most expensive
        // and most frequently hit path. Per-search-term caching is avoided: search
        // terms are free text and would produce an unbounded number of cache keys.
        if ($search !== '') {
            return $this->repository->listWithUsage($search);
        }

        return cache()->remember(
            'admin:storage:therapists_usage',
            30,
            fn (): Collection => $this->repository->listWithUsage(''),
        );
    }

    public function getFileCount(int $therapistProfileId): int
    {
        return $this->repository->getFileCount($therapistProfileId);
    }

    public function notifyAfterUpload(int $therapistProfileId, string $previousStatus, float $previousPercent): void
    {
        $newPercent = $this->usedPercent($therapistProfileId);
        $newStatus = $this->resolveStatus($newPercent);

        if (! $this->shouldNotify($previousStatus, $newStatus)
            && ! ($previousPercent < 100.0 && $newPercent >= 100.0)) {
            return;
        }

        $therapistUserId = $this->therapistUserId($therapistProfileId);

        if ($therapistUserId === null) {
            return;
        }

        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $therapistName = (string) User::query()
            ->where('id', $therapistUserId)
            ->value('first_name');

        if ($previousPercent < 80.0 && $newPercent >= 80.0) {
            $usedBytes = $this->cachedUsedBytes($therapistProfileId);
            $quotaMb = $this->repository->getQuotaMb($therapistProfileId);
            $quotaBytes = $quotaMb * 1024 * 1024;

            Log::warning('Storage: therapist approaching quota limit', [
                'therapist_id' => $therapistProfileId,
                'used_bytes' => $usedBytes,
                'quota_mb' => $quotaMb,
                'percent_used' => round(($usedBytes / $quotaBytes) * 100, 1),
            ]);

            $this->notificationService->notify(new StorageThresholdReached(
                type: SystemNotificationType::STORAGE_80,
                therapistUserId: $therapistUserId,
                fromUserId: $fromUserId,
                therapistName: $therapistName,
                percentUsed: 80,
            ));
        }

        if ($previousPercent < 95.0 && $newPercent >= 95.0) {
            $this->notificationService->notify(new StorageThresholdReached(
                type: SystemNotificationType::STORAGE_95,
                therapistUserId: $therapistUserId,
                fromUserId: $fromUserId,
                therapistName: $therapistName,
                percentUsed: 95,
            ));
        }

        if ($previousPercent < 100.0 && $newPercent >= 100.0) {
            $this->notificationService->notify(new StorageThresholdReached(
                type: SystemNotificationType::STORAGE_FULL,
                therapistUserId: $therapistUserId,
                fromUserId: $fromUserId,
                therapistName: $therapistName,
                percentUsed: 100,
            ));
        }
    }

    private function cachedUsedBytes(int $therapistProfileId): int
    {
        return (int) cache()->remember(
            "therapist:{$therapistProfileId}:storage_used_bytes",
            self::USED_BYTES_CACHE_TTL,
            fn (): int => $this->repository->getUsedBytes($therapistProfileId),
        );
    }

    private function calculateUsedPercent(int $usedBytes, int $quotaBytes): float
    {
        if ($quotaBytes === 0) {
            return 0.0;
        }

        return min(100.0, round(($usedBytes / $quotaBytes) * 100, 1));
    }

    private function resolveStatus(float $usedPercent): string
    {
        if ($usedPercent >= 95) {
            return 'full';
        }

        if ($usedPercent >= 80) {
            return 'warning';
        }

        return 'normal';
    }

    private function shouldNotify(string $previousStatus, string $newStatus): bool
    {
        return $previousStatus !== $newStatus;
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    private function therapistUserId(int $therapistProfileId): ?int
    {
        $userId = TherapistProfile::query()
            ->where('id', $therapistProfileId)
            ->value('user_id');

        return $userId !== null ? (int) $userId : null;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        if ($bytes >= 1024 * 1024 * 1024) {
            return number_format($bytes / (1024 * 1024 * 1024), 1).' GB';
        }

        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1).' MB';
        }

        return number_format(max(1, (int) round($bytes / 1024)), 0).' KB';
    }

    private function formatQuotaMb(int $quotaMb): string
    {
        if ($quotaMb >= 1024) {
            return number_format($quotaMb / 1024, 1).' GB';
        }

        return $quotaMb.' MB';
    }
}
