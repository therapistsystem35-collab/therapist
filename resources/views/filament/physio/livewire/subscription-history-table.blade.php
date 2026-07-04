<div class="physio-subscription-history__table-block">
    <div class="physio-subscription-history__filters" role="search">
        <label class="physio-subscription-history__filter-field">
            <span class="physio-subscription-history__filter-label">Order</span>
            <select class="physio-subscription-history__filter-input" wire:model.live="subscriptionOrderFilter">
                <option value="newest">Newest first</option>
                <option value="oldest">Oldest first</option>
            </select>
        </label>
        <label class="physio-subscription-history__filter-field">
            <span class="physio-subscription-history__filter-label">Date</span>
            <select class="physio-subscription-history__filter-input" wire:model.live="subscriptionDateFilter">
                <option value="all">All dates</option>
                @foreach ($availableDates as $dateOption)
                    <option value="{{ $dateOption['value'] }}">{{ $dateOption['label'] }}</option>
                @endforeach
            </select>
        </label>
        <label class="physio-subscription-history__filter-field">
            <span class="physio-subscription-history__filter-label">Per page</span>
            <select class="physio-subscription-history__filter-input" wire:model.live="subscriptionPerPage">
                <option value="10">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
            </select>
        </label>
    </div>

    @if (count($subscriptionRows) === 0)
        <p class="physio-subscription-history__empty">
            @if ($subscriptionTotalForTherapist === 0)
                No subscription history yet.
            @else
                No subscriptions match the selected filters.
            @endif
        </p>
    @else
        <div class="physio-subscription-history__table-wrap">
            <table class="physio-subscription-history__table">
                <thead>
                    <tr>
                        <th class="physio-subscription-history__col-plan">Plan</th>
                        <th class="physio-subscription-history__col-duration">Duration</th>
                        <th class="physio-subscription-history__col-price">Total price</th>
                        <th class="physio-subscription-history__col-discount">Discount</th>
                        <th class="physio-subscription-history__col-status">Status</th>
                        <th class="physio-subscription-history__col-created">Created</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($subscriptionRows as $row)
                        <tr wire:key="physio-subscription-{{ $row['id'] }}">
                            <td class="physio-subscription-history__col-plan">
                                <span
                                    class="physio-subscription-history__cell-text"
                                    @if ($row['plan_name']['title'] !== '') title="{{ $row['plan_name']['title'] }}" @endif
                                >{{ $row['plan_name']['text'] }}</span>
                            </td>
                            <td class="physio-subscription-history__col-duration">
                                <span class="physio-subscription-history__cell-text">{{ $row['duration'] }}</span>
                            </td>
                            <td class="physio-subscription-history__col-price">
                                <span class="physio-subscription-history__cell-text" title="{{ $row['total_price'] }}">
                                    {{ $row['total_price'] }}
                                </span>
                            </td>
                            <td class="physio-subscription-history__col-discount">
                                <span
                                    class="physio-subscription-history__cell-text"
                                    @if ($row['discount']['title'] !== '') title="{{ $row['discount']['title'] }}" @endif
                                >{{ $row['discount']['text'] }}</span>
                            </td>
                            <td class="physio-subscription-history__col-status">
                                @php
                                    $statusVariant = match ($row['status_variant']) {
                                        'success' => 'success',
                                        default => 'danger',
                                    };
                                @endphp
                                <span
                                    class="physio-subscription-history__badge physio-subscription-history__badge--{{ $statusVariant }}"
                                    title="{{ $row['status_label'] }}"
                                >
                                    {{ $row['status_label'] }}
                                </span>
                            </td>
                            <td class="physio-subscription-history__col-created">
                                <span class="physio-subscription-history__cell-datetime">{{ $row['created_at'] }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($subscriptionsPaginator !== null && $subscriptionsPaginator->hasPages())
            <div class="physio-subscription-history__pagination">
                {{ $subscriptionsPaginator->links() }}
            </div>
        @endif
    @endif
</div>
