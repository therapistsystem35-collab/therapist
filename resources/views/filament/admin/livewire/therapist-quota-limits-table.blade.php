<div class="therapist-details__validity-table-block">
    @if (count($quotaLimitRows) === 0)
        <x-ui.empty-state
            title="No quota increases yet"
            description="No manual quota increases have been recorded for this therapist yet."
            icon="chart-bar"
            size="compact"
        />
    @else
        <div class="plan-details-page__table-wrap">
            <table class="plan-details-page__table therapist-details__validity-table therapist-details__quota-table">
                <thead>
                    <tr>
                        <th class="therapist-details__col-vtype">Type</th>
                        <th class="therapist-details__col-vdays">Amount</th>
                        <th class="therapist-details__col-vnotes">Note</th>
                        <th class="therapist-details__col-vcreated">Created</th>
                        <th class="therapist-details__col-vactions">Actions</th>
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
                            <td class="therapist-details__col-vactions">
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--danger-outline"
                                    x-on:click="$dispatch('open-remove-quota-limit-modal', {
                                        id: {{ (int) $row['id'] }},
                                        label: @js($row['type_label'].' '.$row['amount'])
                                    })"
                                >
                                    <span class="pcd-btn__label">Remove</span>
                                </button>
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
