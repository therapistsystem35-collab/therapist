<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Billing;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\PaymentTableRowFormatter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * One row of the admin payments table: a PaymentTableRowFormatter::formatAdminRow() array with its ids encrypted.
 */
final class PaymentRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;
        $profileId = $row['therapist_profile_id'] ?? null;
        unset($row['therapist_profile_id']);

        return [
            ...$row,
            'id' => EncryptedId::encode((int) $row['id']),
            'therapist_id' => $profileId !== null ? EncryptedId::encode((int) $profileId) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $stats  AdminBillingService::statsGlobal()
     * @return array{total_paid_formatted: string, paid_count: int, failed_count: int, outstanding_count: int}
     */
    public static function stats(array $stats): array
    {
        return [
            'total_paid_formatted' => PaymentTableRowFormatter::formatMoney((float) $stats['total_paid']),
            'paid_count' => (int) $stats['paid_count'],
            'failed_count' => (int) $stats['failed_count'],
            'outstanding_count' => (int) $stats['outstanding_count'],
        ];
    }

    /**
     * `meta` of the table: lib/api/types.ts PageMeta plus the count with no filters.
     *
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{total: int, per_page: int, current_page: int, has_more: bool, unfiltered: int}
     */
    public static function meta(LengthAwarePaginator $page, int $unfiltered): array
    {
        return [
            'total' => $page->total(),
            'per_page' => $page->perPage(),
            'current_page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
            'unfiltered' => $unfiltered,
        ];
    }

    /**
     * @param  Collection<int, SubscriptionPlan>  $plans
     * @return list<array{id: string, name: string}>
     */
    public static function planOptions(Collection $plans): array
    {
        return $plans->map(static fn (SubscriptionPlan $plan): array => [
            'id' => EncryptedId::encode((int) $plan->id),
            'name' => (string) $plan->name,
        ])->values()->all();
    }
}
