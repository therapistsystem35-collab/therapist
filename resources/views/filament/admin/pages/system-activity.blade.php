<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/system-activity.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/system-activity.css')) }}" rel="stylesheet">
    @endpush

    <div
        class="system-activity-page"
        x-data="{
            detailsModalOpen: @entangle('showDetailsModal'),
            closeDetailsModal() {
                this.detailsModalOpen = false;
                $wire.closeDetails();
            },
        }"
        x-effect="document.body.style.overflow = detailsModalOpen ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="System Activity"
            subtitle="Readable business and security events, with technical audit details one click away."
        />

        <section class="system-activity-page__panel" aria-label="System activity">
            <div class="system-activity-page__toolbar" role="search" aria-label="System activity filters">
                <div class="system-activity-page__search">
                    <label for="system-activity-search">Search activity</label>
                    <input
                        id="system-activity-search"
                        type="search"
                        placeholder="Search action, actor, entity, or email..."
                        wire:model.live.debounce.300ms="search"
                    >
                </div>

                <div class="system-activity-page__filter-card">
                    <span class="system-activity-page__filter-label">Panel</span>
                    <div class="system-activity-page__pill-row" role="group" aria-label="Panel">
                        @foreach ($this->panelCategoryOptions as $value => $label)
                            <button
                                type="button"
                                @class([
                                    'system-activity-page__pill',
                                    'system-activity-page__pill--active' => $panelCategory === $value,
                                ])
                                wire:click="selectPanelCategory(@js($value))"
                            >{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div class="system-activity-page__filter-card">
                    <span class="system-activity-page__filter-label">Actor</span>
                    <div class="system-activity-page__pill-row" role="group" aria-label="Actor">
                        <button
                            type="button"
                            @class([
                                'system-activity-page__pill',
                                'system-activity-page__pill--active' => $actorId === 'all',
                            ])
                            wire:click="selectActorId('all')"
                        >All actors</button>
                        <button
                            type="button"
                            @class([
                                'system-activity-page__pill',
                                'system-activity-page__pill--active' => $actorId === 'system',
                            ])
                            wire:click="selectActorId('system')"
                        >System</button>
                        @foreach ($this->visibleActorOptions as $value => $label)
                            <button
                                type="button"
                                @class([
                                    'system-activity-page__pill',
                                    'system-activity-page__pill--active' => $actorId === $value,
                                ])
                                wire:click="selectActorId(@js($value))"
                            >{{ $label }}</button>
                        @endforeach
                        @if ($this->hiddenActorCount > 0)
                            <span class="system-activity-page__pill system-activity-page__pill--quiet">
                                +{{ $this->hiddenActorCount }} more via search
                            </span>
                        @endif
                    </div>
                </div>

                <div class="system-activity-page__filter-grid">
                    <details class="system-activity-page__combobox">
                        <summary>
                            <span>Action type</span>
                            <strong>{{ $this->selectedActionLabel }}</strong>
                        </summary>
                        <div class="system-activity-page__combobox-menu">
                            <input
                                type="search"
                                placeholder="Find an action type..."
                                wire:model.live.debounce.200ms="actionSearch"
                                aria-label="Search action types"
                            >
                            <button
                                type="button"
                                @class([
                                    'system-activity-page__option',
                                    'system-activity-page__option--active' => $action === 'all',
                                ])
                                wire:click="selectAction('all')"
                            >All action types</button>
                            @forelse ($this->filteredActionOptions as $value => $label)
                                <button
                                    type="button"
                                    @class([
                                        'system-activity-page__option',
                                        'system-activity-page__option--active' => $action === $value,
                                    ])
                                    wire:click="selectAction(@js($value))"
                                >{{ $label }}</button>
                            @empty
                                <span class="system-activity-page__empty-option">No action types match.</span>
                            @endforelse
                        </div>
                    </details>

                    <details class="system-activity-page__combobox">
                        <summary>
                            <span>Entity</span>
                            <strong>{{ $this->selectedEntityTypeLabel }}</strong>
                        </summary>
                        <div class="system-activity-page__combobox-menu">
                            <input
                                type="search"
                                placeholder="Find an entity..."
                                wire:model.live.debounce.200ms="entityTypeSearch"
                                aria-label="Search entity types"
                            >
                            <button
                                type="button"
                                @class([
                                    'system-activity-page__option',
                                    'system-activity-page__option--active' => $entityType === 'all',
                                ])
                                wire:click="selectEntityType('all')"
                            >All entities</button>
                            @forelse ($this->filteredEntityTypeOptions as $value => $label)
                                <button
                                    type="button"
                                    @class([
                                        'system-activity-page__option',
                                        'system-activity-page__option--active' => $entityType === $value,
                                    ])
                                    wire:click="selectEntityType(@js($value))"
                                >{{ $label }}</button>
                            @empty
                                <span class="system-activity-page__empty-option">No entities match.</span>
                            @endforelse
                        </div>
                    </details>
                </div>

                <div class="system-activity-page__filter-card">
                    <span class="system-activity-page__filter-label">Date range</span>
                    <div class="system-activity-page__pill-row" role="group" aria-label="Date range">
                        @foreach (['all' => 'All time', '24h' => '24 hours', '7d' => '7 days', '30d' => '30 days'] as $value => $label)
                            <button
                                type="button"
                                @class([
                                    'system-activity-page__pill',
                                    'system-activity-page__pill--active' => $datePreset === $value,
                                ])
                                wire:click="setDatePreset(@js($value))"
                            >{{ $label }}</button>
                        @endforeach
                        <button
                            type="button"
                            @class([
                                'system-activity-page__pill',
                                'system-activity-page__pill--active' => $datePreset === 'custom',
                            ])
                            wire:click="$set('datePreset', 'custom')"
                        >Custom</button>
                    </div>

                    @if ($datePreset === 'custom')
                        <div class="system-activity-page__range-controls">
                            <input id="system-activity-date-from" type="date" wire:model.live="dateFrom" aria-label="From date">
                            <span class="system-activity-page__range-separator" aria-hidden="true">to</span>
                            <input id="system-activity-date-to" type="date" wire:model.live="dateTo" aria-label="To date">
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit system-activity-page__apply-btn"
                                wire:click="applyFilters"
                                @disabled(! $this->canApplyCustomDateRange())
                                wire:loading.attr="disabled"
                                wire:target="applyFilters"
                            >Apply</button>
                            <button type="button" class="system-activity-page__clear-range" wire:click="clearDateRange">Clear dates</button>
                        </div>
                    @endif
                </div>

                @if ($this->hasActiveFilters())
                    <div class="system-activity-page__filter-actions">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit system-activity-page__clear-filters-btn"
                            wire:click="clearFilters"
                        >
                            <span class="pcd-btn__label">Clear filters</span>
                        </button>
                    </div>
                @endif
            </div>

            <p class="system-activity-page__summary" aria-live="polite">
                Showing {{ number_format($activity->total()) }}
                {{ \Illuminate\Support\Str::plural('event', $activity->total()) }}
                @if ($this->hasActiveFilters())
                    matching the current filters
                @endif
            </p>

            @if ($activity->isEmpty())
                <div class="system-activity-page__empty">
                    <x-filament::icon icon="heroicon-o-clipboard-document-list" aria-hidden="true" />
                    <p class="system-activity-page__empty-title">
                        {{ $this->hasActiveFilters() ? 'No activity matches your filters.' : 'No activity recorded yet.' }}
                    </p>
                    <p>Audit events will appear here as users and scheduled work change business records.</p>
                </div>
            @else
                <div class="system-activity-page__table-wrap">
                    <table class="system-activity-page__table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Time</th>
                                <th>Actor</th>
                                <th>Activity</th>
                                <th>Entity</th>
                                <th>Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($activity as $row)
                                <tr wire:key="system-activity-{{ $row['id'] }}">
                                    <td data-label="#">
                                        <span class="system-activity-page__row-number">#{{ $row['row_number'] }}</span>
                                    </td>
                                    <td data-label="Time">{{ $row['timestamp'] }}</td>
                                    <td data-label="Actor">
                                        <span class="system-activity-page__actor">{{ $row['actor'] }}</span>
                                    </td>
                                    <td data-label="Activity">
                                        <span class="system-activity-page__activity">{{ $row['description'] }}</span>
                                        <span class="system-activity-page__badge">{{ $row['action_label'] }}</span>
                                    </td>
                                    <td data-label="Entity">
                                        @if ($row['entity_url'] !== null)
                                            <a class="system-activity-page__entity-link" href="{{ $row['entity_url'] }}">
                                                {{ $row['entity_label'] }}
                                            </a>
                                        @else
                                            <span class="system-activity-page__entity-type">{{ $row['entity_label'] }}</span>
                                        @endif
                                    </td>
                                    <td data-label="Details">
                                        <button
                                            type="button"
                                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                                            wire:click="viewDetails({{ $row['id'] }}, {{ $row['row_number'] }})"
                                            aria-label="View details for event #{{ $row['row_number'] }}"
                                        >
                                            <span class="pcd-btn__label">View details</span>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($activity->hasPages())
                    <div class="system-activity-page__pagination">
                        {{ $activity->links() }}
                    </div>
                @endif
            @endif
        </section>

        @include('filament.admin.pages.partials.system-activity-details-modal')
    </div>
</x-filament::page>
