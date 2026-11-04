@php
    use App\Filament\Admin\Pages\WhatsAppMessages;
    use App\Domains\Automation\Services\WhatsAppMessageAdminService;

    $currentPage = $rows->currentPage();
    $lastPage = $rows->lastPage();
    $windowStart = max(1, min($currentPage - 2, $lastPage - 4));
    $windowEnd = min($lastPage, $windowStart + 4);
    $pages = $lastPage > 1 ? range($windowStart, $windowEnd) : [];
    $statusIcons = [
        'queued' => 'heroicon-m-clock',
        'not_sent' => 'heroicon-m-no-symbol',
        'sent' => 'heroicon-m-paper-airplane',
        'delivered' => 'heroicon-m-check',
        'read' => 'heroicon-m-check-badge',
        'failed' => 'heroicon-m-exclamation-triangle',
    ];
    $loadingTargets = 'search,status,therapist,messageType,reason,source,perPage,setPeriod,applyCustomRange,filterByCard,filterByReason,removeFilter,clearFilters,goToMessagesPage';
    $chips = $this->activeFilterChips();
    $formatCount = static fn (int $count): string => number_format($count);
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/whatsapp-reminders.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/whatsapp-reminders.css')) }}" rel="stylesheet">
    @endpush

    <div
        class="whatsapp-reminders-page"
        x-data="{
            detailOpen: false,
            detailLoading: false,
            detailMissing: false,
            detail: null,
            openDetail(id) {
                this.detail = null;
                this.detailMissing = false;
                this.detailLoading = true;
                this.detailOpen = true;
                $wire.loadDetails(id).then((data) => {
                    this.detail = data;
                    this.detailMissing = data === null;
                    this.detailLoading = false;
                }).catch(() => {
                    this.detailMissing = true;
                    this.detailLoading = false;
                });
            },
            closeDetail() {
                this.detailOpen = false;
                this.detail = null;
            },
            scrollTableTop() {
                const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                this.$refs.tableCard?.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
            },
        }"
        x-on:whatsapp-messages-scroll-top.window="scrollTableTop()"
    >
        <div class="whatsapp-reminders-page__header">
            <x-ui.admin-page-header
                title="WhatsApp Messages"
                subtitle="Every WhatsApp message sent through Meta, of every type, with its delivery status"
            />

            <div class="whatsapp-reminders-page__period">
                <div class="whatsapp-reminders-page__pill-row" role="group" aria-label="Period">
                    @foreach (WhatsAppMessageAdminService::PERIODS as $value => $label)
                        <button
                            type="button"
                            @class(['whatsapp-reminders-page__pill', 'whatsapp-reminders-page__pill--active' => $period === $value])
                            wire:click="setPeriod(@js($value))"
                            aria-pressed="{{ $period === $value ? 'true' : 'false' }}"
                        >{{ $label }}</button>
                    @endforeach
                    <button
                        type="button"
                        @class(['whatsapp-reminders-page__pill', 'whatsapp-reminders-page__pill--active' => $period === 'custom'])
                        wire:click="setPeriod('custom')"
                        aria-pressed="{{ $period === 'custom' ? 'true' : 'false' }}"
                    >Custom</button>
                </div>

                @if ($period === 'custom')
                    <div class="whatsapp-reminders-page__range">
                        <label class="whatsapp-reminders-page__sr-only" for="whatsapp-reminders-from">From date</label>
                        <input id="whatsapp-reminders-from" type="date" wire:model.live="dateFrom">
                        <span aria-hidden="true">to</span>
                        <label class="whatsapp-reminders-page__sr-only" for="whatsapp-reminders-to">To date</label>
                        <input id="whatsapp-reminders-to" type="date" wire:model.live="dateTo">
                        <button
                            type="button"
                            class="whatsapp-reminders-page__button whatsapp-reminders-page__button--primary"
                            wire:click="applyCustomRange"
                            @disabled(! $this->canApplyCustomDateRange())
                        >Apply</button>
                    </div>
                @endif
            </div>
        </div>

        <section class="whatsapp-reminders-page__summary" aria-label="Summary for {{ $periodLabel }}">
            <p class="whatsapp-reminders-page__summary-caption">{{ $periodLabel }}</p>
            <div class="whatsapp-reminders-page__cards">
                <button type="button" @class(['whatsapp-reminders-page__card', 'whatsapp-reminders-page__card--active' => $status === 'sent']) wire:click="filterByCard('sent')" data-card="sent">
                    <span class="whatsapp-reminders-page__card-label">Sent</span>
                    <strong class="whatsapp-reminders-page__card-value">{{ $formatCount($summary['sent']) }}</strong>
                    <span class="whatsapp-reminders-page__card-note">Accepted by Meta</span>
                </button>
                <button type="button" @class(['whatsapp-reminders-page__card', 'whatsapp-reminders-page__card--teal', 'whatsapp-reminders-page__card--active' => $status === 'delivered']) wire:click="filterByCard('delivered')" data-card="delivered">
                    <span class="whatsapp-reminders-page__card-label">Delivered</span>
                    <strong class="whatsapp-reminders-page__card-value">{{ $formatCount($summary['delivered']) }}</strong>
                    <span class="whatsapp-reminders-page__card-note">Reached the phone</span>
                </button>
                <button type="button" @class(['whatsapp-reminders-page__card', 'whatsapp-reminders-page__card--green', 'whatsapp-reminders-page__card--active' => $status === 'read']) wire:click="filterByCard('read')" data-card="read">
                    <span class="whatsapp-reminders-page__card-label">Read (reported)</span>
                    <strong class="whatsapp-reminders-page__card-value">{{ $formatCount($summary['read']) }}</strong>
                    <span class="whatsapp-reminders-page__card-note">{{ $summary['read_percent'] !== null ? 'At least '.$summary['read_percent'].'% of delivered' : 'Nothing delivered yet' }}</span>
                </button>
                <button type="button" @class(['whatsapp-reminders-page__card', 'whatsapp-reminders-page__card--red', 'whatsapp-reminders-page__card--active' => $status === 'problems']) wire:click="filterByCard('problems')" data-card="failed">
                    <span class="whatsapp-reminders-page__card-label">Failed</span>
                    <strong class="whatsapp-reminders-page__card-value">{{ $formatCount($summary['problems']) }}</strong>
                    <span class="whatsapp-reminders-page__card-split">
                        <span>Not sent: {{ $formatCount($summary['not_sent']) }}</span>
                        <span>Failed after sending: {{ $formatCount($summary['failed']) }}</span>
                    </span>
                </button>
                <button type="button" class="whatsapp-reminders-page__card whatsapp-reminders-page__card--red" wire:click="filterByCard('problems')" data-card="failure-rate">
                    <span class="whatsapp-reminders-page__card-label">Failure rate</span>
                    <strong class="whatsapp-reminders-page__card-value">{{ $summary['failure_rate'] !== null ? rtrim(rtrim(number_format($summary['failure_rate'], 1), '0'), '.').'%' : 'None yet' }}</strong>
                    <span class="whatsapp-reminders-page__card-note">Of messages sent or refused</span>
                </button>
                @if ($summary['top_reason'] !== null)
                    <button type="button" @class(['whatsapp-reminders-page__card', 'whatsapp-reminders-page__card--navy', 'whatsapp-reminders-page__card--active' => $reason === $summary['top_reason']['reason']]) wire:click="filterByReason(@js($summary['top_reason']['reason']))" data-card="top-reason">
                        <span class="whatsapp-reminders-page__card-label">Top failure reason</span>
                        <strong class="whatsapp-reminders-page__card-value whatsapp-reminders-page__card-value--text">{{ $summary['top_reason']['label'] }}</strong>
                        <span class="whatsapp-reminders-page__card-note">{{ $formatCount($summary['top_reason']['count']) }} {{ \Illuminate\Support\Str::plural('message', $summary['top_reason']['count']) }}</span>
                    </button>
                @else
                    <div class="whatsapp-reminders-page__card whatsapp-reminders-page__card--navy whatsapp-reminders-page__card--static" data-card="top-reason">
                        <span class="whatsapp-reminders-page__card-label">Top failure reason</span>
                        <strong class="whatsapp-reminders-page__card-value whatsapp-reminders-page__card-value--text">No failures</strong>
                        <span class="whatsapp-reminders-page__card-note">In this period</span>
                    </div>
                @endif
            </div>
        </section>

        <section class="whatsapp-reminders-page__panel" aria-label="Messages" x-ref="tableCard">
            <div class="whatsapp-reminders-page__filters" role="search" aria-label="Message filters">
                <div class="whatsapp-reminders-page__field whatsapp-reminders-page__field--search">
                    <label for="whatsapp-reminders-search">Search</label>
                    <div class="whatsapp-reminders-page__search">
                        <x-filament::icon icon="heroicon-o-magnifying-glass" aria-hidden="true" />
                        <input
                            id="whatsapp-reminders-search"
                            type="search"
                            placeholder="Name, file number or phone"
                            wire:model.live.debounce.300ms="search"
                        >
                    </div>
                </div>

                <div class="whatsapp-reminders-page__field">
                    <label for="whatsapp-reminders-status">Status</label>
                    <select id="whatsapp-reminders-status" wire:model.live="status">
                        @foreach (WhatsAppMessages::STATUS_OPTIONS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="whatsapp-reminders-page__field">
                    <span class="whatsapp-reminders-page__field-label" id="whatsapp-reminders-therapist-label">Therapist</span>
                    <details
                        class="whatsapp-reminders-page__combobox"
                        x-data="{ query: '' }"
                        x-on:keydown.escape.stop="$el.open = false; $el.querySelector('summary').focus()"
                        x-on:click.outside="$el.open = false"
                    >
                        <summary aria-labelledby="whatsapp-reminders-therapist-label">
                            <span>{{ $therapist !== '' ? ($this->therapistOptions[(int) $therapist] ?? 'Therapist') : 'All therapists' }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-down" aria-hidden="true" />
                        </summary>
                        <div class="whatsapp-reminders-page__combobox-menu">
                            <input type="search" placeholder="Find a therapist" aria-label="Find a therapist" x-model="query">
                            <button
                                type="button"
                                @class(['whatsapp-reminders-page__option', 'whatsapp-reminders-page__option--active' => $therapist === ''])
                                wire:click="$set('therapist', '')"
                                x-on:click="$el.closest('details').open = false"
                            >All therapists</button>
                            @forelse ($this->therapistOptions as $id => $name)
                                <button
                                    type="button"
                                    @class(['whatsapp-reminders-page__option', 'whatsapp-reminders-page__option--active' => $therapist === (string) $id])
                                    wire:click="$set('therapist', @js((string) $id))"
                                    x-show="query === '' || @js(mb_strtolower($name)).includes(query.toLowerCase())"
                                    x-on:click="$el.closest('details').open = false"
                                >{{ $name }}</button>
                            @empty
                                <span class="whatsapp-reminders-page__empty-option">No therapists yet.</span>
                            @endforelse
                        </div>
                    </details>
                </div>

                <div class="whatsapp-reminders-page__field">
                    <label for="whatsapp-messages-type">Type</label>
                    <select id="whatsapp-messages-type" wire:model.live="messageType">
                        @foreach (WhatsAppMessages::TYPE_OPTIONS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="whatsapp-reminders-page__field">
                    <label for="whatsapp-reminders-reason">Error reason</label>
                    <select id="whatsapp-reminders-reason" wire:model.live="reason">
                        <option value="all">All reasons</option>
                        @foreach ($this->errorReasonOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="whatsapp-reminders-page__field">
                    <label for="whatsapp-reminders-source">Source</label>
                    <select id="whatsapp-reminders-source" wire:model.live="source">
                        @foreach (WhatsAppMessages::SOURCE_OPTIONS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($chips !== [])
                    <div class="whatsapp-reminders-page__field whatsapp-reminders-page__field--action">
                        <button type="button" class="whatsapp-reminders-page__button" wire:click="clearFilters">Clear filters</button>
                    </div>
                @endif
            </div>

            @if ($chips !== [])
                <ul class="whatsapp-reminders-page__chips" aria-label="Active filters">
                    @foreach ($chips as $chip)
                        <li>
                            <button type="button" class="whatsapp-reminders-page__chip" wire:click="removeFilter(@js($chip['key']))" aria-label="Remove filter {{ $chip['label'] }}">
                                <span>{{ $chip['label'] }}</span>
                                <x-filament::icon icon="heroicon-m-x-mark" aria-hidden="true" />
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="whatsapp-reminders-page__table-heading">
                <h2>Messages</h2>
                <div class="whatsapp-reminders-page__table-controls">
                    <span class="whatsapp-reminders-page__order"><x-filament::icon icon="heroicon-o-bars-arrow-down" aria-hidden="true" />Newest first</span>
                    <label class="whatsapp-reminders-page__per-page">
                        <span>Per page</span>
                        <select wire:model.live="perPage" aria-label="Messages per page">
                            @foreach (WhatsAppMessages::perPageOptions() as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>

            <div class="whatsapp-reminders-page__table-section tl-loading-table-anchor">
                <x-loading.table-overlay :target="$loadingTargets" />

                @if ($rows->isEmpty())
                    @if ($this->hasActiveFilters())
                        <x-ui.empty-state
                            title="No messages match these filters"
                            description="Try another search, a longer period, or clear the filters."
                            icon="chat-bubble-left-right"
                        />
                    @else
                        <x-ui.empty-state
                            title="No messages yet"
                            description="WhatsApp messages sent in this period will appear here."
                            icon="chat-bubble-left-right"
                        />
                    @endif
                @else
                    <div class="whatsapp-reminders-page__table-wrap" role="region" aria-label="Messages table" tabindex="0">
                        <table class="whatsapp-reminders-page__table">
                            <caption class="whatsapp-reminders-page__sr-only">WhatsApp messages, newest first. Open View for the details and timeline.</caption>
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col">Sent</th>
                                    <th scope="col">From</th>
                                    <th scope="col">To</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">About</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Last update</th>
                                    <th scope="col">Reason</th>
                                    <th scope="col"><span class="whatsapp-reminders-page__sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    @php($rowNumber = (($rows->currentPage() - 1) * $rows->perPage()) + $loop->index + 1)
                                    <tr wire:key="whatsapp-message-{{ $row['id'] }}" @class(['whatsapp-reminders-page__row--problem' => $row['is_problem']])>
                                        <td data-label="#" class="whatsapp-reminders-page__row-number">{{ number_format($rowNumber) }}</td>
                                        <td data-label="Sent">
                                            <time datetime="{{ $row['sent_iso'] }}" class="whatsapp-reminders-page__nowrap" title="{{ $row['sent_label'] }}">{{ $row['sent_date'] }}, {{ $row['sent_time'] }}</time>
                                            <small>{{ $row['sent_relative'] }}</small>
                                        </td>
                                        <td data-label="From">
                                            <span class="whatsapp-reminders-page__primary">{{ $row['from_name'] }}</span>
                                            @if ($row['from_note'] !== '')
                                                <small>{{ $row['from_note'] }}</small>
                                            @endif
                                        </td>
                                        <td data-label="To">
                                            <span class="whatsapp-reminders-page__primary">
                                                {{ $row['to_name'] }}
                                                @if ($row['is_guardian'])
                                                    <span class="whatsapp-reminders-page__tag">Guardian</span>
                                                @endif
                                            </span>
                                            @if ($row['to_note'] !== '')
                                                <small>{{ $row['to_note'] }}</small>
                                            @endif
                                        </td>
                                        <td data-label="Type">
                                            <span @class(['whatsapp-reminders-page__template', 'whatsapp-reminders-page__template--private' => $row['is_private']])>{{ $row['type_label'] }}</span>
                                        </td>
                                        <td data-label="About">
                                            @if ($row['about_label'] !== null)
                                                <span class="whatsapp-reminders-page__primary">{{ $row['about_label'] }}</span>
                                                <small>{{ $row['about_note'] }}</small>
                                            @else
                                                <span class="whatsapp-reminders-page__muted">—</span>
                                            @endif
                                        </td>
                                        <td data-label="Status">
                                            <div class="whatsapp-reminders-page__status">
                                                <span class="whatsapp-reminders-page__badge whatsapp-reminders-page__badge--{{ $row['status_tone'] }}">
                                                    <x-filament::icon :icon="$statusIcons[$row['status']] ?? 'heroicon-m-clock'" aria-hidden="true" />
                                                    {{ $row['status_label'] }}
                                                </span>
                                                @php($stepsReached = $row['progress'])
                                                <ol class="whatsapp-reminders-page__progress" aria-label="Progress: {{ $stepsReached }} of 3 steps (sent, delivered, read)" title="Sent, Delivered, Read">
                                                    @foreach (['Sent', 'Delivered', 'Read'] as $index => $step)
                                                        <li @class(['whatsapp-reminders-page__progress-step--done' => $stepsReached > $index, 'whatsapp-reminders-page__progress-step--failed' => $row['status'] === 'failed' && $index === 0])><span class="whatsapp-reminders-page__sr-only">{{ $step }}{{ $stepsReached > $index ? ', reached' : '' }}</span></li>
                                                    @endforeach
                                                    @if ($stepsReached > 0)
                                                        <li class="whatsapp-reminders-page__progress-caption" aria-hidden="true">{{ $stepsReached }}/3</li>
                                                    @endif
                                                </ol>
                                                @if ($row['is_backfill'])
                                                    <span class="whatsapp-reminders-page__tag whatsapp-reminders-page__tag--muted" title="Recorded from older records by whatsapp:backfill-log">Older record</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td data-label="Last update">
                                            @if ($row['last_update_label'] !== null)
                                                <time datetime="{{ $row['last_update_iso'] }}">{{ $row['last_update_label'] }}</time>
                                            @else
                                                <span class="whatsapp-reminders-page__muted">Not recorded</span>
                                            @endif
                                        </td>
                                        <td data-label="Reason" @class(['whatsapp-reminders-page__cell--empty' => $row['reason'] === null])>
                                            @if ($row['reason'] !== null)
                                                <span class="whatsapp-reminders-page__reason">{{ $row['reason'] }}</span>
                                            @endif
                                        </td>
                                        <td data-label="Details" class="whatsapp-reminders-page__row-action">
                                            <button
                                                type="button"
                                                class="whatsapp-reminders-page__button"
                                                x-on:click="openDetail(@js($row['id']))"
                                                aria-label="View message to {{ $row['to_name'] }}"
                                            >View</button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <nav class="whatsapp-reminders-page__pagination" aria-label="Messages pagination">
                        <p aria-live="polite">Showing {{ number_format($rows->firstItem()) }} to {{ number_format($rows->lastItem()) }} of {{ number_format($rows->total()) }} messages</p>
                        @if ($rows->hasPages())
                            <div class="whatsapp-reminders-page__pagination-controls">
                                <button type="button" wire:click="goToMessagesPage({{ max(1, $currentPage - 1) }})" @disabled($rows->onFirstPage()) aria-label="Previous page">Previous</button>
                                @foreach ($pages as $page)
                                    <button type="button" wire:click="goToMessagesPage({{ $page }})" @if ($page === $currentPage) aria-current="page" @endif>{{ $page }}</button>
                                @endforeach
                                <button type="button" wire:click="goToMessagesPage({{ min($lastPage, $currentPage + 1) }})" @disabled(! $rows->hasMorePages()) aria-label="Next page">Next</button>
                            </div>
                        @endif
                    </nav>
                @endif
            </div>
        </section>

        <div wire:ignore>
            @include('filament.admin.pages.partials.whatsapp-message-details-modal')
        </div>
    </div>
</x-filament::page>
