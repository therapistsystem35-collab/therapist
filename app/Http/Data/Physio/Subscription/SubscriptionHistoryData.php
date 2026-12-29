<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use App\Domains\Subscriptions\Presenters\TherapistPlanChoicesPresenter;
use App\Http\Data\Shared\OptionData;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/subscription/history: one page of the plan history. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubscriptionHistoryData extends Data
{
    /**
     * @param  list<SubscriptionHistoryRowData>  $rows
     * @param  list<OptionData>  $dates  the days that have records, for the date filter
     * @param  array{total: int, per_page: int, current_page: int, last_page: int}  $meta
     */
    public function __construct(
        public array $rows,
        public int $total,
        public int $historyTotal,
        public array $dates,
        public array $meta,
    ) {}

    /**
     * @param  LengthAwarePaginator<int, array<string, mixed>>  $page
     * @param  list<array{value: string, label: string}>  $dates
     */
    public static function forPage(LengthAwarePaginator $page, int $historyTotal, array $dates): self
    {
        $presenter = app(TherapistPlanChoicesPresenter::class);

        return new self(
            rows: array_map(static fn (array $row): SubscriptionHistoryRowData => SubscriptionHistoryRowData::from($presenter->historyRow($row)), $page->items()),
            total: $page->total(),
            historyTotal: $historyTotal,
            dates: array_map(static fn (array $date): OptionData => new OptionData($date['value'], $date['label']), $dates),
            meta: NumberedPageMeta::of($page),
        );
    }
}
