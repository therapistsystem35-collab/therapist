<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/errors.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    <script>window.adminSystemErrorsPayload = {!! json_encode($errorsById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!};</script>

    <div class="admin-page-shell">
        <div class="admin-page-shell__card errors-page">
            <header class="errors-page__header">
                <div>
                    <h1 class="errors-page__title">Errors</h1>
                    <p class="errors-page__subtitle">
                        Uncaught exceptions persisted for review. Stack traces stay in this admin area only; use filters and pagination to triage.
                    </p>
                </div>
            </header>

            <section class="errors-page__insights" aria-label="Error summaries">
                <div class="errors-page__insights-grid">
                    @foreach ($insights as $card)
                        <article class="errors-page__summary-card">
                            <p class="errors-page__summary-label">{{ $card['label'] }}</p>
                            <p class="errors-page__summary-value">{{ $card['value'] }}</p>
                            <p class="errors-page__summary-meta">{{ $card['meta'] }}</p>
                        </article>
                    @endforeach
                </div>
            </section>

            <section
                class="errors-page__table-section"
                aria-label="System errors table"
                x-data="{
                    query: '',
                    userFilter: 'all',
                    visibleCount: {{ count($errorRows) }},
                    totalOnPage: {{ count($errorRows) }},
                    selected: {},
                    selectedCount: 0,
                    visibleSelectedCount: 0,
                    visibleAllSelected: false,
                    rowsById: window.adminSystemErrorsPayload || {},
                    viewOpen: false,
                    viewingError: null,
                    deleteOpen: false,
                    deleteMode: 'single',
                    pendingId: null,
                    pendingPreview: '',
                    pendingIds: [],
                    deleting: false,
                    refreshSelectionStats() {
                        let total = 0;
                        for (const k in this.selected) {
                            if (this.selected[k]) total++;
                        }
                        this.selectedCount = total;
                        const rows = this.$root.querySelectorAll('[data-error-row]');
                        let visibleSelected = 0;
                        let visibleTotal = 0;
                        rows.forEach(row => {
                            if (row.style.display === 'none') return;
                            visibleTotal++;
                            if (this.selected[row.dataset.id]) visibleSelected++;
                        });
                        this.visibleSelectedCount = visibleSelected;
                        this.visibleAllSelected = visibleTotal > 0 && visibleSelected === visibleTotal;
                    },
                    apply() {
                        const q = this.query.trim().toLowerCase();
                        const uf = this.userFilter;
                        const rows = this.$root.querySelectorAll('[data-error-row]');
                        let visible = 0;
                        rows.forEach(row => {
                            const hasUser = row.dataset.hasUser === '1';
                            const passesUser = uf === 'all'
                                || (uf === 'with' && hasUser)
                                || (uf === 'without' && !hasUser);
                            const passesQuery = q === '' || (row.dataset.search || '').includes(q);
                            const show = passesUser && passesQuery;
                            row.style.display = show ? '' : 'none';
                            if (show) visible++;
                        });
                        this.visibleCount = visible;
                        this.totalOnPage = rows.length;
                        this.refreshSelectionStats();
                    },
                    reset() {
                        this.query = '';
                        this.userFilter = 'all';
                    },
                    toggleRow(id) {
                        const key = String(id);
                        if (this.selected[key]) {
                            delete this.selected[key];
                        } else {
                            this.selected[key] = true;
                        }
                        this.refreshSelectionStats();
                    },
                    toggleAllVisible(event) {
                        const check = event.target.checked;
                        const rows = this.$root.querySelectorAll('[data-error-row]');
                        rows.forEach(row => {
                            if (row.style.display === 'none') return;
                            const id = row.dataset.id;
                            if (check) {
                                this.selected[id] = true;
                            } else {
                                delete this.selected[id];
                            }
                        });
                        this.refreshSelectionStats();
                    },
                    clearSelection() {
                        this.selected = {};
                        this.refreshSelectionStats();
                    },
                    openViewError(id) {
                        const row = this.rowsById[String(id)] || this.rowsById[id];
                        if (!row) return;
                        this.viewingError = row;
                        this.viewOpen = true;
                    },
                    closeViewErrorModal() {
                        this.viewOpen = false;
                        this.viewingError = null;
                    },
                    openDelete(payload) {
                        if (this.deleting) return;
                        this.deleteMode = 'single';
                        this.pendingId = payload.id;
                        this.pendingPreview = payload.preview ?? '';
                        this.pendingIds = [];
                        this.deleteOpen = true;
                    },
                    openBulkDelete() {
                        if (this.deleting || this.selectedCount === 0) return;
                        this.deleteMode = 'bulk';
                        this.pendingIds = Object.keys(this.selected)
                            .filter(k => this.selected[k])
                            .map(k => Number(k))
                            .filter(n => Number.isFinite(n) && n > 0);
                        this.pendingId = null;
                        this.pendingPreview = '';
                        this.deleteOpen = this.pendingIds.length > 0;
                    },
                    cancelDelete() {
                        if (this.deleting) return;
                        this.deleteOpen = false;
                        this.pendingId = null;
                        this.pendingPreview = '';
                        this.pendingIds = [];
                    },
                    async confirmDelete() {
                        if (this.deleting) return;
                        if (this.deleteMode === 'single' && this.pendingId === null) return;
                        if (this.deleteMode === 'bulk' && this.pendingIds.length === 0) return;
                        this.deleting = true;
                        try {
                            if (this.deleteMode === 'single') {
                                await $wire.deleteSystemError(this.pendingId);
                                delete this.selected[String(this.pendingId)];
                            } else {
                                const ids = [...this.pendingIds];
                                await $wire.deleteSystemErrors(ids);
                                ids.forEach(id => { delete this.selected[String(id)]; });
                            }
                        } finally {
                            this.deleting = false;
                            this.deleteOpen = false;
                            this.pendingId = null;
                            this.pendingPreview = '';
                            this.pendingIds = [];
                            this.$nextTick(() => this.apply());
                        }
                    },
                }"
                x-init="
                    apply();
                    $watch('query', () => apply());
                    $watch('userFilter', () => apply());
                    const onMorph = () => {
                        rowsById = window.adminSystemErrorsPayload || {};
                        $nextTick(() => apply());
                    };
                    document.addEventListener('livewire:morph.updated', onMorph);
                    document.addEventListener('livewire:navigated', onMorph);
                "
                x-effect="document.body.style.overflow = (deleteOpen || viewOpen) ? 'hidden' : ''"
            >
                <div class="errors-page__filters" role="search">
                    <label class="errors-page__filter-field errors-page__filter-field--grow">
                        <span class="errors-page__filter-label">Search this page</span>
                        <input
                            type="search"
                            class="errors-page__filter-input"
                            placeholder="URL, user, or message…"
                            x-model.debounce.150ms="query"
                            autocomplete="off"
                        >
                    </label>

                    <label class="errors-page__filter-field">
                        <span class="errors-page__filter-label">User</span>
                        <select class="errors-page__filter-select" x-model="userFilter">
                            <option value="all">All</option>
                            <option value="with">With user</option>
                            <option value="without">Without user</option>
                        </select>
                    </label>

                    <button
                        type="button"
                        class="errors-page__filter-reset"
                        x-on:click="reset()"
                        x-show="query !== '' || userFilter !== 'all'"
                        x-cloak
                    >
                        Clear filters
                    </button>
                </div>

                <div
                    class="errors-page__bulk-bar"
                    x-show="selectedCount > 0"
                    x-cloak
                    x-transition.opacity.duration.100ms
                >
                    <p class="errors-page__bulk-bar-status">
                        <span x-text="selectedCount"></span>
                        <span>selected on this page</span>
                    </p>
                    <div class="errors-page__bulk-bar-actions">
                        <button
                            type="button"
                            class="errors-page__bulk-bar-clear"
                            x-on:click="clearSelection()"
                            x-bind:disabled="deleting"
                        >
                            Clear
                        </button>
                        <button
                            type="button"
                            class="errors-page__bulk-bar-delete"
                            x-on:click="openBulkDelete()"
                            x-bind:disabled="deleting"
                        >
                            <svg class="errors-page__bulk-bar-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                            </svg>
                            <span>Delete selected</span>
                            <span class="errors-page__bulk-bar-count" x-text="selectedCount"></span>
                        </button>
                    </div>
                </div>

                @if ($errorsPaginator->total() > 0)
                    <p class="errors-page__filter-hint">
                        <span>
                            Showing <span x-text="visibleCount"></span> of <span x-text="totalOnPage"></span>
                            on this page
                        </span>
                        <span class="errors-page__filter-hint-sep">·</span>
                        <span>
                            Page {{ $errorsPaginator->currentPage() }} of {{ $errorsPaginator->lastPage() }}
                            ({{ number_format($errorsPaginator->total()) }} total, capped at
                            {{ number_format(\App\Filament\Admin\Pages\SystemErrors::ERRORS_PER_PAGE * \App\Filament\Admin\Pages\SystemErrors::ERRORS_MAX_PAGES) }})
                        </span>
                    </p>
                @endif

                <div class="errors-page__table-wrap tl-loading-table-anchor">
                    <x-loading.table-overlay target="gotoPage" />

                    <table class="errors-page__table">
                        <thead>
                            <tr>
                                <th class="errors-page__th errors-page__th--checkbox" scope="col">
                                    <input
                                        type="checkbox"
                                        class="errors-page__checkbox"
                                        aria-label="Select all visible rows"
                                        x-bind:checked="visibleAllSelected"
                                        x-bind:indeterminate="visibleSelectedCount > 0 && !visibleAllSelected"
                                        x-on:change="toggleAllVisible($event)"
                                    >
                                </th>
                                <th class="errors-page__th errors-page__th--narrow">Date/Time</th>
                                <th class="errors-page__th">URL</th>
                                <th class="errors-page__th errors-page__th--user">User</th>
                                <th class="errors-page__th">Message</th>
                                <th class="errors-page__th errors-page__th--actions" scope="col"><span class="errors-page__sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($errorsPaginator->total() === 0)
                                <tr>
                                    <td colspan="6" class="errors-page__empty-cell">No system errors recorded yet.</td>
                                </tr>
                            @else
                                @foreach ($errorRows as $row)
                                    <tr
                                        wire:key="system-error-row-{{ $row['id'] }}"
                                        data-error-row
                                        data-id="{{ (int) $row['id'] }}"
                                        data-search="{{ $row['search_haystack'] }}"
                                        data-has-user="{{ $row['has_user'] ? '1' : '0' }}"
                                        x-bind:class="selected[{{ (int) $row['id'] }}] ? 'errors-page__row--selected' : ''"
                                    >
                                        <td class="errors-page__cell errors-page__cell--checkbox">
                                            <input
                                                type="checkbox"
                                                class="errors-page__checkbox"
                                                aria-label="Select error log {{ $row['id'] }}"
                                                x-bind:checked="!!selected[{{ (int) $row['id'] }}]"
                                                x-on:change="toggleRow({{ (int) $row['id'] }})"
                                            >
                                        </td>
                                        <td class="errors-page__cell errors-page__datetime" title="{{ $row['datetime_full'] }}">
                                            <span class="errors-page__ellipsis">{{ $row['datetime'] }}</span>
                                        </td>
                                        <td class="errors-page__cell errors-page__cell--ellipsis">
                                            @if (($row['url'] ?? null) !== null)
                                                <span class="errors-page__ellipsis" title="{{ $row['url'] }}">{{ $row['url'] }}</span>
                                            @else
                                                <span class="errors-page__muted">—</span>
                                            @endif
                                        </td>
                                        <td class="errors-page__cell errors-page__cell--ellipsis">
                                            @if (($row['user'] ?? null) !== null)
                                                <span class="errors-page__ellipsis" title="{{ $row['user'] }}">{{ $row['user'] }}</span>
                                            @else
                                                <span class="errors-page__muted">—</span>
                                            @endif
                                        </td>
                                        <td class="errors-page__cell errors-page__cell--ellipsis">
                                            <span class="errors-page__ellipsis" title="{{ $row['message_preview'] }}">{{ $row['message_preview'] }}</span>
                                        </td>
                                        <td class="errors-page__cell errors-page__cell--actions">
                                            <div class="errors-page__row-actions">
                                                <button
                                                    type="button"
                                                    class="errors-page__view-btn"
                                                    title="View error details"
                                                    aria-label="View error details"
                                                    x-on:click.stop.prevent="openViewError({{ (int) $row['id'] }})"
                                                >
                                                    <svg class="errors-page__view-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a5.969 5.969 0 0 1-.474-.065 4.48 4.48 0 0 0 .978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z" />
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    class="errors-page__delete-btn"
                                                    title="Delete this error log"
                                                    aria-label="Delete error log"
                                                    x-on:click.stop.prevent="openDelete({ id: {{ (int) $row['id'] }}, preview: @js($row['message_preview']) })"
                                                >
                                                    <svg class="errors-page__delete-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                                <tr
                                    class="errors-page__no-match-row"
                                    x-show="visibleCount === 0 && totalOnPage > 0"
                                    x-cloak
                                >
                                    <td colspan="6" class="errors-page__empty-cell">No errors on this page match the current filters.</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>

                @if ($errorsPaginator->hasPages())
                    <div class="errors-page__pagination">
                        {{ $errorsPaginator->links() }}
                    </div>
                @endif

                <div
                    class="errors-page__modal-root"
                    x-show="deleteOpen"
                    x-cloak
                    x-on:keydown.escape.window="!deleting && deleteOpen && cancelDelete()"
                    role="presentation"
                >
                    <div
                        class="errors-page__modal-backdrop"
                        x-transition.opacity.duration.100ms
                        x-on:click="!deleting && cancelDelete()"
                        aria-hidden="true"
                    ></div>
                    <div
                        class="errors-page__modal-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="errors-delete-title"
                        x-transition.opacity.duration.100ms
                        x-on:click.stop
                    >
                        <div class="errors-page__modal-panel">
                            <h2 id="errors-delete-title" class="errors-page__modal-title">
                                <span x-show="deleteMode === 'single'">Delete error log?</span>
                                <span x-show="deleteMode === 'bulk'" x-cloak>
                                    Delete <span x-text="pendingIds.length"></span>
                                    <span x-text="pendingIds.length === 1 ? 'error log' : 'error logs'"></span>?
                                </span>
                            </h2>
                            <p class="errors-page__modal-body">
                                <span x-show="deleteMode === 'single'">This removes the stored exception row permanently.</span>
                                <span x-show="deleteMode === 'bulk'" x-cloak>This permanently removes the selected exception rows. This cannot be undone.</span>
                            </p>
                            <p class="errors-page__modal-preview-wrap" x-show="deleteMode === 'single' && pendingPreview" x-cloak>
                                <span class="errors-page__modal-preview" x-text="pendingPreview"></span>
                            </p>
                            <div class="errors-page__modal-actions">
                                <button
                                    type="button"
                                    class="errors-page__modal-btn errors-page__modal-btn--ghost"
                                    x-on:click="cancelDelete()"
                                    x-bind:disabled="deleting"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    class="errors-page__modal-btn errors-page__modal-btn--danger"
                                    x-on:click="confirmDelete()"
                                    x-bind:disabled="deleting"
                                >
                                    <span x-show="!deleting">
                                        <span x-show="deleteMode === 'single'">Delete</span>
                                        <span x-show="deleteMode === 'bulk'" x-cloak>
                                            Delete <span x-text="pendingIds.length"></span>
                                        </span>
                                    </span>
                                    <span class="errors-page__modal-loading" x-show="deleting" x-cloak>
                                        <svg class="errors-page__spinner" viewBox="0 0 24 24" aria-hidden="true">
                                            <circle cx="12" cy="12" r="10" fill="none" stroke="rgba(255,255,255,0.35)" stroke-width="3"/>
                                            <path fill="none" stroke="#ffffff" stroke-width="3" stroke-linecap="round" d="M12 2a10 10 0 0 1 10 10"/>
                                        </svg>
                                        Deleting…
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div wire:ignore>
                    @include('filament.admin.pages.partials.view-system-error-modal')
                </div>
            </section>
        </div>
    </div>
</x-filament::page>
