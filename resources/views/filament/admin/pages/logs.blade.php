@php
    /** @var \Illuminate\Pagination\LengthAwarePaginator $logsPaginator */
    /** @var list<array<string, mixed>> $logRows */
    /** @var list<array{value: string, label: string}> $actionFilterOptions */
    /** @var bool $filtersActive */
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/logs.css') }}" rel="stylesheet">

    <div class="admin-page-shell" wire:keydown.escape.window="closeDetail">
        <div class="admin-page-shell__card logs-page">
            <section class="logs-page__filters" aria-label="Log filters">
                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-search">Search</label>
                    <input
                        id="log-search"
                        type="search"
                        class="logs-page__input"
                        placeholder="Search user, action, or target..."
                        wire:model.live.debounce.300ms="filterSearch"
                        autocomplete="off"
                    />
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-user-type">Filter by user type</label>
                    <select id="log-user-type" class="logs-page__select" wire:model.live="filterRole">
                        <option value="">All users</option>
                        <option value="Admin">Admin</option>
                        <option value="Therapist">Therapist</option>
                        <option value="Patient">Patient</option>
                        <option value="System">System</option>
                    </select>
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-action-type">Filter by action type</label>
                    <select id="log-action-type" class="logs-page__select" wire:model.live="filterActionKey">
                        <option value="">All actions</option>
                        @foreach ($actionFilterOptions as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-date">Filter by date</label>
                    <select id="log-date" class="logs-page__select" wire:model.live="filterDatePreset">
                        <option value="all">All time</option>
                        <option value="24h">Last 24 hours</option>
                        <option value="7d">Last 7 days</option>
                        <option value="30d">Last 30 days</option>
                        <option value="custom">Custom range</option>
                    </select>
                </div>

                @if ($filterDatePreset === 'custom')
                    <div class="logs-page__filter logs-page__filter--custom-dates">
                        <label class="logs-page__label" for="log-date-from">From</label>
                        <input
                            id="log-date-from"
                            type="date"
                            class="logs-page__input logs-page__input--date"
                            wire:model.live="filterDateFrom"
                        />
                    </div>

                    <div class="logs-page__filter logs-page__filter--custom-dates">
                        <label class="logs-page__label" for="log-date-to">To</label>
                        <input
                            id="log-date-to"
                            type="date"
                            class="logs-page__input logs-page__input--date"
                            wire:model.live="filterDateTo"
                        />
                    </div>
                @endif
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
                @if ($logsPaginator->total() > 0)
                    <p class="logs-page__filter-hint">
                        Showing {{ $logsPaginator->firstItem() }}–{{ $logsPaginator->lastItem() }}
                        of {{ number_format($logsPaginator->total()) }}
                        @if ($logsPaginator->hasPages())
                            · Page {{ $logsPaginator->currentPage() }} of {{ $logsPaginator->lastPage() }}
                        @endif
                    </p>
                @endif

                <div class="logs-page__table-wrap">
                    <table class="logs-page__table">
                        <thead>
                            <tr>
                                <th class="logs-page__th logs-page__th--narrow">Date/Time</th>
                                <th class="logs-page__th">User</th>
                                <th class="logs-page__th logs-page__th--narrow">Role</th>
                                <th class="logs-page__th">Action</th>
                                <th class="logs-page__th">Target</th>
                                <th class="logs-page__th logs-page__th--status">Status</th>
                                <th class="logs-page__th logs-page__th--action"><span class="logs-page__sr-only">Details</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($logsPaginator->total() === 0 && ! $filtersActive)
                                <tr>
                                    <td colspan="7" class="logs-page__empty-cell">No audit records yet.</td>
                                </tr>
                            @elseif ($logsPaginator->total() === 0 && $filtersActive)
                                <tr>
                                    <td colspan="7" class="logs-page__empty-cell">No logs match your filters.</td>
                                </tr>
                            @else
                                @foreach ($logRows as $row)
                                    <tr wire:key="audit-log-row-{{ $row['id'] }}">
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
                                            <button
                                                type="button"
                                                class="logs-page__icon-btn"
                                                wire:click="openDetail({{ (int) $row['id'] }})"
                                                aria-label="View log details"
                                            >
                                                <svg class="logs-page__icon-btn-svg" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                </svg>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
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

            @if ($detailRow !== null)
                <div class="logs-page__modal-root" role="presentation">
                    <div class="logs-page__modal-backdrop" wire:click="closeDetail"></div>

                    <div
                        class="logs-page__modal-panel"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="logs-detail-modal-title"
                        wire:click.stop
                    >
                        <div class="logs-page__modal-dialog">
                            <header class="logs-page__modal-header">
                                <div>
                                    <h2 id="logs-detail-modal-title" class="logs-page__modal-title">Audit log detail</h2>
                                    <p class="logs-page__modal-sub">{{ $detailRow['datetime_full'] }}</p>
                                </div>
                                <button type="button" class="logs-page__modal-close" wire:click="closeDetail" aria-label="Close">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" class="logs-page__modal-close-svg">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </header>

                            <div class="logs-page__modal-body">
                                <dl class="logs-page__detail-grid">
                                    <div class="logs-page__detail-pair">
                                        <dt>User</dt>
                                        <dd>{{ $detailRow['user'] }}</dd>
                                    </div>
                                    <div class="logs-page__detail-pair">
                                        <dt>Role</dt>
                                        <dd>{{ $detailRow['role'] }}</dd>
                                    </div>
                                    <div class="logs-page__detail-pair">
                                        <dt>Action</dt>
                                        <dd>{{ $detailRow['action'] }}</dd>
                                    </div>
                                    <div class="logs-page__detail-pair">
                                        <dt>Action key</dt>
                                        <dd><code class="logs-page__code">{{ $detailRow['action_key'] }}</code></dd>
                                    </div>
                                    <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                        <dt>Target</dt>
                                        <dd>{{ $detailRow['target'] }}</dd>
                                    </div>
                                    <div class="logs-page__detail-pair">
                                        <dt>Status</dt>
                                        <dd>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $detailRow['badge'] }}">
                                                {{ $detailRow['status'] }}
                                            </span>
                                        </dd>
                                    </div>
                                    <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                        <dt>Entity type</dt>
                                        <dd><code class="logs-page__code">{{ $detailRow['entity_type'] ?? '—' }}</code></dd>
                                    </div>
                                    <div class="logs-page__detail-pair">
                                        <dt>Entity ID</dt>
                                        <dd>{{ $detailRow['entity_id'] ?? '—' }}</dd>
                                    </div>
                                    <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                        <dt>IP address</dt>
                                        <dd>{{ $detailRow['ip_address'] ?? '—' }}</dd>
                                    </div>
                                    <div class="logs-page__detail-pair logs-page__detail-pair--full">
                                        <dt>User agent</dt>
                                        <dd class="logs-page__detail-break">{{ $detailRow['user_agent'] ?? '—' }}</dd>
                                    </div>
                                </dl>

                                @php
                                    $oldVals = $detailRow['old_values'] ?? null;
                                    $newVals = $detailRow['new_values'] ?? null;
                                    $oldPretty = is_array($oldVals) && count($oldVals) > 0
                                        ? json_encode($oldVals, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                                        : '—';
                                    $newPretty = is_array($newVals) && count($newVals) > 0
                                        ? json_encode($newVals, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                                        : '—';
                                @endphp

                                <div class="logs-page__json-blocks">
                                    <div class="logs-page__json-block">
                                        <h3 class="logs-page__json-title">Previous values</h3>
                                        <pre class="logs-page__json-pre">{{ $oldPretty }}</pre>
                                    </div>
                                    <div class="logs-page__json-block">
                                        <h3 class="logs-page__json-title">New values</h3>
                                        <pre class="logs-page__json-pre">{{ $newPretty }}</pre>
                                    </div>
                                </div>
                            </div>

                            <footer class="logs-page__modal-footer">
                                <button type="button" class="logs-page__modal-btn" wire:click="closeDetail">Close</button>
                            </footer>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-filament::page>
