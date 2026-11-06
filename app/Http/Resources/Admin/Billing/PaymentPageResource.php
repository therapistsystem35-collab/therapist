<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Billing;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

/**
 * The admin payments table: one page of rows under `data`, the summary `stats`, the page `meta`
 * (lib/api/types.ts PageMeta plus the count with no filters) and the plan filter options.
 */
final class PaymentPageResource extends ResourceCollection
{
    public $collects = PaymentRowResource::class;

    /**
     * @param  LengthAwarePaginator<int, array<string, mixed>>  $page  AdminBillingService::paginateAll()
     * @param  array<string, mixed>  $stats  AdminBillingService::statsGlobal()
     * @param  Collection<int, SubscriptionPlan>  $plans
     */
    public function __construct(
        private readonly LengthAwarePaginator $page,
        private readonly array $stats,
        private readonly int $unfiltered,
        private readonly Collection $plans,
    ) {
        parent::__construct(collect($page->items()));
    }

    /**
     * @return array<string, mixed>
     */
    public function with(Request $request): array
    {
        return [
            'stats' => [
                'total_paid_formatted' => PaymentTableRowFormatter::formatMoney((float) $this->stats['total_paid']),
                'paid_count' => (int) $this->stats['paid_count'],
                'failed_count' => (int) $this->stats['failed_count'],
                'outstanding_count' => (int) $this->stats['outstanding_count'],
            ],
            'meta' => [
                'total' => $this->page->total(),
                'per_page' => $this->page->perPage(),
                'current_page' => $this->page->currentPage(),
                'has_more' => $this->page->hasMorePages(),
                'unfiltered' => $this->unfiltered,
            ],
            'plans' => $this->plans->map(static fn (SubscriptionPlan $plan): array => [
                'id' => EncryptedId::encode((int) $plan->id),
                'name' => (string) $plan->name,
            ])->values()->all(),
        ];
    }
}
