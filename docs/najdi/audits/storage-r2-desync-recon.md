# Storage/R2 Desync Recon: Hussein Najdi

Date: 2026-08-10

Scope: read-only reconnaissance only, except writing this audit note. No DB writes,
R2 deletes, cache clears, commits, or pushes were performed.

## Target Resolution

The exact email from the task, `husseinjounier@gmail.com`, did not match any
`users` row in the running Docker PHP 8.4 app environment.

A broader lookup by Hussein/Najdi fragments found one nearby user:

| users.id | first_name | last_name | email | role | therapist_profile_id |
|---:|---|---|---|---|---|
| 31 | Hussein | Najdi | husseinnajdi2025@outlook.com | therapist | null |

That user currently has no `therapist_profiles` row. The Admin Storage overview
is driven from `therapist_profiles`, so this local running environment does not
currently contain a storage-overview row for Hussein Najdi.

## Requested Document Metadata Tables

Checked tables:

- `patient_document`
- `injury_documents`
- `exercise_documents`

The live column checks show none of these three tables has a `deleted_at` column:

- `patient_document`: `id`, `user_id`, `file_path`, `file_name`, `file_type`,
  `file_size`, `formatted_file_size`, `file_hash`, `category`, `uploaded_by`,
  `created_at`, `updated_at`
- `injury_documents`: `id`, `injury_id`, `file_path`, `file_name`, `file_type`,
  `file_size`, `formatted_file_size`, `file_hash`, `category`, `uploaded_by`,
  `created_at`, `updated_at`
- `exercise_documents`: `id`, `exercise_id`, `file_path`, `file_name`,
  `file_type`, `file_size`, `formatted_file_size`, `file_hash`, `category`,
  `uploaded_by`, `created_at`, `updated_at`

Rows for the only matched Hussein Najdi user (`users.id = 31`) by `uploaded_by`:

| table | rows |
|---|---:|
| `patient_document` | 0 |
| `injury_documents` | 0 |
| `exercise_documents` | 0 |

Rows in those tables with `file_size` between 180 KB and 230 KB, to look for the
reported approximately 201 KB file:

| table | rows |
|---|---:|
| `patient_document` | 0 |
| `injury_documents` | 0 |
| `exercise_documents` | 0 |

Exact requested row report: no matching rows were present, so there are no
matching `id`, `file_path`, `file_size`, `formatted_file_size`, `uploaded_by`,
`created_at`, or `deleted_at` values to report.

Additional sanity checks:

- `file_usage` row count: 0
- `therapist_profiles` rows with `storage_used_bytes > 0`: 0
- `therapist_profiles` row for `users.id = 31`: none

## R2 Existence Check

Because there were no matching document metadata rows for the target therapist,
there were no target `file_path` values to HEAD/list in the `theralink-documents`
R2 bucket.

I did not delete anything from R2 and did not perform any R2 write operation.

## ReconcileStorageUsage Logic

`app/Console/Commands/ReconcileStorageUsage.php` reconciles each therapist
profile by comparing a calculated value from the storage repository with the
denormalized `therapist_profiles.storage_used_bytes` value:

```php
$actual = $this->repository->calculateActualUsedBytes($therapistProfileId);
$recorded = $this->repository->getRecordedUsedBytes($therapistProfileId);

if ($actual !== $recorded) {
    DB::table('therapist_profiles')
        ->where('id', $therapistProfileId)
        ->update(['storage_used_bytes' => $actual]);

    cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
```

`app/Domains/Storage/Repositories/StorageRepository.php` defines
`calculateActualUsedBytes()` as a sum from the `file_usage` ledger:

```php
public function calculateActualUsedBytes(int $therapistProfileId): int
{
    $therapistUserId = $this->therapistUserIdForProfile($therapistProfileId);

    return $this->fileUsageRepository->sumBytesForTherapist($therapistUserId);
}
```

`app/Domains/Storage/Repositories/FileUsageRepository.php` implements that as:

```php
public function sumBytesForTherapist(int $therapistUserId): int
{
    return (int) FileUsage::query()
        ->where('uploaded_by', $therapistUserId)
        ->sum('file_size');
}
```

Conclusion from code inspection: `theralink:reconcile-storage` recomputes from
DB ledger rows only. It does not cross-check whether each `file_usage.file_path`
or document metadata `file_path` still exists in R2.

The command is scheduled daily at 02:00 in `routes/console.php`:

```php
// Recalculate storage_used_bytes for all therapists from the file_usage ledger.
Schedule::command('theralink:reconcile-storage')->dailyAt('02:00');
```

## Redis Cache Check

Laravel cache config in the app container:

- cache store: `redis`
- cache prefix: `theralink-cache-`
- Redis cache DB: `0`

Read-only Redis checks were run against DB 0.

Requested/admin storage key:

| logical key | actual Redis key | EXISTS | TTL | TYPE | value |
|---|---|---:|---:|---|---|
| `admin:storage:stats` | `theralink-cache-admin:storage:stats` | 0 | -2 | none | absent |

Relevant Admin Storage overview list key:

| logical key | actual Redis key | EXISTS | TTL | TYPE | value |
|---|---|---:|---:|---|---|
| `admin:storage:therapists_usage` | `theralink-cache-admin:storage:therapists_usage` | 0 | -2 | none | absent |

Target therapist key:

There is no resolved `therapist_profiles.id` for Hussein Najdi in this
environment, so there is no valid `therapist:{id}:storage_used_bytes` key to
check for that therapist. A storage-key scan limited to
`theralink-cache-*storage*` returned no keys.

## R2ObjectCleanupService Notes

`R2ObjectCleanupService` only runs when app delete flows call it. It normalizes a
stored path, checks whether another metadata row still references that path, then
checks/deletes the object:

```php
if ($path === '' || $this->hasRemainingReference($storedPath, $path, $pendingDeleteIds)) {
    return false;
}

try {
    $disk = PatientDocumentStorage::disk();

    if (! $disk->exists($path)) {
        $this->recordFailure(
            path: $path,
            reason: 'object_missing',
```

This service is not a periodic bucket reconciliation mechanism. If an object is
deleted directly from R2, bypassing app delete paths, this service is not invoked.

## Conclusion

This running environment does not currently reproduce the reported state.
Specifically:

- No user exists for `husseinjounier@gmail.com`.
- The nearby `Hussein Najdi` user (`husseinnajdi2025@outlook.com`, `users.id =
  31`) has no `therapist_profiles` row.
- No rows exist for `users.id = 31` in `patient_document`, `injury_documents`, or
  `exercise_documents`.
- No 180-230 KB document metadata rows exist in those three tables.
- `file_usage` is empty.
- No relevant Redis storage cache keys exist.

Given the actual data available here, the specific “Admin Storage overview still
shows 1 file / 201 KB for hsen najdi” symptom is not currently attributable to a
live stale Redis key in this environment, nor to a visible target DB metadata row
in the requested tables. The local evidence instead indicates the environment is
out of sync with the reported UI/database state, or the reported row exists in a
different database/environment than the one currently attached to
`myproject-app-1`.

Broader code-level conclusion: the app’s storage accounting trusts database
state, especially the `file_usage` ledger. The scheduled
`theralink:reconcile-storage` command reconciles `therapist_profiles.storage_used_bytes`
to `file_usage`, not to actual R2 bucket contents. I did not find any current
mechanism that periodically detects “DB row exists but R2 object does not” and
repairs storage accounting. Manual R2 deletion can therefore desync object
existence from DB metadata/ledger state unless an app code path later checks that
specific path for display/download/delete behavior.
