<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use InvalidArgumentException;
use Throwable;

/**
 * Shared Filament handling for document upload quota / rate-limit / invalid-file failures.
 *
 * Panel Concerns keep authorize / refresh / notify success paths; this only maps known
 * Domain exceptions onto notify + field errors.
 */
final class DocumentUploadFailureHandler
{
    /**
     * @param  callable(string): void  $notifyError
     * @param  callable(string, string): void  $addError
     * @return bool True when the exception was handled (caller should return).
     */
    public static function handle(
        Throwable $e,
        string $fileField,
        callable $notifyError,
        callable $addError,
    ): bool {
        if ($e instanceof StorageQuotaExceededException || $e instanceof UploadRateLimitException) {
            $notifyError($e->getMessage());

            return true;
        }

        if ($e instanceof InvalidArgumentException) {
            $notifyError($e->getMessage());
            $addError($fileField, $e->getMessage());

            return true;
        }

        return false;
    }
}
