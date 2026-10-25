@php
    use App\Core\Audit\Support\SystemActivityDetailsPayload;

    $activityRowsById = collect($activity->items())
        ->mapWithKeys(static function (array $row): array {
            return [(string) $row['id'] => SystemActivityDetailsPayload::fromPresentedRow($row)];
        })
        ->all();
    $nextActivityCursor = $activity->nextCursor()?->encode();
    $prevActivityCursor = $activity->previousCursor()?->encode();
    $activityCount = $activity->count();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/system-activity.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/system-activity.css')) }}" rel="stylesheet">
    @endpush

    <script
        type="application/json"
        id="system-activity-rows-payload"
        wire:key="system-activity-rows-{{ collect($activity->items())->pluck('id')->join('-') }}-{{ $activityCursor ?? 'start' }}"
    >@json($activityRowsById)</script>

    <div
        class="system-activity-page"
        x-data="{
            detailsModalOpen: false,
            viewingActivity: null,
            rowsById: {},
            syncRowsById() {
                var el = document.getElementById('system-activity-rows-payload');
                if (!el || !el.textContent) {
                    return;
                }
                try {
                    this.rowsById = JSON.parse(el.textContent);
                } catch (error) {
                    // keep existing map
                }
            },
            openDetailsById(id) {
                var row = this.rowsById[String(id)] || this.rowsById[id];
                if (!row) {
                    return;
                }
                this.viewingActivity = row;
                this.detailsModalOpen = true;
            },
            closeDetailsModal() {
                this.detailsModalOpen = false;
                this.viewingActivity = null;
            },
            scrollFeedTop() {
                const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                this.$refs.feedCard?.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
            },
        }"
        x-init="
            syncRowsById();
            const onActivityRowsUpdated = () => syncRowsById();
            document.addEventListener('livewire:morph.updated', onActivityRowsUpdated);
            document.addEventListener('livewire:navigated', onActivityRowsUpdated);
        "
        x-on:system-activity-scroll-top.window="scrollFeedTop()"
    >
        <x-ui.admin-page-header
            title="System Activity"
            subtitle="Readable business and security events, with technical audit details one click away."
        />

        <section class="system-activity-page__panel" aria-label="System activity" x-ref="feedCard">
            <div class="system-activity-page__toolbar" role="search" aria-label="System activity filters">
                <div class="system-activity-page__search">
                    <label for="system-activity-search">Search activity</label>
                    <div class="system-activity-page__search-field">
                        <x-filament::icon icon="heroicon-o-magnifying-glass" aria-hidden="true" />
                        <input
                            id="system-activity-search"
                            type="search"
                            placeholder="Search action, actor, entity, or email..."
                            wire:model.live.debounce.300ms="search"
                        >
                    </div>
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
                                aria-pressed="{{ $panelCategory === $value ? 'true' : 'false' }}"
                            >{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div class="system-activity-page__filter-grid">
                    <x-ui.system-activity-actor-filter :options="$this->actorOptions" />
                    <details class="system-activity-page__combobox" x-on:keydown.escape.stop="$el.open = false; $el.querySelector('summary').focus()" x-on:click.outside="$el.open = false">
                        <summary>
                            <span>Action type</span>
                            <strong>{{ $this->selectedActionLabel }}</strong>
                            <x-filament::icon icon="heroicon-o-chevron-down" aria-hidden="true" />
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
                                x-on:click="$el.closest('details').open = false; $el.closest('details').querySelector('summary').focus()"
                            >All action types</button>
                            @forelse ($this->filteredActionOptions as $value => $label)
                                <button
                                    type="button"
                                    @class([
                                        'system-activity-page__option',
                                        'system-activity-page__option--active' => $action === $value,
                                    ])
                                    wire:click="selectAction(@js($value))"
                                    x-on:click="$el.closest('details').open = false; $el.closest('details').querySelector('summary').focus()"
                                >{{ $label }}</button>
                            @empty
                                <span class="system-activity-page__empty-option">No action types match.</span>
                            @endforelse
                        </div>
                    </details>

                    <details class="system-activity-page__combobox" x-on:keydown.escape.stop="$el.open = false; $el.querySelector('summary').focus()" x-on:click.outside="$el.open = false">
                        <summary>
                            <span>Entity</span>
                            <strong>{{ $this->selectedEntityTypeLabel }}</strong>
                            <x-filament::icon icon="heroicon-o-chevron-down" aria-hidden="true" />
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
                                x-on:click="$el.closest('details').open = false; $el.closest('details').querySelector('summary').focus()"
                            >All entities</button>
                            @forelse ($this->filteredEntityTypeOptions as $value => $label)
                                <button
                                    type="button"
                                    @class([
                                        'system-activity-page__option',
                                        'system-activity-page__option--active' => $entityType === $value,
                                    ])
                                    wire:click="selectEntityType(@js($value))"
                                    x-on:click="$el.closest('details').open = false; $el.closest('details').querySelector('summary').focus()"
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
                                aria-pressed="{{ $datePreset === $value ? 'true' : 'false' }}"
                            >{{ $label }}</button>
                        @endforeach
                        <button
                            type="button"
                            @class([
                                'system-activity-page__pill',
                                'system-activity-page__pill--active' => $datePreset === 'custom',
                            ])
                            wire:click="$set('datePreset', 'custom')"
                            aria-pressed="{{ $datePreset === 'custom' ? 'true' : 'false' }}"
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

            <div class="system-activity-page__feed-heading">
                <h2>Activity feed</h2>
                <div class="system-activity-page__feed-controls">
                    <span class="system-activity-page__feed-order"><x-filament::icon icon="heroicon-o-bars-arrow-down" aria-hidden="true" />Newest first</span>
                    <label class="system-activity-page__per-page">
                        <span>Per page</span>
                        <select wire:model.live="perPage" aria-label="Events per page">
                            @foreach (\App\Filament\Admin\Pages\SystemActivity::PER_PAGE_OPTIONS as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>
            <div class="system-activity-page__loading" wire:loading.delay role="status">Updating activity…</div>

            @if ($activity->isEmpty())
                @if ($this->hasActiveFilters())
                    <x-ui.empty-state
                        title="No activity matches your filters"
                        description="Try another search or clear your filters to see more events."
                        icon="clipboard-document-list"
                    >
                        <x-slot:actions>
                            <button type="button" class="system-activity-page__details-button" wire:click="clearFilters">Clear filters</button>
                        </x-slot:actions>
                    </x-ui.empty-state>
                @else
                    <x-ui.empty-state
                        title="No activity recorded yet"
                        description="Events will appear here as people use the app and scheduled tasks run."
                        icon="clipboard-document-list"
                    />
                @endif
            @else
                <div class="system-activity-page__table-wrap" role="region" aria-label="Activity feed" tabindex="0">
                    <table class="system-activity-page__table" role="table">
                        <caption class="system-activity-page__sr-only">System activity, newest first. Open View details to compare recorded values.</caption>
                        <thead>
                            <tr>
                                <th scope="col">No.</th>
                                <th scope="col">Time</th>
                                <th scope="col">Who</th>
                                <th scope="col">What happened</th>
                                <th scope="col">About</th>
                                <th scope="col"><span class="system-activity-page__sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($activity as $row)
                                @php($rowNumber = $activityRowOffset + $loop->index + 1)
                                <tr wire:key="system-activity-{{ $row['id'] }}">
                                    <td data-label="No." data-row-number="{{ $rowNumber }}" class="system-activity-page__row-number">{{ number_format($rowNumber) }}</td>
                                    <td data-label="Time">
                                        <div class="system-activity-page__time">
                                            @if ($row['timestamp'] !== '-')
                                                @php($eventTime = \Carbon\Carbon::createFromFormat('!Y-m-d H:i', $row['timestamp'], config('app.timezone')))
                                                <time datetime="{{ $eventTime->toIso8601String() }}" title="{{ $row['timestamp'] }} {{ config('app.timezone') }}">{{ $eventTime->diffForHumans() }}</time>
                                                <span class="system-activity-page__metadata">{{ $eventTime->format('M j, g:i A') }}</span>
                                            @else
                                                <span class="system-activity-page__metadata">Time not recorded</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td data-label="Who">
                                        <div class="system-activity-page__actor-wrap">
                                            <span class="system-activity-page__avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($row['actor'], 0, 1)) }}</span>
                                            <span class="system-activity-page__actor">{{ $row['actor'] }}<small class="system-activity-page__metadata">{{ $row['actor_role'] }}</small></span>
                                        </div>
                                    </td>
                                    <td data-label="Sentence">
                                        <x-ui.system-activity-event :row="$row" />
                                    </td>
                                    <td data-label="About">
                                        <x-ui.system-activity-event :row="$row" mode="entity" />
                                    </td>
                                    <td data-label="View details" class="system-activity-page__row-action">
                                        <button
                                            type="button"
                                            class="system-activity-page__details-button"
                                            x-on:click="openDetailsById({{ (int) $row['id'] }})"
                                            aria-label="View activity details"
                                        >
                                            <span class="pcd-btn__label">View details</span>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <nav class="system-activity-page__pagination" aria-label="Activity pagination">
                    <p class="system-activity-page__pagination-summary" aria-live="polite">
                        @if ($activityCount > 0)
                            Showing {{ number_format($activityRowOffset + 1) }} to {{ number_format($activityRowOffset + $activityCount) }} events
                            @if ($activity->hasMorePages())
                                <span class="system-activity-page__pagination-more">· more available</span>
                            @endif
                        @else
                            Showing 0 events
                        @endif
                    </p>
                    @if ($activity->previousCursor() !== null || $activity->hasMorePages())
                        <div class="system-activity-page__pagination-controls">
                            <button
                                type="button"
                                @if ($prevActivityCursor !== null)
                                    wire:click="goToPreviousActivityPage(@js($prevActivityCursor))"
                                @else
                                    wire:click="goToPreviousActivityPage"
                                @endif
                                @disabled($prevActivityCursor === null)
                                aria-label="Previous page"
                            >Previous</button>
                            <button
                                type="button"
                                @if ($nextActivityCursor !== null)
                                    wire:click="goToNextActivityPage(@js($nextActivityCursor))"
                                @endif
                                @disabled($nextActivityCursor === null)
                                aria-label="Next page"
                            >Next</button>
                        </div>
                    @endif
                </nav>
            @endif
        </section>

        <div wire:ignore>
            @include('filament.admin.pages.partials.system-activity-details-modal')
        </div>
    </div>
</x-filament::page>
