<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface IAdminBillingService
{
    /**
     * @param  array{
     *     status?: string|null,
     *     order?: string|null,
     *     search?: string|null,
     *     plan_id?: int|string|null,
     * }  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function listAll(array $filters): Collection;

    /**
     * @param  array{
     *     status?: string|null,
     *     order?: string|null,
     *     search?: string|null,
     *     plan_id?: int|string|null,
     * }  $filters
     */
    public function paginateAll(array $filters, int $perPage, int $page = 1): LengthAwarePaginator;

    public function countAll(): int;

    /**
     * @return array{
     *     total_paid: float,
     *     paid_count: int,
     *     failed_count: int,
     *     outstanding_count: int,
     * }
     */
    public function statsGlobal(): array;

    /**
     * @return array{
     *     current_amount: float,
     *     prior_amount: float,
     *     current_label: string,
     *     prior_label: string,
     *     has_prior_data: bool,
     *     change_label: string|null,
     *     change_positive: bool,
     * }
     */
    public function monthlyRevenueDashboardStats(): array;
}
