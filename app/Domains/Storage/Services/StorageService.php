<?php

declare(strict_types=1);

namespace App\Domains\Storage\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Support\ByteFormatter;
use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Events\System\StorageThresholdReached;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Exceptions\QuotaBelowCurrentUsageException;
use App\Domains\Storage\Repositories\StorageRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

final class StorageService
{
    public const int MIN_QUOTA_MB = 1024;

    public const int MAX_QUOTA_MB = 102400;

    private const int USED_BYTES_CACHE_TTL = 60;

    private const string ADMIN_STATS_CACHE_KEY = 'admin:storage:stats';

    private const int ADMIN_STATS_CACHE_TTL = 60;

    public function __construct(
        private readonly StorageRepository $repository,
        private readonly AuditLogService $auditLogService,
        private readonly NotificationService $notificationService,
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
        AdminDashboardService::forgetCaches();

        if ($oldQuotaMb !== $data->quotaMb) {
            $profile = TherapistProfile::query()->find($data->therapistProfileId);

            if ($profile !== null) {
                $this->auditLogService->log(
                    AuditAction::TherapistStorageQuotaChanged,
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
        // One cached file_usage aggregate. Search filters that list so each term
        // does not group file_usage again, and free-text terms do not become cache keys.
        $rows = cache()->remember(
            'admin:storage:therapists_usage',
            30,
            fn (): Collection => $this->repository->listWithUsage(''),
        );

        $search = trim($search);

        if ($search === '') {
            return $rows;
        }

        return $rows
            ->filter(fn (object $row): bool => $this->matchesTherapistSearch($row, $search))
            ->values();
    }

    /**
     * @return array{rows: Collection<int, object>, total: int, page: int, per_page: int, has_more: bool}
     */
    public function pageTherapistsWithUsage(string $search, int $page, int $perPage = 25): array
    {
        $rows = $this->listTherapistsWithUsage($search);
        $total = $rows->count();
        $perPage = max(1, $perPage);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $slice = $rows->forPage($page, $perPage)->values();

        return [
            'rows' => $slice,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'has_more' => $page < $lastPage,
        ];
    }

    private function matchesTherapistSearch(object $row, string $search): bool
    {
        $term = mb_strtolower($search);
        $name = mb_strtolower((string) ($row->full_name ?? ''));
        $email = mb_strtolower((string) ($row->email ?? ''));

        return str_contains($name, $term)
            || str_contains($email, $term)
            || str_contains((string) ($row->phone ?? ''), $search)
            || str_contains((string) ($row->id ?? ''), $search);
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
        return ByteFormatter::compact($bytes);
    }

    private function formatQuotaMb(int $quotaMb): string
    {
        if ($quotaMb >= 1024) {
            return number_format($quotaMb / 1024, 1).' GB';
        }

        return $quotaMb.' MB';
    }
}
