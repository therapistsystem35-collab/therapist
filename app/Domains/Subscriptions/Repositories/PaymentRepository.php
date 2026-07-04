<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Enums\PaymentStatus;
use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\Subscriptions\Models\Payment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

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
}
