<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/logs.css') }}" rel="stylesheet">

    @once
        <script>
            (function () {
                if (window.__theralinkLogsTableAlpine) {
                    return;
                }
                window.__theralinkLogsTableAlpine = true;
                document.addEventListener('alpine:init', () => {
                    Alpine.data('logsTable', (rows) => ({
                        rows: Array.isArray(rows) ? rows : [],
                        search: '',
                        userType: '',
                        actionKey: '',
                        datePreset: 'all',
                        dateFrom: '',
                        dateTo: '',
                        modalOpen: false,
                        selected: null,

                        init() {
                            this.$watch('modalOpen', (value) => {
                                document.body.classList.toggle('logs-page__modal-open', Boolean(value));
                            });
                        },

                        openDetail(row) {
                            this.selected = row;
                            this.modalOpen = true;
                        },

                        closeModal() {
                            this.modalOpen = false;
                            this.selected = null;
                        },

                        formatJson(val) {
                            if (val === null || val === undefined) {
                                return '—';
                            }
                            if (typeof val === 'object' && Object.keys(val).length === 0) {
                                return '—';
                            }

                            return JSON.stringify(val, null, 2);
                        },

                        get filteredRows() {
                            const rows = this.rows;
                            const now = Math.floor(Date.now() / 1000);
                            let minTs = 0;
                            let maxTs = Number.MAX_SAFE_INTEGER;

                            switch (this.datePreset) {
                                case '24h':
                                    minTs = now - 86400;
                                    break;
                                case '7d':
                                    minTs = now - 86400 * 7;
                                    break;
                                case '30d':
                                    minTs = now - 86400 * 30;
                                    break;
                                case 'custom':
                                    if (this.dateFrom) {
                                        minTs = Math.floor(new Date(this.dateFrom + 'T00:00:00').getTime() / 1000);
                                    }
                                    if (this.dateTo) {
                                        maxTs = Math.floor(new Date(this.dateTo + 'T23:59:59').getTime() / 1000);
                                    }
                                    break;
                                default:
                                    break;
                            }

                            const q = (this.search || '').trim().toLowerCase();

                            return rows.filter((row) => {
                                const ts = Number(row.timestamp) || 0;
                                if (ts < minTs || ts > maxTs) {
                                    return false;
                                }
                                if (this.userType && row.role !== this.userType) {
                                    return false;
                                }
                                if (this.actionKey && row.action_key !== this.actionKey) {
                                    return false;
                                }
                                if (!q) {
                                    return true;
                                }
                                const hay = [row.user, row.action, row.target, row.action_key || '']
                                    .join(' ')
                                    .toLowerCase();

                                return hay.includes(q);
                            });
                        },
                    }));
                });
            })();
        </script>
    @endonce

    <div
        class="admin-page-shell"
        x-data="logsTable(@js($logRows))"
        @keydown.escape.window="modalOpen && closeModal()"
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
                        x-model.debounce.300ms="search"
                        autocomplete="off"
                    />
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-user-type">Filter by user type</label>
                    <select id="log-user-type" class="logs-page__select" x-model="userType">
                        <option value="">All users</option>
                        <option value="Admin">Admin</option>
                        <option value="Therapist">Therapist</option>
                        <option value="Patient">Patient</option>
                        <option value="System">System</option>
                    </select>
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-action-type">Filter by action type</label>
                    <select id="log-action-type" class="logs-page__select" x-model="actionKey">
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

                <div
                    class="logs-page__filter logs-page__filter--custom-dates"
                    x-show="datePreset === 'custom'"
                    x-cloak
                >
                    <label class="logs-page__label" for="log-date-from">From</label>
                    <input id="log-date-from" type="date" class="logs-page__input logs-page__input--date" x-model="dateFrom" />
                </div>

                <div
                    class="logs-page__filter logs-page__filter--custom-dates"
                    x-show="datePreset === 'custom'"
                    x-cloak
                >
                    <label class="logs-page__label" for="log-date-to">To</label>
                    <input id="log-date-to" type="date" class="logs-page__input logs-page__input--date" x-model="dateTo" />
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
                <p class="logs-page__filter-hint" x-show="rows.length > 0">
                    Showing <span x-text="filteredRows.length"></span> of <span x-text="rows.length"></span> loaded entries
                </p>

                <div class="logs-page__table-wrap">
                    <table class="logs-page__table">
                        <thead>
                            <tr>
                                <th>Date/Time</th>
                                <th>User</th>
                                <th>Role</th>
                                <th>Action</th>
                                <th>Target</th>
                                <th>Status</th>
                                <th><span class="logs-page__sr-only">Details</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @if (count($logRows) === 0)
                                <tr>
                                    <td colspan="7" class="logs-page__empty-cell">No audit records yet.</td>
                                </tr>
                            @else
                                <template x-for="row in filteredRows" :key="row.id">
                                    <tr>
                                        <td class="logs-page__datetime" x-text="row.datetime"></td>
                                        <td>
                                            <div class="logs-page__user">
                                                <span class="logs-page__avatar" aria-hidden="true" x-text="(row.user === '—' ? 'SY' : ((row.user.split('@')[0] || '?').slice(0, 2).toUpperCase()))"></span>
                                                <div class="logs-page__user-meta">
                                                    <p class="logs-page__user-name" x-text="row.user"></p>
                                                </div>
                                            </div>
                                        </td>
                                        <td x-text="row.role"></td>
                                        <td x-text="row.action"></td>
                                        <td>
                                            <span class="logs-page__target" x-bind:title="row.target" x-text="row.target"></span>
                                        </td>
                                        <td>
                                            <span
                                                class="admin-dashboard__badge"
                                                x-bind:class="'admin-dashboard__badge--' + (row.badge || 'neutral')"
                                                x-text="row.status"
                                            ></span>
                                        </td>
                                        <td class="logs-page__actions-cell">
                                            <button
                                                type="button"
                                                class="logs-page__icon-btn"
                                                @click="openDetail(row)"
                                                aria-label="View log details"
                                            >
                                                <svg class="logs-page__icon-btn-svg" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                </svg>
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                                <tr x-show="rows.length > 0 && filteredRows.length === 0" x-cloak>
                                    <td colspan="7" class="logs-page__empty-cell">No logs match your filters.</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Client-side detail dialog --}}
            <div
                class="logs-page__modal-root"
                x-show="modalOpen && selected"
                x-cloak
                role="presentation"
            >
                <div
                    class="logs-page__modal-backdrop"
                    x-transition.opacity
                    @click="closeModal()"
                ></div>

                <div
                    class="logs-page__modal-panel"
                    x-transition
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="logs-detail-modal-title"
                    @click.stop
                >
                <div class="logs-page__modal-dialog">
                    <header class="logs-page__modal-header">
                        <div>
                            <h2 id="logs-detail-modal-title" class="logs-page__modal-title">Audit log detail</h2>
                            <p class="logs-page__modal-sub" x-show="selected" x-text="selected?.datetime_full ?? ''"></p>
                        </div>
                        <button type="button" class="logs-page__modal-close" @click="closeModal()" aria-label="Close">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" class="logs-page__modal-close-svg">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </header>

                    <div class="logs-page__modal-body">
                        <dl class="logs-page__detail-grid">
                            <div class="logs-page__detail-pair">
                                <dt>User</dt>
                                <dd x-text="selected?.user ?? '—'"></dd>
                            </div>
                            <div class="logs-page__detail-pair">
                                <dt>Role</dt>
                                <dd x-text="selected?.role ?? '—'"></dd>
                            </div>
                            <div class="logs-page__detail-pair">
                                <dt>Action</dt>
                                <dd x-text="selected?.action ?? '—'"></dd>
                            </div>
                            <div class="logs-page__detail-pair">
                                <dt>Action key</dt>
                                <dd><code class="logs-page__code" x-text="selected?.action_key ?? '—'"></code></dd>
                            </div>
                            <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                <dt>Target</dt>
                                <dd x-text="selected?.target ?? '—'"></dd>
                            </div>
                            <div class="logs-page__detail-pair">
                                <dt>Status</dt>
                                <dd>
                                    <span
                                        class="admin-dashboard__badge"
                                        x-bind:class="selected ? 'admin-dashboard__badge--' + (selected.badge || 'neutral') : 'admin-dashboard__badge--neutral'"
                                        x-text="selected?.status ?? ''"
                                    ></span>
                                </dd>
                            </div>
                            <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                <dt>Entity type</dt>
                                <dd><code class="logs-page__code" x-text="selected?.entity_type ?? '—'"></code></dd>
                            </div>
                            <div class="logs-page__detail-pair">
                                <dt>Entity ID</dt>
                                <dd x-text="selected?.entity_id ?? '—'"></dd>
                            </div>
                            <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                <dt>IP address</dt>
                                <dd x-text="selected?.ip_address ?? '—'"></dd>
                            </div>
                            <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                <dt>User agent</dt>
                                <dd class="logs-page__detail-break" x-text="selected?.user_agent ?? '—'"></dd>
                            </div>
                        </dl>

                        <div class="logs-page__json-blocks">
                            <div class="logs-page__json-block">
                                <h3 class="logs-page__json-title">Previous values</h3>
                                <pre class="logs-page__json-pre" x-text="formatJson(selected?.old_values ?? null)"></pre>
                            </div>
                            <div class="logs-page__json-block">
                                <h3 class="logs-page__json-title">New values</h3>
                                <pre class="logs-page__json-pre" x-text="formatJson(selected?.new_values ?? null)"></pre>
                            </div>
                        </div>
                    </div>

                    <footer class="logs-page__modal-footer">
                        <button type="button" class="logs-page__modal-btn" @click="closeModal()">Close</button>
                    </footer>
                </div>
                </div>
            </div>
        </div>
    </div>
</x-filament::page>
