<div class="therapist-details__validity-table-block">
    <div class="plan-details-page__filters" role="search">
        <label class="plan-details-page__filter-field">
            <span class="plan-details-page__filter-label">Per page</span>
            <select class="plan-details-page__filter-input" wire:model.live="quotaLimitPerPage">
                <option value="10">10</option>
                <option value="25">25</option>
                <option value="50">50</option>
            </select>
        </label>
    </div>

    @if (count($quotaLimitRows) === 0)
        <p class="plan-details-page__empty">
            No manual quota increases have been recorded for this therapist yet.
        </p>
    @else
        <div class="plan-details-page__table-wrap">
            <table class="plan-details-page__table therapist-details__validity-table therapist-details__quota-table">
                <thead>
                    <tr>
                        <th class="therapist-details__col-vtype">Type</th>
                        <th class="therapist-details__col-vdays">Amount</th>
                        <th class="therapist-details__col-vnotes">Note</th>
                        <th class="therapist-details__col-vcreated">Created</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($quotaLimitRows as $row)
                        <tr wire:key="therapist-quota-limit-{{ $row['id'] }}">
                            <td class="therapist-details__col-vtype">
                                <span class="admin-dashboard__badge admin-dashboard__badge--neutral">
                                    {{ $row['type_label'] }}
                                </span>
                            </td>
                            <td class="therapist-details__col-vdays">
                                <span class="admin-dashboard__badge admin-dashboard__badge--success">
                                    {{ $row['amount'] }}
                                </span>
                            </td>
                            <td class="therapist-details__col-vnotes">
                                <span
                                    class="plan-details-page__cell-text"
                                    @if ($row['note']['title'] !== '') title="{{ $row['note']['title'] }}" @endif
                                >{{ $row['note']['text'] }}</span>
                            </td>
                            <td class="therapist-details__col-vcreated">
                                <span class="plan-details-page__cell-datetime">{{ $row['created_at'] }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($quotaLimitPaginator !== null && $quotaLimitPaginator->hasPages())
            <div class="plan-details-page__pagination">
                {{ $quotaLimitPaginator->links() }}
            </div>
        @endif
    @endif
</div>
