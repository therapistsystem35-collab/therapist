# R2 Existence Reconciliation Recon

Date: 2026-08-10

Scope: read-only recon for adding R2-existence reconciliation to storage accounting. No implementation code, DB writes, R2 writes/deletes, cache clears, commits, or pushes were performed.

Environment used: local Docker only via `docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app ...`.

## Summary Findings

- Current reconciliation (`theralink:reconcile-storage`) only reconciles `therapist_profiles.storage_used_bytes` to the `file_usage` ledger. It does not verify that ledger/document rows still point to objects that exist in R2.
- `StorageRepository::calculateActualUsedBytes()` and `StorageRepository::getUsedBytes()` both sum `file_usage.file_size` by therapist user id via `FileUsageRepository::sumBytesForTherapist()`.
- `StorageRepository::getRecordedUsedBytes()` reads the denormalized DB counter `therapist_profiles.storage_used_bytes`.
- Therapist settings uses `StorageService::getStats()`, which reads `therapist:{id}:storage_used_bytes` cache and falls back to `file_usage`.
- Admin Storage overview uses `StorageService::getSystemStats()` and `StorageService::listTherapistsWithUsage()`, both backed by aggregate queries over `file_usage`, not `therapist_profiles.storage_used_bytes`.
- Admin Storage table status is calculated directly in the Blade view from the `used_percent` returned by `listTherapistsWithUsage()`, not by calling `StorageService::resolveStatus()`.
- R2 existence checks elsewhere use `PatientDocumentStorage::disk()` (`Storage::disk('r2')`) and normalized object paths from `PatientDocumentStorage::normalizePath()`. The reconciliation check should reuse that same disk helper.
- `FileUsageRepository` currently has no path lookup method, no therapist/path pair iterator, and no chunked/cursor method suitable for bounded-memory R2 HEAD checks.
- Local DB inventory has three `patient_document` rows and zero `file_usage`, `injury_documents`, and `exercise_documents` rows. This means the current local dataset already contains document rows that are not represented in the storage ledger.

## FileUsageRepository

Requested methods and existing path/therapist query methods:

```php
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
```

Existing query methods:

- By therapist/uploader: `sumBytesForTherapist(int $therapistUserId)`, `countFilesForTherapist(int $therapistUserId)`, and `dailyBytesSeriesForTherapist(int $therapistUserId, Carbon $from, Carbon $to)`.
- By patient/user owner: `listForUser(int $userId)`.
- By source: `deleteForSource(string $sourceType, int $sourceId)`.
- By path: none.
- Chunk/cursor/bounded iterator for `(id, uploaded_by, file_path)`: none.

## StorageRepository Methods

Requested methods:

```php
public function getRecordedUsedBytes(int $therapistProfileId): int
{
    return (int) (DB::table('therapist_profiles')
        ->where('id', $therapistProfileId)
        ->value('storage_used_bytes') ?? 0);
}

public function calculateActualUsedBytes(int $therapistProfileId): int
{
    $therapistUserId = $this->therapistUserIdForProfile($therapistProfileId);

    return $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
}
```

Relevant surrounding source:

```php
public function getUsedBytes(int $therapistProfileId): int
{
    $therapistUserId = $this->therapistUserIdForProfile($therapistProfileId);

    return $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
}
```

Admin aggregate/list methods are also based on `file_usage`, via `fileUsageTotalsSubquery()`:

```php
private function fileUsageTotalsSubquery(): Builder
{
    return DB::table('file_usage')
        ->select([
            'uploaded_by',
            DB::raw('COALESCE(SUM(file_size), 0) AS used_bytes'),
            DB::raw('COUNT(*) AS file_count'),
        ])
        ->whereNotNull('uploaded_by')
        ->groupBy('uploaded_by');
}
```

## ReconcileStorageUsage Command

Full command:

```php
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use App\Domains\Storage\Support\UploadGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileStorageUsage extends Command
{
    protected $signature = 'theralink:reconcile-storage';

    protected $description = 'Recalculate storage_used_bytes for all therapists from the file_usage ledger';

    public function __construct(
        private readonly IStorageRepository $repository,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $therapists = TherapistProfile::query()->get(['id']);
        $fixed = 0;
        $skipped = 0;

        foreach ($therapists as $therapist) {
            $therapistProfileId = (int) $therapist->id;

            if (UploadGuard::hasReservationPending($therapistProfileId)) {
                $this->line("Therapist {$therapistProfileId}: skipped (pending reservation)");
                $skipped++;

                continue;
            }

            $actual = $this->repository->calculateActualUsedBytes($therapistProfileId);
            $recorded = $this->repository->getRecordedUsedBytes($therapistProfileId);

            if ($actual !== $recorded) {
                DB::table('therapist_profiles')
                    ->where('id', $therapistProfileId)
                    ->update(['storage_used_bytes' => $actual]);

                cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");

                $this->line("Therapist {$therapistProfileId}: {$recorded} → {$actual} bytes");
                $fixed++;
            }
        }

        if ($skipped > 0) {
            $this->info("Skipped {$skipped} therapist(s) with pending reservation.");
        }

        $this->info("Reconciled {$fixed} therapist(s).");

        if ($fixed > 0) {
            cache()->forget('admin:storage:stats');
        }

        return self::SUCCESS;
    }
}
```

Important behavior: this command currently updates DB/cache from the `file_usage` ledger only. It does not check R2 existence and does not forget `admin:storage:therapists_usage`.

## R2ObjectCleanupService

Full service:

```php
<?php

declare(strict_types=1);

namespace App\Domains\Storage\Services;

use App\Core\Logging\LogRedactor;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class R2ObjectCleanupService
{
    /**
     * @var array<string, string>
     */
    private const array REFERENCE_COLUMNS = [
        'patient_document' => 'file_path',
        'injury_documents' => 'file_path',
        'session_documents' => 'file_url',
        'exercise_documents' => 'file_path',
        'exercises_image' => 'image_url',
    ];

    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    /**
     * Deletes an object only when no metadata row outside the pending-delete set
     * still references its path.
     *
     * @param  array<string, list<int>>  $pendingDeleteIds
     */
    public function deleteIfUnreferenced(
        string $storedPath,
        array $pendingDeleteIds,
        string $sourceType,
        ?int $sourceId,
        ?int $actorId,
    ): bool {
        $path = PatientDocumentStorage::normalizePath($storedPath);

        if ($path === '' || $this->hasRemainingReference($storedPath, $path, $pendingDeleteIds)) {
            return false;
        }

        try {
            $disk = PatientDocumentStorage::disk();

            if (! $disk->exists($path)) {
                $this->recordFailure(
                    path: $path,
                    reason: 'object_missing',
                    sourceType: $sourceType,
                    sourceId: $sourceId,
                    actorId: $actorId,
                );

                return false;
            }

            if (! $disk->delete($path)) {
                throw new RuntimeException('The R2 adapter returned false while deleting an object.');
            }

            return true;
        } catch (Throwable $exception) {
            $this->recordFailure(
                path: $path,
                reason: 'delete_failed',
                sourceType: $sourceType,
                sourceId: $sourceId,
                actorId: $actorId,
                exception: $exception,
            );

            return false;
        }
    }

    /**
     * @param  array<string, list<int>>  $pendingDeleteIds
     */
    private function hasRemainingReference(string $storedPath, string $normalizedPath, array $pendingDeleteIds): bool
    {
        $pathCandidates = array_values(array_unique([$storedPath, $normalizedPath]));

        foreach (self::REFERENCE_COLUMNS as $table => $column) {
            $query = DB::table($table)->whereIn($column, $pathCandidates);
            $excludedIds = array_values(array_unique(array_map(
                static fn (mixed $id): int => (int) $id,
                $pendingDeleteIds[$table] ?? [],
            )));

            if ($excludedIds !== []) {
                $query->whereNotIn('id', $excludedIds);
            }

            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    private function recordFailure(
        string $path,
        string $reason,
        string $sourceType,
        ?int $sourceId,
        ?int $actorId,
        ?Throwable $exception = null,
    ): void {
        $context = [
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'path_hash' => hash('sha256', $path),
            'reason' => $reason,
            'exception_class' => $exception !== null ? $exception::class : null,
            'error' => $exception !== null
                ? LogRedactor::maskSensitiveSubstrings($exception->getMessage())
                : null,
        ];

        try {
            Log::channel('logbull')->error('storage.r2_delete_failed', $context);
        } catch (Throwable) {
            // Operational logging must never block the database deletion.
        }

        try {
            $this->auditLogService->log(
                'storage.r2_delete_failed',
                null,
                $actorId,
                [],
                $context,
                $sourceType,
                $sourceId,
            );
        } catch (Throwable $auditException) {
            try {
                Log::channel('logbull')->error('storage.r2_delete_failure_audit_failed', [
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'path_hash' => hash('sha256', $path),
                    'exception_class' => $auditException::class,
                    'error' => LogRedactor::maskSensitiveSubstrings($auditException->getMessage()),
                ]);
            } catch (Throwable) {
                // Reporting remains best-effort so cleanup cannot block deletion.
            }
        }
    }
}
```

Pattern to mirror inverted for reconciliation:

```php
$path = PatientDocumentStorage::normalizePath($storedPath);
$disk = PatientDocumentStorage::disk();

if (! $disk->exists($path)) {
    // current cleanup records a failure and leaves DB accounting alone
}
```

## Storage Domain Interfaces And Bindings

Bindings are in `app/Providers/StorageServiceProvider.php`:

```php
<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Storage\Interface\Repositories\IFileUsageRepository;
use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Repositories\FileUsageRepository;
use App\Domains\Storage\Repositories\StorageRepository;
use App\Domains\Storage\Services\StorageService;
use Illuminate\Support\ServiceProvider;

class StorageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IStorageRepository::class, StorageRepository::class);

        $this->app->bind(IFileUsageRepository::class, FileUsageRepository::class);

        $this->app->bind(IStorageService::class, StorageService::class);
    }
}
```

`IFileUsageRepository`:

```php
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
```

`IStorageRepository`:

```php
<?php

declare(strict_types=1);

namespace App\Domains\Storage\Interface\Repositories;

use Illuminate\Support\Collection;

interface IStorageRepository
{
    public function getUsedBytes(int $therapistProfileId): int;

    /**
     * Denormalized counter on therapist_profiles (not the file_usage ledger).
     */
    public function getRecordedUsedBytes(int $therapistProfileId): int;

    public function getQuotaMb(int $therapistProfileId): int;

    public function getFileCount(int $therapistProfileId): int;

    public function calculateActualUsedBytes(int $therapistProfileId): int;

    public function updateQuotaMb(int $therapistProfileId, int $quotaMb): void;

    /**
     * Atomically reserve $bytes against therapist_profiles.storage_used_bytes
     * when the result would still be within max_storage (MB).
     *
     * @return bool True when the reservation was applied; false when quota would be exceeded.
     */
    public function tryReserveBytes(int $therapistProfileId, int $bytes): bool;

    /**
     * Release a prior reservation (best-effort decrement; never below zero).
     */
    public function releaseReservedBytes(int $therapistProfileId, int $bytes): void;

    /**
     * @return array{
     *     total_used_bytes: int,
     *     at_limit_count: int,
     *     near_limit_count: int,
     *     total_therapists: int,
     * }
     */
    public function getSystemStats(): array;

    /**
     * @return Collection<int, object>
     */
    public function listWithUsage(string $search): Collection;
}
```

`IStorageService`:

```php
<?php

declare(strict_types=1);

namespace App\Domains\Storage\Interface\Services;

use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use Illuminate\Support\Collection;

interface IStorageService
{
    /**
     * @return array{
     *     used_bytes: int,
     *     quota_mb: int,
     *     quota_bytes: int,
     *     file_count: int,
     *     used_percent: float,
     *     usage_label: string,
     *     quota_label: string,
     *     used_label: string,
     *     status: string,
     *     remaining_label: string,
     * }
     */
    public function getStats(int $therapistProfileId): array;

    public function updateQuota(UpdateStorageQuotaData $data): void;

    public function usedPercent(int $therapistProfileId): float;

    public function usedLabel(int $therapistProfileId): string;

    public function status(int $therapistProfileId): string;

    /**
     * @return array{
     *     total_used_bytes: int,
     *     at_limit_count: int,
     *     near_limit_count: int,
     *     total_therapists: int,
     * }
     */
    public function getSystemStats(): array;

    /**
     * @return Collection<int, object>
     */
    public function listTherapistsWithUsage(string $search): Collection;

    public function getFileCount(int $therapistProfileId): int;

    public function notifyAfterUpload(int $therapistProfileId, string $previousStatus, float $previousPercent): void;
}
```

## StorageService Status And Callers

`StorageService::resolveStatus()`:

```php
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
```

Direct callers inside `StorageService`:

```php
'status' => $isUnlimited ? 'normal' : $this->resolveStatus($usedPercent),
```

```php
public function status(int $therapistProfileId): string
{
    return $this->resolveStatus($this->usedPercent($therapistProfileId));
}
```

```php
$newStatus = $this->resolveStatus($newPercent);
```

Therapist Settings widget call:

```php
protected function getViewData(): array
{
    $therapistProfileId = auth()->user()->therapistProfile?->id;

    $storageStats = $therapistProfileId !== null
        ? $this->storageService->getStats($therapistProfileId)
        : null;

    $devices = $this->deviceSessionService->listForUser(
        (int) auth()->id(),
        session()->getId(),
    );

    return array_merge(parent::getViewData(), [
        'storageStats' => $storageStats,
        'devices' => $devices,
    ]);
}
```

Admin Storage overview page data:

```php
protected function getViewData(): array
{
    return [
        'systemStats' => $this->storageService->getSystemStats(),
        'therapists' => $this->storageService->listTherapistsWithUsage(
            search: $this->search,
        ),
    ];
}
```

Admin Storage table status calculation in Blade:

```php
$usedPercent = (float) ($therapist->used_percent ?? 0);
$status = $usedPercent >= 95 ? 'full'
        : ($usedPercent >= 80 ? 'warning' : 'normal');
$usedLabel = $formatBytes((int) $therapist->storage_used_bytes);
$quotaLabel = $formatQuotaMb((int) $therapist->max_storage);
$fileCount = (int) ($therapist->file_count ?? 0);
```

Status/source conclusion:

- Therapist Settings reads `StorageService::getStats()` -> `cachedUsedBytes()` -> cache key `therapist:{id}:storage_used_bytes` -> `StorageRepository::getUsedBytes()` -> `file_usage` sum by uploaded_by.
- Admin Storage stats read `StorageService::getSystemStats()` -> cache key `admin:storage:stats` -> `StorageRepository::getSystemStats()` -> `file_usage` aggregate by uploaded_by.
- Admin Storage table reads `StorageService::listTherapistsWithUsage()` -> cache key `admin:storage:therapists_usage` only for empty search -> `StorageRepository::listWithUsage()` -> `file_usage` aggregate by uploaded_by.
- The two UI surfaces do not diverge between DB counter and ledger; both ultimately use `file_usage`. They do diverge in cache key and in status calculation location: therapist settings uses `resolveStatus()` through `getStats()`, while admin table recalculates the same thresholds in Blade.

## R2 Disk/Facade Pattern

`PatientDocumentStorage`:

```php
<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

final class PatientDocumentStorage
{
    public const string DISK = 'r2';

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    public static function normalizePath(string $filePath): string
    {
        if (! str_starts_with($filePath, 'http')) {
            return $filePath;
        }

        $parsed = parse_url($filePath, PHP_URL_PATH);

        return $parsed !== null ? ltrim($parsed, '/') : $filePath;
    }
}
```

R2 config:

```php
'r2' => [
    'driver' => 's3',
    'key' => env('CLOUDFLARE_R2_ACCESS_KEY_ID'),
    'secret' => env('CLOUDFLARE_R2_SECRET_ACCESS_KEY'),
    'region' => env('CLOUDFLARE_R2_DEFAULT_REGION', 'auto'),
    'bucket' => env('CLOUDFLARE_R2_BUCKET', 'theralink-documents'),
    'endpoint' => env('CLOUDFLARE_R2_ENDPOINT'),
    'use_path_style_endpoint' => true,
    'visibility' => 'private',
    'throw' => true,
],
```

Examples elsewhere using the same helper:

- `R2ObjectCleanupService`: `PatientDocumentStorage::disk()->exists($path)` before delete.
- `PatientDocumentService`: `! PatientDocumentStorage::disk()->exists($path)` before temporary URL.
- `InjuryDocumentService`: `! PatientDocumentStorage::disk()->exists($path)` before temporary URL.
- `ExerciseDocumentService`: `! PatientDocumentStorage::disk()->exists($path)` before temporary URL.
- `GenerateTherapistExportAction`: `! PatientDocumentStorage::disk()->exists($path)` before export inclusion.

Direct `Storage::disk('r2')` usage also exists in backup code/tests, but document-domain object checks consistently use `PatientDocumentStorage::disk()`.

## Cache Keys And TTLs

Confirmed in `StorageService`:

```php
private const int USED_BYTES_CACHE_TTL = 60;

private const string ADMIN_STATS_CACHE_KEY = 'admin:storage:stats';

private const int ADMIN_STATS_CACHE_TTL = 60;
```

Therapist used bytes:

```php
return (int) cache()->remember(
    "therapist:{$therapistProfileId}:storage_used_bytes",
    self::USED_BYTES_CACHE_TTL,
    fn (): int => $this->repository->getUsedBytes($therapistProfileId),
);
```

Admin stats:

```php
return cache()->remember(
    self::ADMIN_STATS_CACHE_KEY,
    self::ADMIN_STATS_CACHE_TTL,
    fn (): array => $this->repository->getSystemStats(),
);
```

Admin Storage overview therapist table/list:

```php
return cache()->remember(
    'admin:storage:therapists_usage',
    30,
    fn (): Collection => $this->repository->listWithUsage(''),
);
```

Exact cache inventory:

| Cache key | TTL | Source |
| --- | ---: | --- |
| `therapist:{id}:storage_used_bytes` | 60 seconds | `StorageService::cachedUsedBytes()` |
| `admin:storage:stats` | 60 seconds | `StorageService::getSystemStats()` |
| `admin:storage:therapists_usage` | 30 seconds | `StorageService::listTherapistsWithUsage('')` |

Invalidation observation:

- Upload/delete/quota/reconcile paths found by grep forget `therapist:{id}:storage_used_bytes` and/or `admin:storage:stats`.
- No current invalidation for `admin:storage:therapists_usage` was found in `app/` or `resources/`; that table cache appears to expire by TTL only.

## Local DB Inventory

Read-only query result from the local DB:

```text
TABLE file_usage
[]
TABLE patient_document
[
    {
        "id": 1,
        "user_id": 5,
        "file_path": "patients/5/lumbar-mri-report.pdf",
        "file_name": "lumbar-mri-report.pdf",
        "file_type": "pdf",
        "file_size": 245760,
        "formatted_file_size": "240.00 KB",
        "file_hash": "aebcf7293218bd10ce4bec62ff3aead26613341597d54a203e5643f774cd9a28",
        "category": "MRI",
        "uploaded_by": 4,
        "created_at": "2026-08-03 13:23:40",
        "updated_at": "2026-08-03 13:23:40"
    },
    {
        "id": 2,
        "user_id": 5,
        "file_path": "patients/5/shoulder-xray.jpg",
        "file_name": "shoulder-xray.jpg",
        "file_type": "jpg",
        "file_size": 512000,
        "formatted_file_size": "500.00 KB",
        "file_hash": "3168f045451a34c1ad24183918901c50cc7aad9c674bd8ee704008ad95247950",
        "category": "X-Ray",
        "uploaded_by": 4,
        "created_at": "2026-08-03 13:23:40",
        "updated_at": "2026-08-03 13:23:40"
    },
    {
        "id": 3,
        "user_id": 5,
        "file_path": "patients/5/gp-referral-letter.pdf",
        "file_name": "gp-referral-letter.pdf",
        "file_type": "pdf",
        "file_size": 98304,
        "formatted_file_size": "96.00 KB",
        "file_hash": "86ff17c0bc3ce9f04bb8c46a3e9f7aed4ddcf2f76cbcf5a62a99df449ccbd16f",
        "category": "Referral Letter",
        "uploaded_by": 4,
        "created_at": "2026-08-03 13:23:40",
        "updated_at": "2026-08-03 13:23:40"
    }
]
TABLE injury_documents
[]
TABLE exercise_documents
[]
```

Local test implication: there are no `file_usage` rows to reconcile right now, even though three `patient_document` metadata rows exist. A future R2-missing-object test will need either seeded/uploaded ledger rows or a clear decision that document metadata rows also participate in reconciliation.

## Bounded Iteration Gap

No suitable bounded-memory file usage iterator exists today.

Evidence:

- `IFileUsageRepository` exposes only `record`, `deleteForSource`, `listForUser`, `sumBytesForTherapist`, `countFilesForTherapist`, and `dailyBytesSeriesForTherapist`.
- `FileUsageRepository` implements those methods only.
- `FileUsage` model has scopes for `user_id` and `source_type`, but no scope or repository method for path lookup or chunked/cursor traversal.

Current `FileUsage` model:

```php
class FileUsage extends Model
{
    /** @use HasFactory<FileUsageFactory> */
    use HasFactory;

    protected static function newFactory(): FileUsageFactory
    {
        return FileUsageFactory::new();
    }

    protected $table = 'file_usage';

    protected $fillable = [
        'user_id',
        'uploaded_by',
        'source_type',
        'source_id',
        'file_name',
        'file_size',
        'file_path',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'uploaded_by' => 'integer',
            'source_id' => 'integer',
            'file_size' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeForSource(Builder $query, string $sourceType): Builder
    {
        return $query->where('source_type', $sourceType);
    }
}
```

Recommended shape for implementation review later, without implementing now:

- Add an interface/repository method that yields `(id, uploaded_by, file_path, file_size, source_type, source_id)` in chunks or via cursor.
- Normalize each path with `PatientDocumentStorage::normalizePath()`.
- Invert the cleanup check: when `PatientDocumentStorage::disk()->exists($path)` is false, treat the ledger/document metadata as stale and reconcile DB/cache/UI.
- Include `admin:storage:therapists_usage` cache invalidation when per-therapist list rows can change.
