<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Interface\Services;

use Illuminate\Pagination\LengthAwarePaginator;

interface ISystemActivityAdminService
{
    /**
     * @return array<string, string>
     */
    public function actionOptions(?string $panelCategory = null): array;

    /**
     * @return array<string, string>
     */
    public function actorOptions(): array;

    /**
     * @return array<string, string>
     */
    public function entityTypeOptions(): array;

    /**
     * @return array<string, string>
     */
    public function panelCategoryOptions(): array;

    /**
     * @return array<string, mixed>|null
     */
    public function findPresented(int $id): ?array;

    public function paginate(
        int $page,
        int $perPage,
        int $maxPages,
        ?string $search,
        string $panelCategory,
        string $action,
        string $actorId,
        string $entityType,
        string $datePreset,
        ?string $dateFrom,
        ?string $dateTo,
    ): LengthAwarePaginator;
}
