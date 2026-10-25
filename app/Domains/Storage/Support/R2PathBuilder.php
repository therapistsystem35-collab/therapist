<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

use Illuminate\Support\Str;

final class R2PathBuilder
{
    public static function patientDocumentPath(
        int $therapistId,
        int $patientId,
        string $extension,
    ): string {
        return sprintf(
            'patients/%d/%d/%s.%s',
            $therapistId,
            $patientId,
            (string) Str::uuid(),
            ltrim($extension, '.'),
        );
    }

    public static function caseDocumentPath(
        int $therapistId,
        int $patientId,
        int $caseId,
        string $extension,
    ): string {
        return sprintf(
            'cases/%d/%d/%d/%s.%s',
            $therapistId,
            $patientId,
            $caseId,
            (string) Str::uuid(),
            ltrim($extension, '.'),
        );
    }

    public static function exerciseImagePath(
        int $therapistUserId,
        int $exerciseId,
        string $extension,
    ): string {
        return sprintf(
            'exercises/%d/%d/%s.%s',
            $therapistUserId,
            $exerciseId,
            (string) Str::uuid(),
            ltrim($extension, '.'),
        );
    }

    public static function exerciseDocumentPath(
        int $therapistUserId,
        int $exerciseId,
        string $extension,
    ): string {
        return sprintf(
            'exercises/%d/%d/%s.%s',
            $therapistUserId,
            $exerciseId,
            (string) Str::uuid(),
            ltrim($extension, '.'),
        );
    }

    public static function exerciseLibraryDocumentPath(
        int $exerciseId,
        string $extension,
    ): string {
        return sprintf(
            'exercises/library/%d/%s.%s',
            $exerciseId,
            (string) Str::uuid(),
            ltrim($extension, '.'),
        );
    }

    public static function therapistExportPath(int $therapistId, string $timestamp): string
    {
        return sprintf(
            'therapist-exports/%d/%s_%s.zip',
            $therapistId,
            $timestamp,
            (string) Str::uuid(),
        );
    }

    public static function physioExportPath(int $therapistId, string $type, string $timestamp, string $extension): string
    {
        return sprintf(
            'physio-exports/%d/%s_%s_%s.%s',
            $therapistId,
            $type,
            $timestamp,
            (string) Str::uuid(),
            ltrim($extension, '.'),
        );
    }

    public static function patientExportPath(int $patientUserId, string $type, string $timestamp, string $extension): string
    {
        return sprintf(
            'patient-exports/%d/%s_%s_%s.%s',
            $patientUserId,
            $type,
            $timestamp,
            (string) Str::uuid(),
            ltrim($extension, '.'),
        );
    }

    public static function adminExportPath(int $adminId, string $type, string $timestamp, string $extension): string
    {
        return sprintf(
            'admin-exports/%d/%s_%s_%s.%s',
            $adminId,
            $type,
            $timestamp,
            (string) Str::uuid(),
            ltrim($extension, '.'),
        );
    }

    public static function backupPath(string $filename): string
    {
        return 'backup/scheduled/'.ltrim($filename, '/');
    }
}
