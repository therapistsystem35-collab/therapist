<section
    class="therapist-details__subscriptions"
    aria-labelledby="therapist-subscriptions-heading"
>
    <div class="therapist-details__subscriptions-head">
        <div>
            <h2 id="therapist-subscriptions-heading" class="therapist-details__section-title">
                Subscription history
            </h2>
            <p class="therapist-details__subscriptions-hint">
                View past subscriptions or assign a new plan or manual day extension.
            </p>
        </div>
        <div class="therapist-details__subscriptions-actions">
            <button
                type="button"
                class="therapist-details__btn therapist-details__btn--secondary"
                x-on:click="planSubscriptionModalOpen = true"
            >
                Assign plan
            </button>
            <button
                type="button"
                class="therapist-details__btn therapist-details__btn--primary"
                x-on:click="manualDaysModalOpen = true"
            >
                Add days
            </button>
        </div>
    </div>

    <div class="plan-details-page__filters" role="search">
        <label class="plan-details-page__filter-field">
            <span class="plan-details-page__filter-label">Plan</span>
            <input
                type="search"
                class="plan-details-page__filter-input"
                wire:model.live.debounce.300ms="subscriptionSearch"
                placeholder="Search by plan name"
                maxlength="80"
            />
        </label>
        <label class="plan-details-page__filter-field">
            <span class="plan-details-page__filter-label">Status</span>
            <select class="plan-details-page__filter-input" wire:model.live="subscriptionStatusFilter">
                <option value="all">All</option>
                <option value="active">Recorded</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </label>
        <label class="plan-details-page__filter-field">
            <span class="plan-details-page__filter-label">Per page</span>
            <select class="plan-details-page__filter-input" wire:model.live="subscriptionPerPage">
                <option value="10">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
            </select>
        </label>
    </div>

    @if (count($subscriptionRows) === 0)
        <p class="plan-details-page__empty">
            @if ($subscriptionTotalForTherapist === 0)
                No subscriptions recorded for this therapist yet.
            @else
                No subscriptions match the current filters.
            @endif
        </p>
    @else
        <div class="plan-details-page__table-wrap">
            <table class="plan-details-page__table therapist-details__subscriptions-table">
                <thead>
                    <tr>
                        <th class="therapist-details__col-plan">Plan</th>
                        <th class="therapist-details__col-price">Total price</th>
                        <th class="therapist-details__col-discount">Discount</th>
                        <th class="therapist-details__col-status">Status</th>
                        <th class="therapist-details__col-notes">Notes</th>
                        <th class="therapist-details__col-created">Created</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($subscriptionRows as $row)
                        <tr wire:key="therapist-subscription-{{ $row['id'] }}">
                            <td class="therapist-details__col-plan">
                                <span
                                    class="plan-details-page__cell-text"
                                    @if ($row['plan_name']['title'] !== '') title="{{ $row['plan_name']['title'] }}" @endif
                                >{{ $row['plan_name']['text'] }}</span>
                            </td>
                            <td class="therapist-details__col-price">
                                <span class="plan-details-page__cell-text" title="{{ $row['total_price'] }}">
                                    {{ $row['total_price'] }}
                                </span>
                            </td>
                            <td class="therapist-details__col-discount">
                                <span
                                    class="plan-details-page__cell-text"
                                    @if ($row['discount']['title'] !== '') title="{{ $row['discount']['title'] }}" @endif
                                >{{ $row['discount']['text'] }}</span>
                            </td>
                            <td class="therapist-details__col-status">
                                @php
                                    $statusVariant = match ($row['status_variant']) {
                                        'success' => 'success',
                                        default => 'danger',
                                    };
                                @endphp
                                <span
                                    class="admin-dashboard__badge admin-dashboard__badge--{{ $statusVariant }}"
                                    title="{{ $row['status_label'] }}"
                                >
                                    {{ $row['status_label'] }}
                                </span>
                            </td>
                            <td class="therapist-details__col-notes">
                                <span
                                    class="plan-details-page__cell-text"
                                    @if ($row['notes']['title'] !== '') title="{{ $row['notes']['title'] }}" @endif
                                >{{ $row['notes']['text'] }}</span>
                            </td>
                            <td class="therapist-details__col-created">
                                <span class="plan-details-page__cell-datetime">{{ $row['created_at'] }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($subscriptionsPaginator !== null && $subscriptionsPaginator->hasPages())
            <div class="plan-details-page__pagination">
                {{ $subscriptionsPaginator->links() }}
            </div>
        @endif
    @endif
</section>
