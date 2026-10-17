<div
    class="physio-subscription-history__table-block"
    x-data="{
        validityNoteModalOpen: false,
        validityNoteText: '',
        openValidityNoteModal(note) { this.validityNoteText = note; this.validityNoteModalOpen = true; },
        closeValidityNoteModal() { this.validityNoteModalOpen = false; this.validityNoteText = ''; },
    }"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('subscription-history', validityNoteModalOpen)"
>
    @if ($historyTotalForTherapist >= 10)
        <div class="physio-subscription-history__filters" role="search" aria-label="Filter subscription history">
            <label class="physio-subscription-history__filter-field">
                <span class="physio-subscription-history__filter-label">Show</span>
                <select class="physio-subscription-history__filter-input" wire:model.live="subscriptionRecordTypeFilter">
                    <option value="all">All records</option>
                    <option value="subscriptions">Subscriptions only</option>
                    <option value="validity_days">Bonus days only</option>
                </select>
            </label>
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
            <button type="button" class="physio-subscription-history__clear-btn" wire:click="clearFilters" wire:loading.attr="disabled" wire:target="subscriptionRecordTypeFilter,subscriptionOrderFilter,subscriptionDateFilter,clearFilters">Clear filters</button>
        </div>
    @endif

    <div class="physio-subscription-history__loading" wire:loading.flex wire:target="subscriptionRecordTypeFilter,subscriptionOrderFilter,subscriptionDateFilter,clearFilters,gotoPage" role="status">
        <span class="physio-subscription-history__spinner" aria-hidden="true"></span>
        <span>Updating history…</span>
    </div>

    <div wire:loading.class="physio-subscription-history__content--loading" wire:target="subscriptionRecordTypeFilter,subscriptionOrderFilter,subscriptionDateFilter,clearFilters,gotoPage">
        @if (count($subscriptionRows) === 0)
            @if ($historyTotalForTherapist === 0)
                <x-ui.empty-state title="No subscription history yet" description="Your plan changes, renewals, and bonus days will appear here." icon="rectangle-stack" />
            @else
                <x-ui.empty-state title="No records match" description="Try adjusting or clearing your filters." icon="magnifying-glass" />
            @endif
        @else
            <div class="physio-subscription-history__table-wrap">
                <table class="physio-subscription-history__table">
                    <thead>
                        <tr>
                            <th>Plan</th>
                            <th>Duration</th>
                            <th>Total price</th>
                            <th>Discount</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subscriptionRows as $row)
                            @php
                                $statusVariant = match ($row['status_variant']) {
                                    'success' => 'success',
                                    'info' => 'info',
                                    'gray' => 'gray',
                                    default => 'danger',
                                };
                                $isBonus = ($row['record_type'] ?? '') === 'validity_days';
                                $createdAt = $row['created_at'] !== '—'
                                    ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d H:i', str_replace("\u{00a0}", ' ', $row['created_at']))
                                    : null;
                            @endphp
                            <tr wire:key="physio-history-{{ $row['record_type'] }}-{{ $row['id'] }}">
                                <td data-label="Plan"><span class="physio-subscription-history__cell-text" @if ($row['plan_name']['title'] !== '') title="{{ $row['plan_name']['title'] }}" @endif>{{ $isBonus ? 'Bonus days' : $row['plan_name']['text'] }}</span></td>
                                <td data-label="Duration"><span class="physio-subscription-history__cell-text">{{ $row['duration'] }}</span></td>
                                <td data-label="Total price"><span class="physio-subscription-history__cell-text">{{ $row['total_price'] }}</span></td>
                                <td data-label="Discount"><span class="physio-subscription-history__cell-text" @if ($row['discount']['title'] !== '') title="{{ $row['discount']['title'] }}" @endif>{{ $row['discount']['text'] }}</span></td>
                                <td data-label="Status"><span class="physio-subscription-history__badge physio-subscription-history__badge--{{ $statusVariant }}">{{ $row['status_label'] }}</span></td>
                                <td data-label="Date">
                                    @if ($createdAt !== null)
                                        <span class="physio-subscription-history__date">{{ $createdAt->format('M j, Y') }}</span>
                                        <span class="physio-subscription-history__time">{{ $createdAt->format('g:i A') }}</span>
                                    @else
                                        <span>—</span>
                                    @endif
                                </td>
                                <td data-label="Actions" class="physio-subscription-history__actions">
                                    @if ($isBonus && ($row['has_notes'] ?? false))
                                        <button type="button" class="physio-subscription-history__note-btn" aria-label="View bonus days note" x-on:click="openValidityNoteModal(@js($row['notes_full']))">
                                            <x-heroicon-o-chat-bubble-left-ellipsis aria-hidden="true" />
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($subscriptionsPaginator !== null && $subscriptionsPaginator->hasPages())
                <div class="physio-subscription-history__pagination">
                    <x-ui.pagination-numbered :total="$subscriptionsPaginator->total()" :per-page="$subscriptionsPaginator->perPage()" :current-page="$subscriptionsPaginator->currentPage()" :last-page="$subscriptionsPaginator->lastPage()" on-page="gotoPage" label="records" />
                </div>
            @endif
        @endif
    </div>

    <x-confirm-modal title="Bonus days note" subtitle="Details for these bonus days." alpine-show="validityNoteModalOpen" alpine-close-method="closeValidityNoteModal()" dialog-id="physio-validity-note">
        <p class="physio-subscription-history__note-text" x-text="validityNoteText"></p>
        <x-slot name="footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeValidityNoteModal()">Close</button>
        </x-slot>
    </x-confirm-modal>
</div>
