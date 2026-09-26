<div
    class="physio-subscription-history__table-block"
    x-data="{
        validityNoteModalOpen: false,
        validityNoteText: '',
        openValidityNoteModal(note) {
            this.validityNoteText = note;
            this.validityNoteModalOpen = true;
        },
        closeValidityNoteModal() {
            this.validityNoteModalOpen = false;
            this.validityNoteText = '';
        },
    }"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('subscription-history', validityNoteModalOpen)"
>
    <div class="physio-subscription-history__filters" role="search">
        <label class="physio-subscription-history__filter-field">
            <span class="physio-subscription-history__filter-label">Show</span>
            <select class="physio-subscription-history__filter-input" wire:model.live="subscriptionRecordTypeFilter">
                <option value="all">All records</option>
                <option value="subscriptions">Subscriptions only</option>
                <option value="validity_days">Validity days only</option>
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
        <div class="physio-subscription-history__filter-field physio-subscription-history__filter-field--actions">
            <span class="physio-subscription-history__filter-label physio-subscription-history__filter-label--spacer" aria-hidden="true">&nbsp;</span>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                wire:click="clearFilters"
            >
                <span class="pcd-btn__label">Clear filters</span>
            </button>
        </div>
    </div>

    @if (count($subscriptionRows) === 0)
        @if ($historyTotalForTherapist === 0)
            <x-ui.empty-state
                title="No subscription history yet"
                description="Your plan changes and renewals will appear here."
                icon="rectangle-stack"
            />
        @else
            <x-ui.empty-state
                title="No records match"
                description="Try adjusting or clearing your filters."
                icon="magnifying-glass"
            />
        @endif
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
                        <th class="physio-subscription-history__col-actions">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($subscriptionRows as $row)
                        <tr wire:key="physio-history-{{ $row['record_type'] }}-{{ $row['id'] }}">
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
                                        'info' => 'info',
                                        'gray' => 'gray',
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
                            <td class="physio-subscription-history__col-actions">
                                @if (($row['record_type'] ?? '') === 'validity_days' && ($row['has_notes'] ?? false))
                                    <button
                                        type="button"
                                        class="physio-subscription-history__note-btn"
                                        aria-label="View validity days note"
                                        x-on:click="openValidityNoteModal(@js($row['notes_full']))"
                                    >
                                        <x-heroicon-o-chat-bubble-left-ellipsis class="physio-subscription-history__note-icon" />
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
                <x-ui.pagination-numbered
                    :total="$subscriptionsPaginator->total()"
                    :per-page="$subscriptionsPaginator->perPage()"
                    :current-page="$subscriptionsPaginator->currentPage()"
                    :last-page="$subscriptionsPaginator->lastPage()"
                    on-page="gotoPage"
                    label="records"
                />
            </div>
        @endif
    @endif

    <x-confirm-modal
        title="Validity days note"
        subtitle="Details for this extension."
        alpine-show="validityNoteModalOpen"
        alpine-close-method="closeValidityNoteModal()"
        dialog-id="physio-validity-note"
    >
        <div class="physio-subscription-history__note-body">
            <p class="physio-subscription-history__note-text" x-text="validityNoteText"></p>
        </div>
        <x-slot name="footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="closeValidityNoteModal()"
            >
                Close
            </button>
        </x-slot>
    </x-confirm-modal>
</div>
