<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Support\SubscriptionTableRowFormatter;
use App\Domains\Subscriptions\Support\ValidityDayRowFormatter;
use App\Domains\Therapists\DTO\TherapistAdminDetailData;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/therapists/{therapist}/subscriptions: the term, its history and the days an admin granted. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TherapistSubscriptionsData extends Data
{
    /**
     * @param  list<array<string, mixed>>  $endDateChanges  EndDateChange::recentFor()
     */
    public function __construct(
        public string $plan,
        public string $status,
        public string $renewalDate,
        public string $endsAt,
        public string $endsAtHuman,
        public ?int $daysRemaining,
        public string $endsState,
        public array $endDateChanges,
        public RowPageData $history,
        public RowPageData $validityDays,
    ) {}

    /**
     * @param  LengthAwarePaginator<int, mixed>  $history
     * @param  LengthAwarePaginator<int, mixed>  $validityDays
     * @param  list<array<string, mixed>>  $endDateChanges
     */
    public static function forDetail(TherapistAdminDetailData $detail, LengthAwarePaginator $history, LengthAwarePaginator $validityDays, array $endDateChanges = []): self
    {
        return new self(
            plan: $detail->subscriptionPlan,
            status: $detail->subscriptionStatus,
            renewalDate: $detail->renewalDate,
            endsAt: $detail->subscriptionEndsAt,
            endsAtHuman: $detail->subscriptionEndsAtHuman,
            daysRemaining: $detail->subscriptionDaysRemaining,
            endsState: $detail->subscriptionEndsState,
            endDateChanges: $endDateChanges,
            history: new RowPageData(
                array_map(static fn ($row): array => self::publicRow(SubscriptionTableRowFormatter::formatHistoryRow($row)), array_values($history->items())),
                NumberedPageMeta::of($history),
            ),
            validityDays: new RowPageData(
                array_map(static fn ($row): array => self::publicRow(ValidityDayRowFormatter::formatRow($row)), array_values($validityDays->items())),
                NumberedPageMeta::of($validityDays),
            ),
        );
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
