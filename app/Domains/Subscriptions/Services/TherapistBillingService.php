<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\Subscriptions\Interface\Services\ITherapistBillingService;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class TherapistBillingService implements ITherapistBillingService
{
    public function __construct(
        private readonly IPaymentRepository $paymentRepository,
    ) {}

    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return $this->paymentRepository
            ->paginateForTherapist($therapistUserId, $filters, $perPage, $page)
            ->through(static fn (Payment $payment): array => PaymentTableRowFormatter::formatRow($payment));
    }

    public function countForTherapist(int $therapistUserId): int
    {
        return $this->paymentRepository->countForTherapist($therapistUserId);
    }

    public function statsForTherapist(int $therapistUserId): array
    {
        return $this->paymentRepository->statsForTherapist($therapistUserId);
    }
}
