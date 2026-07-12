<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Interface\Repositories\IPaymentRepository;
use App\Domains\Subscriptions\Interface\Services\IAdminBillingService;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class AdminBillingService implements IAdminBillingService
{
    public function __construct(
        private readonly IPaymentRepository $paymentRepository,
    ) {}

    public function listAll(array $filters): Collection
    {
        return $this->paymentRepository
            ->listAll($filters)
            ->map(static fn (Payment $payment): array => PaymentTableRowFormatter::formatAdminRow($payment))
            ->values();
    }

    public function paginateAll(array $filters, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return $this->paymentRepository
            ->paginateAll($filters, $perPage, $page)
            ->through(static fn (Payment $payment): array => PaymentTableRowFormatter::formatAdminRow($payment));
    }

    public function countAll(): int
    {
        return $this->paymentRepository->countAll();
    }

    public function statsGlobal(): array
    {
        return $this->paymentRepository->statsGlobal();
    }
}
