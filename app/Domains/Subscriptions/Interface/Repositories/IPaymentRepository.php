<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Repositories;

use App\Domains\Subscriptions\Models\Payment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface IPaymentRepository
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Payment;

    /**
     * @param  array{
     *     status?: string|null,
     *     order?: string|null,
     * }  $filters
     */
    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator;

    public function countForTherapist(int $therapistUserId): int;

    /**
     * @return array{
     *     total_paid: float,
     *     paid_count: int,
     *     failed_count: int,
     *     outstanding_count: int,
     * }
     */
    public function statsForTherapist(int $therapistUserId): array;

    /**
     * @param  array{
     *     status?: string|null,
     *     order?: string|null,
     *     search?: string|null,
     *     plan_id?: int|string|null,
     * }  $filters
     * @return Collection<int, Payment>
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

    public function sumPaidRevenueForCalendarMonth(int $year, int $month): float;

    public function countFailedOrOverdueSince(\Illuminate\Support\Carbon $since): int;
}
