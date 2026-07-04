<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Services;

interface ITherapistUsageService
{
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
    public function snapshotForTherapist(int $therapistUserId): array;

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     patients: array{
     *         labels: list<string>,
     *         values: list<float>,
     *         has_data: bool,
     *     },
     *     storage: array{
     *         labels: list<string>,
     *         values: list<float>,
     *         has_data: bool,
     *     },
     * }
     */
    public function trendsForTherapist(int $therapistUserId, int $days = 30): array;
}
