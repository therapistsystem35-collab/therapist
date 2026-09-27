<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;

final class TherapistUsageFormatter
{
    public static function isUnlimited(?int $max): bool
    {
        return $max !== null && $max === -1;
    }

    /**
     * @return array{
     *     patients: array{
     *         used: int,
     *         max: int|null,
     *         is_unlimited: bool,
     *         used_label: string,
     *         max_label: string,
     *         summary_label: string,
     *         percent: float|null,
     *     },
     *     storage: array{
     *         used_bytes: int,
     *         max_mb: int|null,
     *         is_unlimited: bool,
     *         used_label: string,
     *         max_label: string,
     *         summary_label: string,
     *         percent: float|null,
     *     },
     * }
     */
    public static function emptySnapshot(): array
    {
        return [
            'patients' => self::formatPatientsMetric(0, null),
            'storage' => self::formatStorageMetric(0, null),
        ];
    }

    /**
     * @return array{
     *     patients: array{
     *         used: int,
     *         max: int|null,
     *         is_unlimited: bool,
     *         used_label: string,
     *         max_label: string,
     *         summary_label: string,
     *         percent: float|null,
     *     },
     *     storage: array{
     *         used_bytes: int,
     *         max_mb: int|null,
     *         is_unlimited: bool,
     *         used_label: string,
     *         max_label: string,
     *         summary_label: string,
     *         percent: float|null,
     *     },
     * }
     */
    public static function formatSnapshot(
        int $patientCount,
        ?int $maxPatients,
        int $usedBytes,
        ?int $maxStorageMb,
    ): array {
        return [
            'patients' => self::formatPatientsMetric($patientCount, $maxPatients),
            'storage' => self::formatStorageMetric($usedBytes, $maxStorageMb),
        ];
    }

    /**
     * @return array{
     *     used: int,
     *     max: int|null,
     *     is_unlimited: bool,
     *     used_label: string,
     *     max_label: string,
     *     summary_label: string,
     *     percent: float|null,
     * }
     */
    public static function formatPatientsMetric(int $used, ?int $max): array
    {
        $isUnlimited = self::isUnlimited($max);
        $usedLabel = number_format($used);
        $maxLabel = self::formatPatientsMaxLabel($max, $isUnlimited);
        $summaryLabel = $isUnlimited
            ? $usedLabel.' / Unlimited'
            : ($max !== null ? $usedLabel.' / '.$maxLabel : $usedLabel);

        return [
            'used' => $used,
            'max' => $max,
            'is_unlimited' => $isUnlimited,
            'used_label' => $usedLabel,
            'max_label' => $maxLabel,
            'summary_label' => $summaryLabel,
            'percent' => self::calculatePercent($used, $max, $isUnlimited),
        ];
    }

    /**
     * @return array{
     *     used_bytes: int,
     *     max_mb: int|null,
     *     is_unlimited: bool,
     *     used_label: string,
     *     max_label: string,
     *     summary_label: string,
     *     percent: float|null,
     * }
     */
    public static function formatStorageMetric(int $usedBytes, ?int $maxStorageMb): array
    {
        $isUnlimited = self::isUnlimited($maxStorageMb);
        $usedLabel = self::formatBytes($usedBytes);
        $maxLabel = self::formatStorageMaxLabel($maxStorageMb, $isUnlimited);
        $summaryLabel = $isUnlimited
            ? $usedLabel.' / Unlimited'
            : ($maxStorageMb !== null ? $usedLabel.' / '.$maxLabel : $usedLabel);

        return [
            'used_bytes' => $usedBytes,
            'max_mb' => $maxStorageMb,
            'is_unlimited' => $isUnlimited,
            'used_label' => $usedLabel,
            'max_label' => $maxLabel,
            'summary_label' => $summaryLabel,
            'percent' => self::calculatePercent($usedBytes, $maxStorageMb !== null ? $maxStorageMb * 1024 * 1024 : null, $isUnlimited),
        ];
    }

    private static function formatPatientsMaxLabel(?int $max, bool $isUnlimited): string
    {
        if ($isUnlimited) {
            return 'Unlimited';
        }

        if ($max === null) {
            return '—';
        }

        return number_format($max);
    }

    private static function formatStorageMaxLabel(?int $maxStorageMb, bool $isUnlimited): string
    {
        if ($isUnlimited) {
            return 'Unlimited';
        }

        if ($maxStorageMb === null) {
            return '—';
        }

        return SubscriptionPlanPricing::formatStorage($maxStorageMb);
    }

    private static function calculatePercent(int $used, ?int $max, bool $isUnlimited): ?float
    {
        if ($isUnlimited || $max === null || $max <= 0) {
            return null;
        }

        return min(100.0, round(($used / $max) * 100, 1));
    }

    private static function formatBytes(int $bytes): string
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

    /**
     * Admin therapist detail patient-limit breakdown (plan + extras).
     */
    public static function formatPatientLimitBreakdown(
        ?int $planMaxPatients,
        bool $planUnlimited,
        int $extraPatients,
        ?int $profileMaxPatients,
    ): string {
        if ($planUnlimited || self::isUnlimited($profileMaxPatients)) {
            return 'Unlimited';
        }

        if ($planMaxPatients !== null && $extraPatients > 0) {
            return number_format($planMaxPatients).' + '.number_format($extraPatients);
        }

        if ($planMaxPatients !== null) {
            return number_format($planMaxPatients);
        }

        if ($profileMaxPatients !== null) {
            return number_format($profileMaxPatients);
        }

        return '—';
    }
}
