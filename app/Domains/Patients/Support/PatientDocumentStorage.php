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

        $baseUrl = rtrim((string) env('AWS_URL'), '/');

        if ($baseUrl !== '' && str_starts_with($filePath, $baseUrl)) {
            return ltrim(substr($filePath, strlen($baseUrl)), '/');
        }

        $parsed = parse_url($filePath, PHP_URL_PATH);

        return $parsed !== null ? ltrim($parsed, '/') : $filePath;
    }
}
