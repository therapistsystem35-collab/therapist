<div class="therapist-details__validity-table-block">
    @if (count($validityRows) === 0)
        <x-ui.empty-state
            title="No day extensions yet"
            description="No manual day extensions have been added for this therapist yet."
            icon="calendar-days"
            size="compact"
        />
    @else
        <div class="plan-details-page__table-wrap">
            <table class="plan-details-page__table therapist-details__validity-table">
                <thead>
                    <tr>
                        <th class="therapist-details__col-vdays">Days added</th>
                        <th class="therapist-details__col-vnotes">Notes</th>
                        <th class="therapist-details__col-vcreated">Created</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($validityRows as $row)
                        <tr wire:key="therapist-validity-day-{{ $row['id'] }}">
                            <td class="therapist-details__col-vdays">
                                <span class="admin-dashboard__badge admin-dashboard__badge--success">
                                    +{{ $row['days'] }}
                                </span>
                            </td>
                            <td class="therapist-details__col-vnotes">
                                <span
                                    class="plan-details-page__cell-text"
                                    @if ($row['notes']['title'] !== '') title="{{ $row['notes']['title'] }}" @endif
                                >{{ $row['notes']['text'] }}</span>
                            </td>
                            <td class="therapist-details__col-vcreated">
                                <span class="plan-details-page__cell-datetime">{{ $row['created_at'] }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($validityPaginator !== null && $validityPaginator->hasPages())
            <div class="plan-details-page__pagination">
                {{ $validityPaginator->links() }}
            </div>
        @endif
    @endif
</div>
