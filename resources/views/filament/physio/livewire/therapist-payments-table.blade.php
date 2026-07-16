<div class="physio-billing__table-block">
    <div class="physio-billing__filters" role="search">
        <label class="physio-billing__filter-field">
            <span class="physio-billing__filter-label">Status</span>
            <select class="physio-billing__filter-input" wire:model.live="paymentStatusFilter">
                <option value="all">All statuses</option>
                <option value="paid">Paid</option>
                <option value="failed">Failed</option>
                <option value="pending">Pending</option>
                <option value="overdue">Overdue</option>
                <option value="refunded">Refunded</option>
            </select>
        </label>
        <label class="physio-billing__filter-field">
            <span class="physio-billing__filter-label">Order</span>
            <select class="physio-billing__filter-input" wire:model.live="paymentOrderFilter">
                <option value="newest">Newest first</option>
                <option value="oldest">Oldest first</option>
            </select>
        </label>
        <label class="physio-billing__filter-field">
            <span class="physio-billing__filter-label">Per page</span>
            <select class="physio-billing__filter-input" wire:model.live="paymentPerPage">
                <option value="10">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
            </select>
        </label>
        <div class="physio-billing__filter-field physio-billing__filter-field--actions">
            <span class="physio-billing__filter-label physio-billing__filter-label--spacer" aria-hidden="true">&nbsp;</span>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                wire:click="clearFilters"
            >
                <span class="pcd-btn__label">Clear filters</span>
            </button>
        </div>
    </div>

    @if ($paymentsUnfilteredCount > 0)
        <p class="physio-billing__result-summary" aria-live="polite">
            @if ($paymentsMatchingCount === $paymentsUnfilteredCount)
                {{ number_format($paymentsMatchingCount) }} payments
            @else
                {{ number_format($paymentsMatchingCount) }} matching
                <span class="physio-billing__result-summary-muted">· {{ number_format($paymentsUnfilteredCount) }} total (unfiltered)</span>
            @endif
        </p>
    @endif

    @if (count($paymentRows) === 0)
        <p class="physio-billing__empty">
            @if ($paymentsUnfilteredCount === 0)
                No payments yet.
            @else
                No payments match the selected filters.
            @endif
        </p>
    @else
        <div class="physio-billing__table-wrap">
            <table class="physio-billing__table">
                <thead>
                    <tr>
                        <th class="physio-billing__col-date">Date</th>
                        <th class="physio-billing__col-plan">Plan</th>
                        <th class="physio-billing__col-amount">Amount</th>
                        <th class="physio-billing__col-status">Status</th>
                        <th class="physio-billing__col-invoice">Invoice #</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($paymentRows as $row)
                        <tr wire:key="physio-payment-{{ $row['id'] }}">
                            <td class="physio-billing__col-date">
                                <span class="physio-billing__cell-datetime">{{ $row['display_date'] }}</span>
                            </td>
                            <td class="physio-billing__col-plan">
                                <span
                                    class="physio-billing__cell-text"
                                    @if ($row['plan_name_title'] !== '') title="{{ $row['plan_name_title'] }}" @endif
                                >
                                    {{ $row['plan_name'] }}
                                </span>
                            </td>
                            <td class="physio-billing__col-amount">
                                <span class="physio-billing__cell-amount">{{ $row['amount'] }}</span>
                            </td>
                            <td class="physio-billing__col-status">
                                @php
                                    $statusVariant = match ($row['status_variant']) {
                                        'success' => 'success',
                                        'warning' => 'warning',
                                        'gray' => 'gray',
                                        default => 'danger',
                                    };
                                @endphp
                                <span
                                    class="physio-billing__badge physio-billing__badge--{{ $statusVariant }}"
                                    title="{{ $row['status_label'] }}"
                                >
                                    {{ $row['status_label'] }}
                                </span>
                            </td>
                            <td class="physio-billing__col-invoice">
                                <span class="physio-billing__cell-text">{{ $row['invoice_number'] }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($paymentsPaginator !== null && $paymentsPaginator->hasPages())
            <div class="physio-billing__pagination">
                {{ $paymentsPaginator->links() }}
            </div>
        @endif
    @endif
</div>
