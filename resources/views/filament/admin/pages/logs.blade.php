@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $logsPaginator */
    /** @var list<array<string, mixed>> $logRows */
    /** @var list<array{value: string, label: string}> $actionFilterOptions */
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/logs.css') }}" rel="stylesheet">

    <div
        class="admin-page-shell"
        x-data="{
            open: false,
            log: {},
            deleteOpen: false,
            deleting: false,
            deleteMode: 'single',
            pendingId: null,
            pendingPreview: '',
            pendingIds: [],
            selected: {},
            selectedCount: 0,
            allSelected: false,
            query: '',
            roleFilter: '',
            actionFilter: '',
            datePreset: 'all',
            dateFrom: '',
            dateTo: '',
            visibleCount: 0,
            totalOnPage: 0,
            hasActiveFilters() {
                return this.query.trim() !== ''
                    || this.roleFilter !== ''
                    || this.actionFilter !== ''
                    || this.datePreset !== 'all'
                    || this.dateFrom !== ''
                    || this.dateTo !== '';
            },
            computeDateBounds() {
                const nowSec = Math.floor(Date.now() / 1000);
                let from = null;
                let to = null;
                switch (this.datePreset) {
                    case '24h': from = nowSec - 24 * 3600; break;
                    case '7d': from = nowSec - 7 * 86400; break;
                    case '30d': from = nowSec - 30 * 86400; break;
                    case 'custom': {
                        if (this.dateFrom) {
                            const d = new Date(this.dateFrom + 'T00:00:00');
                            if (!isNaN(d.getTime())) from = Math.floor(d.getTime() / 1000);
                        }
                        if (this.dateTo) {
                            const d = new Date(this.dateTo + 'T23:59:59');
                            if (!isNaN(d.getTime())) to = Math.floor(d.getTime() / 1000);
                        }
                        break;
                    }
                    default: break;
                }
                return { from, to };
            },
            apply() {
                const q = this.query.trim().toLowerCase();
                const role = this.roleFilter;
                const action = this.actionFilter;
                const { from, to } = this.computeDateBounds();
                const rows = this.$root.querySelectorAll('[data-log-row]');
                let visible = 0;
                rows.forEach(row => {
                    const passesQuery = q === '' || (row.dataset.search || '').includes(q);
                    const passesRole = role === '' || row.dataset.role === role;
                    const passesAction = action === '' || row.dataset.actionKey === action;
                    const ts = Number(row.dataset.timestamp || 0);
                    const passesFrom = from === null || ts >= from;
                    const passesTo = to === null || ts <= to;
                    const show = passesQuery && passesRole && passesAction && passesFrom && passesTo;
                    row.style.display = show ? '' : 'none';
                    if (show) visible++;
                });
                this.visibleCount = visible;
                this.totalOnPage = rows.length;
                this.refreshSelectionStats();
            },
            resetFilters() {
                this.query = '';
                this.roleFilter = '';
                this.actionFilter = '';
                this.datePreset = 'all';
                this.dateFrom = '';
                this.dateTo = '';
            },
            refreshSelectionStats() {
                let total = 0;
                for (const k in this.selected) {
                    if (this.selected[k]) total++;
                }
                this.selectedCount = total;
                const rows = this.$root.querySelectorAll('[data-log-row]');
                let rowCount = 0;
                let selectedRows = 0;
                rows.forEach(row => {
                    if (row.style.display === 'none') return;
                    rowCount++;
                    if (this.selected[row.dataset.id]) selectedRows++;
                });
                this.allSelected = rowCount > 0 && selectedRows === rowCount;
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
            toggleAll(event) {
                const check = event.target.checked;
                const rows = this.$root.querySelectorAll('[data-log-row]');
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
            show(row) {
                this.log = row;
                this.open = true;
                document.body.classList.add('logs-page__modal-open');
            },
            close() {
                this.open = false;
                document.body.classList.remove('logs-page__modal-open');
            },
            openDelete(payload) {
                if (this.deleting) return;
                this.deleteMode = 'single';
                this.pendingId = payload.id;
                this.pendingPreview = payload.preview ?? '';
                this.pendingIds = [];
                this.deleteOpen = true;
                document.body.classList.add('logs-page__modal-open');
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
                if (this.deleteOpen) {
                    document.body.classList.add('logs-page__modal-open');
                }
            },
            cancelDelete() {
                if (this.deleting) return;
                this.deleteOpen = false;
                this.pendingId = null;
                this.pendingPreview = '';
                this.pendingIds = [];
                if (! this.open) {
                    document.body.classList.remove('logs-page__modal-open');
                }
            },
            async confirmDelete() {
                if (this.deleting) return;
                if (this.deleteMode === 'single' && this.pendingId === null) return;
                if (this.deleteMode === 'bulk' && this.pendingIds.length === 0) return;
                this.deleting = true;
                try {
                    if (this.deleteMode === 'single') {
                        await $wire.deleteAuditLog(this.pendingId);
                        delete this.selected[String(this.pendingId)];
                    } else {
                        const ids = [...this.pendingIds];
                        await $wire.deleteAuditLogs(ids);
                        ids.forEach(id => { delete this.selected[String(id)]; });
                    }
                } finally {
                    this.deleting = false;
                    this.deleteOpen = false;
                    this.pendingId = null;
                    this.pendingPreview = '';
                    this.pendingIds = [];
                    if (! this.open) {
                        document.body.classList.remove('logs-page__modal-open');
                    }
                    this.$nextTick(() => this.refreshSelectionStats());
                }
            },
            badgeClass(badge) {
                return 'admin-dashboard__badge admin-dashboard__badge--' + (badge || 'neutral');
            },
            fallback(value) {
                return (value === null || value === undefined || value === '') ? '—' : value;
            },
        }"
        x-init="
            apply();
            $watch('query', () => apply());
            $watch('roleFilter', () => apply());
            $watch('actionFilter', () => apply());
            $watch('datePreset', () => apply());
            $watch('dateFrom', () => apply());
            $watch('dateTo', () => apply());
            const onMorph = () => $nextTick(() => apply());
            document.addEventListener('livewire:morph.updated', onMorph);
            document.addEventListener('livewire:navigated', onMorph);
        "
        @keydown.escape.window="if (deleteOpen) { !deleting && cancelDelete() } else { close() }"
    >
        <div class="admin-page-shell__card logs-page">
            <section class="logs-page__filters" aria-label="Log filters">
                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-search">Search</label>
                    <input
                        id="log-search"
                        type="search"
                        class="logs-page__input"
                        placeholder="Search user, action, or target..."
                        x-model.debounce.150ms="query"
                        autocomplete="off"
                    />
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-user-type">Filter by user type</label>
                    <select id="log-user-type" class="logs-page__select" x-model="roleFilter">
                        <option value="">All users</option>
                        <option value="Admin">Admin</option>
                        <option value="Therapist">Therapist</option>
                        <option value="Patient">Patient</option>
                        <option value="System">System</option>
                    </select>
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-action-type">Filter by action type</label>
                    <select id="log-action-type" class="logs-page__select" x-model="actionFilter">
                        <option value="">All actions</option>
                        @foreach ($actionFilterOptions as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-date">Filter by date</label>
                    <select id="log-date" class="logs-page__select" x-model="datePreset">
                        <option value="all">All time</option>
                        <option value="24h">Last 24 hours</option>
                        <option value="7d">Last 7 days</option>
                        <option value="30d">Last 30 days</option>
                        <option value="custom">Custom range</option>
                    </select>
                </div>

                <div class="logs-page__filter logs-page__filter--custom-dates" x-show="datePreset === 'custom'" x-cloak>
                    <label class="logs-page__label" for="log-date-from">From</label>
                    <input
                        id="log-date-from"
                        type="date"
                        class="logs-page__input logs-page__input--date"
                        x-model="dateFrom"
                    />
                </div>

                <div class="logs-page__filter logs-page__filter--custom-dates" x-show="datePreset === 'custom'" x-cloak>
                    <label class="logs-page__label" for="log-date-to">To</label>
                    <input
                        id="log-date-to"
                        type="date"
                        class="logs-page__input logs-page__input--date"
                        x-model="dateTo"
                    />
                </div>

                <div class="logs-page__filter logs-page__filter--reset" x-show="hasActiveFilters()" x-cloak>
                    <button
                        type="button"
                        class="logs-page__filter-reset"
                        x-on:click="resetFilters()"
                    >
                        Clear filters
                    </button>
                </div>
            </section>

            <section class="logs-page__insights" aria-label="Audit summaries">
                <div class="logs-page__insights-grid">
                    @foreach ($insights as $card)
                        <article class="logs-page__summary-card">
                            <p class="logs-page__summary-label">{{ $card['label'] }}</p>
                            <p class="logs-page__summary-value">{{ $card['value'] }}</p>
                            <p class="logs-page__summary-meta">{{ $card['meta'] }}</p>
                        </article>
                    @endforeach
                </div>
            </section>

            <section class="logs-page__table-section" aria-label="Audit log table">
                <div
                    class="logs-page__bulk-bar"
                    x-show="selectedCount > 0"
                    x-cloak
                    x-transition.opacity.duration.100ms
                >
                    <p class="logs-page__bulk-bar-status">
                        <span x-text="selectedCount"></span>
                        <span>selected</span>
                    </p>
                    <div class="logs-page__bulk-bar-actions">
                        <button
                            type="button"
                            class="logs-page__bulk-bar-clear"
                            x-on:click="clearSelection()"
                            x-bind:disabled="deleting"
                        >
                            Clear
                        </button>
                        <button
                            type="button"
                            class="logs-page__bulk-bar-delete"
                            x-on:click="openBulkDelete()"
                            x-bind:disabled="deleting"
                        >
                            <svg class="logs-page__bulk-bar-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                            </svg>
                            <span>Delete selected</span>
                            <span class="logs-page__bulk-bar-count" x-text="selectedCount"></span>
                        </button>
                    </div>
                </div>

                @if ($logsPaginator->total() > 0)
                    <p class="logs-page__filter-hint">
                        <span x-show="!hasActiveFilters()">
                            Showing {{ $logsPaginator->firstItem() }}–{{ $logsPaginator->lastItem() }}
                            of {{ number_format($logsPaginator->total()) }}
                        </span>
                        <span x-show="hasActiveFilters()" x-cloak>
                            Showing <span x-text="visibleCount"></span>
                            of <span x-text="totalOnPage"></span>
                            on this page (filtered)
                        </span>
                        @if ($logsPaginator->hasPages())
                            <span class="logs-page__filter-hint-sep">·</span>
                            <span>Page {{ $logsPaginator->currentPage() }} of {{ $logsPaginator->lastPage() }}</span>
                        @endif
                    </p>
                @endif

                <div class="logs-page__table-wrap tl-loading-table-anchor">
                    <x-loading.table-overlay target="gotoPage" />

                    <table class="logs-page__table">
                        <thead>
                            <tr>
                                <th class="logs-page__th logs-page__th--checkbox" scope="col">
                                    <input
                                        type="checkbox"
                                        class="logs-page__checkbox"
                                        aria-label="Select all rows on this page"
                                        x-bind:checked="allSelected"
                                        x-bind:indeterminate="selectedCount > 0 && !allSelected"
                                        x-on:change="toggleAll($event)"
                                    >
                                </th>
                                <th class="logs-page__th logs-page__th--narrow">Date/Time</th>
                                <th class="logs-page__th">User</th>
                                <th class="logs-page__th logs-page__th--narrow">Role</th>
                                <th class="logs-page__th">Action</th>
                                <th class="logs-page__th">Target</th>
                                <th class="logs-page__th logs-page__th--status">Status</th>
                                <th class="logs-page__th logs-page__th--action"><span class="logs-page__sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($logsPaginator->total() === 0)
                                <tr>
                                    <td colspan="8" class="logs-page__empty-cell">No audit records yet.</td>
                                </tr>
                            @else
                                @foreach ($logRows as $row)
                                    @php
                                        $search = strtolower(trim(implode(' ', array_filter([
                                            (string) ($row['user'] ?? ''),
                                            (string) ($row['role'] ?? ''),
                                            (string) ($row['action'] ?? ''),
                                            (string) ($row['action_key'] ?? ''),
                                            (string) ($row['target'] ?? ''),
                                            (string) ($row['datetime'] ?? ''),
                                        ]))));
                                    @endphp
                                    <tr
                                        wire:key="audit-log-row-{{ $row['id'] }}"
                                        data-log-row
                                        data-id="{{ (int) $row['id'] }}"
                                        data-search="{{ $search }}"
                                        data-role="{{ $row['role'] }}"
                                        data-action-key="{{ $row['action_key'] }}"
                                        data-timestamp="{{ (int) $row['timestamp'] }}"
                                        x-bind:class="selected[{{ (int) $row['id'] }}] ? 'logs-page__row--selected' : ''"
                                    >
                                        <td class="logs-page__cell logs-page__cell--checkbox">
                                            <input
                                                type="checkbox"
                                                class="logs-page__checkbox"
                                                aria-label="Select audit log {{ $row['id'] }}"
                                                x-bind:checked="!!selected[{{ (int) $row['id'] }}]"
                                                x-on:change="toggleRow({{ (int) $row['id'] }})"
                                            >
                                        </td>
                                        <td class="logs-page__cell logs-page__cell--ellipsis logs-page__datetime">{{ $row['datetime'] }}</td>
                                        <td class="logs-page__cell logs-page__cell--ellipsis">
                                            <div class="logs-page__user logs-page__user--clip">
                                                <span class="logs-page__avatar" aria-hidden="true">
                                                    {{ strtoupper(mb_substr(explode('@', $row['user'] === '—' ? 'system@local' : $row['user'])[0], 0, 2)) }}
                                                </span>
                                                <div class="logs-page__user-meta">
                                                    <p class="logs-page__user-name logs-page__ellipsis">{{ $row['user'] }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="logs-page__cell logs-page__cell--ellipsis">{{ $row['role'] }}</td>
                                        <td class="logs-page__cell logs-page__cell--ellipsis"><span class="logs-page__ellipsis">{{ $row['action'] }}</span></td>
                                        <td class="logs-page__cell logs-page__cell--ellipsis">
                                            <span class="logs-page__target logs-page__ellipsis" title="{{ $row['target'] }}">{{ $row['target'] }}</span>
                                        </td>
                                        <td class="logs-page__cell logs-page__cell--status">
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $row['badge'] }}">
                                                {{ $row['status'] }}
                                            </span>
                                        </td>
                                        <td class="logs-page__cell logs-page__actions-cell">
                                            <div class="logs-page__actions">
                                                <button
                                                    type="button"
                                                    class="logs-page__icon-btn"
                                                    @click="show(@js($row))"
                                                    aria-label="View log details"
                                                    title="View log details"
                                                >
                                                    <svg class="logs-page__icon-btn-svg" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    class="logs-page__icon-btn logs-page__icon-btn--danger"
                                                    @click.stop.prevent="openDelete({ id: {{ (int) $row['id'] }}, preview: @js($row['action'].' · '.$row['target']) })"
                                                    aria-label="Delete log"
                                                    title="Delete log"
                                                >
                                                    <svg class="logs-page__icon-btn-svg" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                                <tr
                                    class="logs-page__no-match-row"
                                    x-show="visibleCount === 0 && totalOnPage > 0"
                                    x-cloak
                                >
                                    <td colspan="8" class="logs-page__empty-cell">No logs on this page match the current filters.</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>

                @if ($logsPaginator->hasPages())
                    <div class="logs-page__pagination">
                        {{ $logsPaginator->links() }}
                    </div>
                @endif
            </section>

            <div
                x-cloak
                x-show="open"
                class="logs-page__modal-root"
                role="presentation"
            >
                <div class="logs-page__modal-backdrop" @click="close()"></div>

                <div
                    class="logs-page__modal-panel"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="logs-detail-modal-title"
                    @click.stop
                >
                    <div class="logs-page__modal-dialog">
                        <header class="logs-page__modal-header">
                            <div>
                                <h2 id="logs-detail-modal-title" class="logs-page__modal-title">Audit log detail</h2>
                                <p class="logs-page__modal-sub" x-text="log.datetime_full ?? '—'"></p>
                            </div>
                            <button type="button" class="logs-page__modal-close" @click="close()" aria-label="Close">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" class="logs-page__modal-close-svg">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </header>

                        <div class="logs-page__modal-body">
                            <dl class="logs-page__detail-grid">
                                <div class="logs-page__detail-pair">
                                    <dt>User</dt>
                                    <dd x-text="fallback(log.user)"></dd>
                                </div>
                                <div class="logs-page__detail-pair">
                                    <dt>Role</dt>
                                    <dd x-text="fallback(log.role)"></dd>
                                </div>
                                <div class="logs-page__detail-pair">
                                    <dt>Action</dt>
                                    <dd x-text="fallback(log.action)"></dd>
                                </div>
                                <div class="logs-page__detail-pair">
                                    <dt>Action key</dt>
                                    <dd><code class="logs-page__code" x-text="fallback(log.action_key)"></code></dd>
                                </div>
                                <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                    <dt>Target</dt>
                                    <dd x-text="fallback(log.target)"></dd>
                                </div>
                                <div class="logs-page__detail-pair">
                                    <dt>Status</dt>
                                    <dd>
                                        <span :class="badgeClass(log.badge)" x-text="fallback(log.status)"></span>
                                    </dd>
                                </div>
                                <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                    <dt>Entity type</dt>
                                    <dd><code class="logs-page__code" x-text="fallback(log.entity_type)"></code></dd>
                                </div>
                                <div class="logs-page__detail-pair">
                                    <dt>Entity ID</dt>
                                    <dd x-text="fallback(log.entity_id)"></dd>
                                </div>
                                <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                    <dt>IP address</dt>
                                    <dd x-text="fallback(log.ip_address)"></dd>
                                </div>
                                <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                    <dt>User agent</dt>
                                    <dd class="logs-page__detail-break" x-text="fallback(log.user_agent)"></dd>
                                </div>
                            </dl>

                            <div class="logs-page__json-blocks">
                                <div class="logs-page__json-block">
                                    <h3 class="logs-page__json-title">Previous values</h3>
                                    <pre class="logs-page__json-pre" x-text="log.old_pretty ?? '—'"></pre>
                                </div>
                                <div class="logs-page__json-block">
                                    <h3 class="logs-page__json-title">New values</h3>
                                    <pre class="logs-page__json-pre" x-text="log.new_pretty ?? '—'"></pre>
                                </div>
                            </div>
                        </div>

                        <footer class="logs-page__modal-footer">
                            <button type="button" class="logs-page__modal-btn" @click="close()">Close</button>
                        </footer>
                    </div>
                </div>
            </div>

            <div
                x-cloak
                x-show="deleteOpen"
                class="logs-page__confirm-root"
                role="presentation"
            >
                <div
                    class="logs-page__confirm-backdrop"
                    @click="!deleting && cancelDelete()"
                    aria-hidden="true"
                ></div>

                <div
                    class="logs-page__confirm-dialog"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="logs-delete-title"
                    @click.stop
                >
                    <div class="logs-page__confirm-panel">
                        <h2 id="logs-delete-title" class="logs-page__confirm-title">
                            <span x-show="deleteMode === 'single'">Delete audit log?</span>
                            <span x-show="deleteMode === 'bulk'" x-cloak>
                                Delete <span x-text="pendingIds.length"></span>
                                <span x-text="pendingIds.length === 1 ? 'audit log' : 'audit logs'"></span>?
                            </span>
                        </h2>
                        <p class="logs-page__confirm-body">
                            <span x-show="deleteMode === 'single'">This removes the audit row permanently. This cannot be undone.</span>
                            <span x-show="deleteMode === 'bulk'" x-cloak>This permanently removes the selected audit rows. This cannot be undone.</span>
                        </p>
                        <p class="logs-page__confirm-preview-wrap" x-show="deleteMode === 'single' && pendingPreview" x-cloak>
                            <span class="logs-page__confirm-preview" x-text="pendingPreview"></span>
                        </p>
                        <div class="logs-page__confirm-actions">
                            <button
                                type="button"
                                class="logs-page__confirm-btn logs-page__confirm-btn--ghost"
                                @click="cancelDelete()"
                                x-bind:disabled="deleting"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                class="logs-page__confirm-btn logs-page__confirm-btn--danger"
                                @click="confirmDelete()"
                                x-bind:disabled="deleting"
                            >
                                <span x-show="!deleting">
                                    <span x-show="deleteMode === 'single'">Delete</span>
                                    <span x-show="deleteMode === 'bulk'" x-cloak>
                                        Delete <span x-text="pendingIds.length"></span>
                                    </span>
                                </span>
                                <span class="logs-page__confirm-loading" x-show="deleting" x-cloak>
                                    <svg class="logs-page__spinner" viewBox="0 0 24 24" aria-hidden="true">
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
        </div>
    </div>
</x-filament::page>
