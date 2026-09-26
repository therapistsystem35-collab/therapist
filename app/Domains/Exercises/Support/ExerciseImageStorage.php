<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Storage\Support\PatientDocumentStorage;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class ExerciseImageStorage
{
    public const LIST_COVER_TTL_MINUTES = 15;

    public const LIST_COVER_CACHE_SECONDS = 12 * 60;

    public static function temporaryUrl(string $objectKey, ?DateTimeInterface $expiresAt = null): string
    {
        $path = PatientDocumentStorage::normalizePath($objectKey);

        return PatientDocumentStorage::disk()->temporaryUrl(
            $path,
            $expiresAt ?? now()->addMinutes(5),
        );
    }

    /**
     * Signed cover URL for library cards: 15m expiry, cached 12m by object path.
     */
    public static function cachedListCoverUrl(string $objectKey): ?string
    {
        $path = PatientDocumentStorage::normalizePath($objectKey);
        if ($path === '') {
            return null;
        }

        $cacheKey = 'exercises.cover_tmpurl.'.hash('xxh128', $path);

        try {
            /** @var string $url */
            $url = Cache::remember(
                $cacheKey,
                self::LIST_COVER_CACHE_SECONDS,
                static fn (): string => self::temporaryUrl($path, now()->addMinutes(self::LIST_COVER_TTL_MINUTES)),
            );

            return $url !== '' ? $url : null;
        } catch (Throwable) {
            return null;
        }
    }
}
