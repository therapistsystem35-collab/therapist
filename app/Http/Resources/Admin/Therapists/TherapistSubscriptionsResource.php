<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Support\SubscriptionTableRowFormatter;
use App\Domains\Subscriptions\Support\ValidityDayRowFormatter;
use App\Domains\Therapists\DTO\TherapistAdminDetailData;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The subscription tab of the admin therapist page: current plan, history and added validity days.
 *
 * @mixin TherapistAdminDetailData
 */
final class TherapistSubscriptionsResource extends JsonResource
{
    /**
     * @param  LengthAwarePaginator<int, mixed>  $history
     * @param  LengthAwarePaginator<int, mixed>  $validityDays
     */
    public function __construct(
        TherapistAdminDetailData $detail,
        private readonly LengthAwarePaginator $history,
        private readonly LengthAwarePaginator $validityDays,
        /** @var list<array<string, mixed>> */
        private readonly array $endDateChanges = [],
    ) {
        parent::__construct($detail);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TherapistAdminDetailData $detail */
        $detail = $this->resource;

        return [
            'plan' => $detail->subscriptionPlan,
            'status' => $detail->subscriptionStatus,
            'renewal_date' => $detail->renewalDate,
            'ends_at' => $detail->subscriptionEndsAt,
            'ends_at_human' => $detail->subscriptionEndsAtHuman,
            'days_remaining' => $detail->subscriptionDaysRemaining,
            'ends_state' => $detail->subscriptionEndsState,
            'end_date_changes' => $this->endDateChanges,
            'history' => [
                'data' => array_map(
                    fn ($row): array => self::publicRow(SubscriptionTableRowFormatter::formatHistoryRow($row)),
                    $this->history->items(),
                ),
                'meta' => NumberedPageMeta::of($this->history),
            ],
            'validity_days' => [
                'data' => array_map(
                    fn ($row): array => self::publicRow(ValidityDayRowFormatter::formatRow($row)),
                    $this->validityDays->items(),
                ),
                'meta' => NumberedPageMeta::of($this->validityDays),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function publicRow(array $row): array
    {
        if (isset($row['id'])) {
            $row['id'] = EncryptedId::encode((int) $row['id']);
        }

        unset($row['sort_at'], $row['receipt_payment_id']);

        return $row;
    }
}
