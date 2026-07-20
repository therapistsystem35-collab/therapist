<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\Subscriptions\Models\Payment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class PaymentRepository implements IPaymentRepository
{
    public function create(array $data): Payment
    {
        return Payment::query()->create($data);
    }

    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return $this->queryForTherapist($therapistUserId, $filters)
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function countForTherapist(int $therapistUserId): int
    {
        return Payment::query()
            ->whereHas('subscription', static fn (Builder $query): Builder => $query->where('therapist_id', $therapistUserId))
            ->count();
    }

    public function statsForTherapist(int $therapistUserId): array
    {
        $baseQuery = Payment::query()
            ->whereHas('subscription', static fn (Builder $query): Builder => $query->where('therapist_id', $therapistUserId));

        $totalPaid = (float) (clone $baseQuery)
            ->where('status', PaymentStatus::Paid)
            ->sum('amount');

        $paidCount = (int) (clone $baseQuery)
            ->where('status', PaymentStatus::Paid)
            ->count();

        $failedCount = (int) (clone $baseQuery)
            ->where('status', PaymentStatus::Failed)
            ->count();

        $outstandingCount = (int) (clone $baseQuery)
            ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Overdue])
            ->count();

        return [
            'total_paid' => $totalPaid,
            'paid_count' => $paidCount,
            'failed_count' => $failedCount,
            'outstanding_count' => $outstandingCount,
        ];
    }

    public function listAll(array $filters): Collection
    {
        return $this->queryAll($filters)->get();
    }

    public function paginateAll(array $filters, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return $this->queryAll($filters)
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function countAll(): int
    {
        return Payment::query()->count();
    }

    public function statsGlobal(): array
    {
        $baseQuery = Payment::query();

        $totalPaid = (float) (clone $baseQuery)
            ->where('status', PaymentStatus::Paid)
            ->sum('amount');

        $paidCount = (int) (clone $baseQuery)
            ->where('status', PaymentStatus::Paid)
            ->count();

        $failedCount = (int) (clone $baseQuery)
            ->where('status', PaymentStatus::Failed)
            ->count();

        $outstandingCount = (int) (clone $baseQuery)
            ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Overdue])
            ->count();

        return [
            'total_paid' => $totalPaid,
            'paid_count' => $paidCount,
            'failed_count' => $failedCount,
            'outstanding_count' => $outstandingCount,
        ];
    }

    public function sumPaidRevenueForCalendarMonth(int $year, int $month): float
    {
        $from = Carbon::create($year, $month, 1)->startOfMonth();
        $to = $from->copy()->endOfMonth();

        return (float) Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$from, $to])
            ->sum('amount');
    }

    public function countFailedOrOverdueSince(Carbon $since): int
    {
        return Payment::query()
            ->whereIn('status', [PaymentStatus::Failed, PaymentStatus::Overdue])
            ->where(function (Builder $query) use ($since): void {
                $query->where('created_at', '>=', $since)
                    ->orWhere('updated_at', '>=', $since)
                    ->orWhere(function (Builder $failedQuery) use ($since): void {
                        $failedQuery->whereNotNull('failed_at')
                            ->where('failed_at', '>=', $since);
                    });
            })
            ->count();
    }

    /**
     * @param  array{status?: string|null, order?: string|null}  $filters
     * @return Builder<Payment>
     */
    private function queryForTherapist(int $therapistUserId, array $filters): Builder
    {
        $query = Payment::query()
            ->with(['subscription.plan:id,name'])
            ->whereHas('subscription', static fn (Builder $inner): Builder => $inner->where('therapist_id', $therapistUserId));

        $order = (string) ($filters['order'] ?? 'newest');

        if ($order === 'oldest') {
            $query->orderByRaw('COALESCE(paid_at, created_at) ASC');
        } else {
            $query->orderByRaw('COALESCE(paid_at, created_at) DESC');
        }

        $status = (string) ($filters['status'] ?? 'all');

        if ($status !== 'all' && $status !== '') {
            $paymentStatus = PaymentStatus::tryFrom($status);

            if ($paymentStatus !== null) {
                $query->where('status', $paymentStatus);
            }
        }

        return $query;
    }

    /**
     * @param  array{
     *     status?: string|null,
     *     order?: string|null,
     *     search?: string|null,
     *     plan_id?: int|string|null,
     * }  $filters
     * @return Builder<Payment>
     */
    private function queryAll(array $filters): Builder
    {
        $query = Payment::query()
            ->with([
                'subscription.plan:id,name',
                'subscription.therapist:id,first_name,middle_name,last_name,email',
                'subscription.therapist.therapistProfile:id,user_id',
            ]);

        $order = (string) ($filters['order'] ?? 'newest');

        if ($order === 'oldest') {
            $query->orderByRaw('COALESCE(paid_at, created_at) ASC');
        } else {
            $query->orderByRaw('COALESCE(paid_at, created_at) DESC');
        }

        $status = (string) ($filters['status'] ?? 'all');

        if ($status !== 'all' && $status !== '') {
            $paymentStatus = PaymentStatus::tryFrom($status);

            if ($paymentStatus !== null) {
                $query->where('status', $paymentStatus);
            }
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';

            $query->whereHas('subscription.therapist', static function (Builder $therapistQuery) use ($like): void {
                $therapistQuery->where(function (Builder $inner) use ($like): void {
                    $inner->whereRaw('LOWER(email) LIKE LOWER(?)', [$like])
                        ->orWhereRaw(
                            "LOWER(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(middle_name, ''), ' ', COALESCE(last_name, ''))) LIKE LOWER(?)",
                            [$like],
                        );
                });
            });
        }

        $planId = $filters['plan_id'] ?? null;

        if ($planId !== null && $planId !== '' && $planId !== 'all') {
            $query->whereHas('subscription', static fn (Builder $subscriptionQuery): Builder => $subscriptionQuery->where('plan_id', (int) $planId));
        }

        return $query;
    }
}
