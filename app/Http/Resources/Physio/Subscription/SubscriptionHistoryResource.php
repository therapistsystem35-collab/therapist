<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Subscription;

use App\Domains\Subscriptions\Presenters\TherapistPlanChoicesPresenter;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One page of the physio subscription history (plans and bonus days), the unfiltered count that
 * decides whether filters show, and the dates for the date filter.
 */
final class SubscriptionHistoryResource extends JsonResource
{
    /**
     * @param  LengthAwarePaginator<int, array<string, mixed>>  $page
     * @param  list<array{value: string, label: string}>  $dates
     */
    public function __construct(
        private readonly LengthAwarePaginator $page,
        private readonly int $historyTotal,
        private readonly array $dates,
    ) {
        parent::__construct($page);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $presenter = app(TherapistPlanChoicesPresenter::class);

        return [
            'rows' => array_map(static fn (array $row): array => $presenter->historyRow($row), $this->page->items()),
            'total' => $this->page->total(),
            'history_total' => $this->historyTotal,
            'dates' => $this->dates,
            'meta' => NumberedPageMeta::of($this->page),
        ];
    }
}
