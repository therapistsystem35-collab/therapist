<?php

declare(strict_types=1);

namespace App\Domains\Storage\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Storage\Support\PatientDocumentStorage;
use Illuminate\Support\Facades\DB;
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
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * deleteIfUnreferenced() for every object the given rows point at, each path once. The rows are
     * keyed by table: session_documents keep the path in file_url, the other tables in file_path. All
     * the given row ids count as deletes in progress.
     *
     * @param  array<string, iterable<object>>  $rowsByTable
     */
    public function deleteRowObjectsIfUnreferenced(array $rowsByTable, string $sourceType, ?int $sourceId, ?int $actorId): void
    {
        $pendingDeleteIds = [];
        $paths = [];

        foreach ($rowsByTable as $table => $rows) {
            $pathColumn = $table === 'session_documents' ? 'file_url' : 'file_path';
            $pendingDeleteIds[$table] = [];

            foreach ($rows as $row) {
                $pendingDeleteIds[$table][] = (int) $row->id;
                $storedPath = (string) $row->{$pathColumn};
                $normalizedPath = PatientDocumentStorage::normalizePath($storedPath);

                if ($normalizedPath !== '') {
                    $paths[$normalizedPath] ??= $storedPath;
                }
            }
        }

        foreach ($paths as $storedPath) {
            $this->deleteIfUnreferenced(
                storedPath: $storedPath,
                pendingDeleteIds: $pendingDeleteIds,
                sourceType: $sourceType,
                sourceId: $sourceId,
                actorId: $actorId,
            );
        }
    }

    /**
     * Deletes an object only when no metadata row outside the pending-delete set
     * still references its path.
     *
     * Runs after the caller's transaction commits (at once when there is none): a delete that
     * rolls back keeps its object, so no row is ever left pointing at a file that is gone. The
     * reference check runs then too, so it sees the committed state. Call it inside the same
     * transaction as the row deletes.
     *
     * @param  array<string, list<int>>  $pendingDeleteIds
     */
    public function deleteIfUnreferenced(
        string $storedPath,
        array $pendingDeleteIds,
        string $sourceType,
        ?int $sourceId,
        ?int $actorId,
    ): void {
        DB::afterCommit(function () use ($storedPath, $pendingDeleteIds, $sourceType, $sourceId, $actorId): void {
            try {
                $this->deleteNow($storedPath, $pendingDeleteIds, $sourceType, $sourceId, $actorId);
            } catch (Throwable $exception) {
                // The rows are already gone and committed; a failed cleanup must not turn that into an error.
                report($exception);
            }
        });
    }

    /**
     * @param  array<string, list<int>>  $pendingDeleteIds
     */
    private function deleteNow(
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
            SystemErrorReporter::report('storage.r2_delete_failed', 'error', $context);
        } catch (Throwable) {
            // Operational logging must never block the database deletion.
        }

        try {
            $this->auditLogService->log(
                AuditAction::StorageR2DeleteFailed,
                null,
                $actorId,
                [],
                $context,
                $sourceType,
                $sourceId,
            );
        } catch (Throwable $auditException) {
            try {
                SystemErrorReporter::report('storage.r2_delete_failure_audit_failed', 'error', [
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'path_hash' => hash('sha256', $path),
                    'exception_class' => $auditException::class,
                    'error' => LogRedactor::maskSensitiveSubstrings($auditException->getMessage()),
                ], $auditException);
            } catch (Throwable) {
                // Reporting remains best-effort so cleanup cannot block deletion.
            }
        }
    }
}
