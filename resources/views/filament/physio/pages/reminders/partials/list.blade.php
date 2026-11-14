{{--
    One tab of the Reminders page: patient search, status filters, the reminder rows, and pages.
    Past rows are compact (chip, progress bar, latest event) and open the full tracker below.
    Upcoming rows are grouped by appointment day and say when a scheduled reminder goes out.
    @var string $tab  upcoming | past
    @var string $emptyState  upcoming | past | range | search | filter
    @var list<array{value: string, label: string, active: bool}> $ranges  Past date range buttons ([] on Upcoming)
    @var string|null $rangeLabel  the limited Past range in force ("Last 7 days"), else null
    @var list<array{value: string, label: string, count: int|null, active: bool, alert: bool, warn: bool}> $filters
    @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \App\Domains\Appointments\DTO\TherapistReminderRowData> $rows
--}}
@php
    $isPast = $tab === 'past';
    $currentPage = $rows->currentPage();
    $lastPage = $rows->lastPage();
    $windowStart = max(1, min($currentPage - 2, $lastPage - 4));
    $windowEnd = min($lastPage, $windowStart + 4);
    $pages = $lastPage > 1 ? range($windowStart, $windowEnd) : [];
    $previousDay = null;
@endphp

<section class="rm-panel" data-view="{{ $tab }}" aria-label="{{ $isPast ? 'Past reminders' : 'Upcoming reminders' }}">
    <div class="rm-toolbar">
        <div class="rm-search" role="search">
            <label class="rm-sr-only" for="rm-search">Search by patient name</label>
            <x-filament::icon icon="heroicon-o-magnifying-glass" class="rm-search__icon" aria-hidden="true" />
            <input id="rm-search" type="search" dir="auto" maxlength="100" placeholder="Search by patient name" wire:model.live.debounce.400ms="search">
        </div>

        @if ($ranges !== [])
            @include('filament.physio.pages.reminders.partials.range', ['ranges' => $ranges])
        @endif

        @if ($filters !== [])
            @include('filament.physio.pages.reminders.partials.filters', ['filters' => $filters])
        @endif
    </div>

    <div class="rm-table-section tl-loading-table-anchor">
        <x-loading.table-overlay target="setTab,setStatus,setRange,goToPage,clearSearch,search" />

        @if ($rows->isEmpty())
            @include('filament.physio.pages.reminders.partials.empty-state', ['state' => $emptyState, 'rangeLabel' => $rangeLabel])
        @else
            <div class="rm-table-wrap">
                <table class="rm-table">
                    <caption class="rm-sr-only">{{ $isPast ? 'Reminders for past appointments, newest first.' : 'Reminders for upcoming appointments, soonest first, by day.' }}</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="rm-col-patient">Patient</th>
                            <th scope="col" class="rm-col-appt">Appointment</th>
                            <th scope="col" class="rm-col-status" aria-describedby="rm-read-note">Status</th>
                        </tr>
                    </thead>

                    @foreach ($rows as $row)
                        @if (! $isPast && $row->dayKey !== null && $row->dayKey !== $previousDay)
                            @php $previousDay = $row->dayKey; @endphp
                            <tbody class="rm-group" wire:key="rm-day-{{ $row->dayKey }}">
                                <tr>
                                    <th colspan="3" scope="colgroup">{{ $row->dayLabel }}</th>
                                </tr>
                            </tbody>
                        @endif

                        <tbody class="rm-item" wire:key="rm-{{ $row->rowKey }}" @if ($isPast) x-data="{ open: false }" @endif>
                            <tr class="rm-row">
                                <td class="rm-cell-patient">
                                    @if ($row->patientUrl !== null)
                                        <a class="rm-name" dir="auto" href="{{ $row->patientUrl }}" wire:navigate><bdi>{{ $row->patientName }}</bdi></a>
                                    @else
                                        <span class="rm-name" dir="auto"><bdi>{{ $row->patientName }}</bdi></span>
                                    @endif
                                </td>
                                <td class="rm-cell-appt">
                                    <span class="rm-nowrap">{{ $isPast ? $row->appointmentLabel : ($row->appointmentTimeLabel !== '' ? $row->appointmentTimeLabel : $row->appointmentLabel) }}</span>
                                    <small class="rm-muted" dir="auto">{{ $row->locationLabel }}</small>
                                </td>
                                <td class="rm-cell-status">
                                    <div class="rm-status">
                                        <span class="rm-chip rm-chip--{{ $row->label->tone() }}" data-label-key="{{ $row->label->value }}">{{ $row->label->label() }}</span>
                                        @php $latest = $row->sendsAtLabel ?? $row->latestEventLabel; @endphp
                                        @if ($isPast || $latest !== null)
                                            <span class="rm-meta">
                                                @if ($isPast)
                                                    @include('filament.physio.pages.reminders.partials.progress', ['progress' => $row->progress, 'label' => $row->label])
                                                @endif
                                                @if ($latest !== null)
                                                    <span class="rm-latest">{{ $latest }}</span>
                                                @endif
                                            </span>
                                        @endif
                                        @if ($isPast)
                                            <button
                                                type="button"
                                                class="rm-toggle"
                                                aria-expanded="false"
                                                x-bind:aria-expanded="open.toString()"
                                                aria-controls="rm-detail-{{ $row->rowKey }}"
                                                x-on:click="open = ! open"
                                                aria-label="Timeline for {{ $row->patientName }}"
                                            >
                                                <x-filament::icon icon="heroicon-m-chevron-down" class="rm-toggle__icon" aria-hidden="true" />
                                            </button>
                                        @endif
                                        @if ($row->hint !== null)
                                            <div class="rm-alert rm-alert--{{ $row->label->tone() }}">
                                                <p class="rm-hint">{{ $row->hint }}</p>
                                                @if ($row->patientUrl !== null)
                                                    <a class="rm-action" href="{{ $row->patientUrl }}" wire:navigate>Open patient</a>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @if ($isPast)
                                <tr class="rm-detail" id="rm-detail-{{ $row->rowKey }}" x-show="open" x-cloak>
                                    <td colspan="3">
                                        @include('filament.physio.pages.reminders.partials.tracker', ['steps' => $row->steps])
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    @endforeach
                </table>
            </div>

            <p class="rm-note" id="rm-read-note">
                <x-filament::icon icon="heroicon-o-information-circle" class="rm-note__icon" aria-hidden="true" />
                <span>WhatsApp only reports reads when the patient has read receipts on. Delivered can be the final step.</span>
            </p>

            <nav class="rm-pagination" aria-label="Reminder pages">
                <p aria-live="polite">Showing {{ number_format($rows->firstItem()) }} to {{ number_format($rows->lastItem()) }} of {{ number_format($rows->total()) }} reminders</p>
                @if ($rows->hasPages())
                    <div class="rm-pagination__controls">
                        <button type="button" wire:click="goToPage({{ max(1, $currentPage - 1) }})" @disabled($rows->onFirstPage()) aria-label="Previous page">Previous</button>
                        @foreach ($pages as $pageNumber)
                            <button type="button" wire:click="goToPage({{ $pageNumber }})" @if ($pageNumber === $currentPage) aria-current="page" @endif>{{ $pageNumber }}</button>
                        @endforeach
                        <button type="button" wire:click="goToPage({{ min($lastPage, $currentPage + 1) }})" @disabled(! $rows->hasMorePages()) aria-label="Next page">Next</button>
                    </div>
                @endif
            </nav>
        @endif
    </div>
</section>
