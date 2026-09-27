<x-filament::page>
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/analytics.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/analytics.css')) }}">
    @endpush
<div class="analytics-page" x-data="{ chartsBooting: true }" x-on:theralink-analytics-charts-mounted.window="chartsBooting = false">
        @php
            $canStatCards = ($metricAccess['stat_cards'] ?? false) && $statCards !== null;
            $canSessionStatus = (bool) ($metricAccess['session_status_breakdown'] ?? false);
            $canCasesOpenedClosed = (bool) ($metricAccess['case_opened_closed'] ?? false);
            $canPeakHours = (bool) ($metricAccess['session_peak_hours'] ?? false);
            $canBodyAreas = (bool) ($metricAccess['case_body_areas'] ?? false);
            $canCaseSeverity = (bool) ($metricAccess['case_severity'] ?? false);
            $canCaseCompletionRate = ($metricAccess['case_completion_rate'] ?? false) && $caseCompletionRate !== null;
            $canBusiestDays = (bool) ($metricAccess['session_busiest_days'] ?? false);
            $canInactivePatients = ($metricAccess['inactive_patients_list'] ?? false) && $inactivePatients !== null;
            $exportsEnabled = $this->analyticsExportsEnabled();
            $upgradePlan = $this->analyticsUpgradePlanLabel();
            $bookedVsCompleted = $chartPayload['bookedVsCompleted'] ?? ['has_data' => false];
            $appointmentStatus = $chartPayload['appointmentStatus'] ?? ['has_data' => false];
            $casesOpenedVsClosed = $chartPayload['casesOpenedVsClosed'] ?? ['has_data' => false];
            $peakHours = $chartPayload['peakHours'] ?? ['has_data' => false];
            $bodyAreas = $chartPayload['bodyAreas'] ?? ['has_data' => false];
            $caseSeverity = $chartPayload['caseSeverity'] ?? ['has_data' => false];
            $busiestDays = $chartPayload['busiestDays'] ?? ['has_data' => false];
            $canRemindersSent = ($metricAccess[\App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate::REMINDERS_SENT] ?? false) && $remindersSent !== null;
            $remindersSentSeries = $chartPayload['remindersSent'] ?? ['has_data' => false];
            $chartsReady = $chartsLoaded === true;
        @endphp
        <header class="analytics-page__header">
            <div>
                <h1 class="analytics-page__title">Analytics</h1>
                <p class="analytics-page__subtitle">Track sessions, caseload trends, and clinical insights for your practice.</p>
            </div>
            <div class="analytics-page__header-actions">
                @if ($exportsEnabled)
                    <x-physio.export-form
                        route="filament.physio.exports.analytics.pdf"
                        :fields="array_filter([
                            'period' => $period,
                            'date_from' => $dateFrom !== '' ? $dateFrom : null,
                            'date_to' => $dateTo !== '' ? $dateTo : null,
                        ])"
                        icon="file-text"
                        label="Export PDF"
                    />
                    <x-physio.export-form
                        route="filament.physio.exports.analytics.xlsx"
                        :fields="array_filter([
                            'period' => $period,
                            'date_from' => $dateFrom !== '' ? $dateFrom : null,
                            'date_to' => $dateTo !== '' ? $dateTo : null,
                        ])"
                        label="Export Excel"
                    />
                @else
                    <span
                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit analytics-export-btn--locked"
                        aria-disabled="true"
                        title="Available on {{ $upgradePlan }} plan"
                    >
                        <x-ui.icon name="file-text" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">Export PDF</span>
                    </span>
                    <span
                        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit analytics-export-btn--locked"
                        aria-disabled="true"
                        title="Available on {{ $upgradePlan }} plan"
                    >
                        <x-ui.icon name="download" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">Export Excel</span>
                    </span>
                @endif
            </div>
        </header>

        {{-- Toolbar --}}
        <div class="analytics-card analytics-toolbar">
            <div class="analytics-toolbar__groups">
                <div class="analytics-filter-group">
                    <span class="analytics-filter-group__label">Period</span>
                    <div class="analytics-period-pills">
                        <button
                            type="button"
                            class="{{ $period === 'weekly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                            wire:click="setPeriod('weekly')"
                        >Weekly</button>
                        <button
                            type="button"
                            class="{{ $period === 'monthly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                            wire:click="setPeriod('monthly')"
                        >Monthly</button>
                        <button
                            type="button"
                            class="{{ $period === 'yearly' && blank($dateFrom) && blank($dateTo) ? 'is-active' : '' }}"
                            wire:click="setPeriod('yearly')"
                        >Yearly</button>
                    </div>
                </div>

                <div class="analytics-filter-group analytics-filter-group--date">
                    <label for="analytics-date-from">Date range</label>
                    <input type="date" id="analytics-date-from" wire:model.live="dateFrom" aria-label="From date">
                    <span class="date-to">to</span>
                    <input type="date" id="analytics-date-to" wire:model.live="dateTo" aria-label="To date">
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--primary pcd-btn--section-edit pcd-btn--compact analytics-date-range__apply"
                        wire:click="applyFilters"
                        @disabled(! $this->canApplyCustomDateRange())
                        wire:loading.attr="disabled"
                        wire:target="applyFilters"
                    >
                        <x-loading.busy-button wire-target="applyFilters" idle-label="Apply" busy-label="Applying…" />
                    </button>
                    @if (! blank($dateFrom) && ! blank($dateTo))
                        <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--section-edit pcd-btn--compact" wire:click="clearDateRange" aria-label="Clear date range">
                            <span class="pcd-btn__label">Clear</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- Stat cards --}}
        <div class="analytics-stat-grid-wrapper tl-stat-skeleton-anchor">
            <x-loading.stat-grid-skeleton
                class="tl-stat-skeleton-overlay"
                wire:loading
                wire:target="setPeriod, applyFilters, clearDateRange"
                :count="4"
            />
            <div @class(['analytics-stat-grid', 'analytics-stat-grid--five' => $canRemindersSent, 'is-locked-preview' => ! $canStatCards])>
                <div class="analytics-card analytics-stat-card">
                    <div class="analytics-stat-icon analytics-stat-icon--calendar">
                        <x-ui.icon name="calendar-check" class="analytics-stat-icon__svg" aria-hidden="true" />
                    </div>
                    <div>
                        <p class="analytics-stat-label">Sessions completed</p>
                        <p class="analytics-stat-value">{{ $statCards['sessions_completed'] ?? 0 }}</p>
                        <p class="analytics-stat-trend {{ ($statCards['sessions_completed_trend_up'] ?? true) ? 'analytics-stat-trend--up' : 'analytics-stat-trend--down' }}">
                            {{ $statCards['sessions_completed_trend'] ?? '0' }}
                        </p>
                    </div>
                </div>
                <div class="analytics-card analytics-stat-card">
                    <div class="analytics-stat-icon analytics-stat-icon--patients">
                        <x-ui.icon name="users" class="analytics-stat-icon__svg" aria-hidden="true" />
                    </div>
                    <div>
                        <p class="analytics-stat-label">Active patients</p>
                        <p class="analytics-stat-value">{{ $statCards['active_patients'] ?? 0 }}</p>
                        <p class="analytics-stat-trend {{ ($statCards['active_patients_trend_up'] ?? true) ? 'analytics-stat-trend--up' : 'analytics-stat-trend--down' }}">
                            {{ $statCards['active_patients_trend'] ?? '0' }}
                        </p>
                    </div>
                </div>
                <div class="analytics-card analytics-stat-card">
                    <div class="analytics-stat-icon analytics-stat-icon--new-patients">
                        <x-ui.icon name="user-plus" class="analytics-stat-icon__svg" aria-hidden="true" />
                    </div>
                    <div>
                        <p class="analytics-stat-label">New patients</p>
                        <p class="analytics-stat-value">{{ $statCards['new_patients'] ?? 0 }}</p>
                        <p class="analytics-stat-trend {{ ($statCards['new_patients_trend_up'] ?? true) ? 'analytics-stat-trend--up' : 'analytics-stat-trend--down' }}">
                            {{ $statCards['new_patients_trend'] ?? '0' }}
                        </p>
                    </div>
                </div>
                <div class="analytics-card analytics-stat-card">
                    <div class="analytics-stat-icon analytics-stat-icon--sessions-week">
                        <x-ui.icon name="calendar-days" class="analytics-stat-icon__svg" aria-hidden="true" />
                    </div>
                    <div>
                        @php
                            $sessionsPeriodLabel = match (true) {
                                filled($dateFrom) && filled($dateTo) => 'Sessions in period',
                                $period === 'weekly' => 'Sessions this week',
                                $period === 'yearly' => 'Sessions this year',
                                default => 'Sessions this month',
                            };
                        @endphp
                        <p class="analytics-stat-label">{{ $sessionsPeriodLabel }}</p>
                        <p class="analytics-stat-value">{{ $statCards['sessions_in_period'] ?? $statCards['sessions_this_week'] ?? 0 }}</p>
                        <p class="analytics-stat-trend {{ ($statCards['sessions_in_period_trend_up'] ?? $statCards['sessions_this_week_trend_up'] ?? true) ? 'analytics-stat-trend--up' : 'analytics-stat-trend--down' }}">
                            {{ $statCards['sessions_in_period_trend'] ?? $statCards['sessions_this_week_trend'] ?? '0' }}
                        </p>
                    </div>
                </div>
                @if ($canRemindersSent)
                    <div class="analytics-card analytics-stat-card analytics-stat-card--reminders">
                        <div class="analytics-stat-icon analytics-stat-icon--reminders">
                            <x-ui.icon name="bell" class="analytics-stat-icon__svg" aria-hidden="true" />
                        </div>
                        <div>
                            <p class="analytics-stat-label">
                                Reminders sent
                                <span class="analytics-info-tip">
                                    <button
                                        type="button"
                                        class="analytics-info-tip__trigger"
                                        aria-label="About reminders sent"
                                        aria-describedby="analytics-reminders-sent-tip"
                                    >
                                        <x-ui.icon name="information-circle" class="analytics-info-tip__icon" aria-hidden="true" />
                                    </button>
                                    <span id="analytics-reminders-sent-tip" role="tooltip" class="analytics-info-tip__bubble">
                                        WhatsApp reminders handed to the provider for appointments in this period. Delivery to the patient's phone is not tracked yet.
                                    </span>
                                </span>
                            </p>
                            <p class="analytics-stat-value">{{ $remindersSent['count'] ?? 0 }}</p>
                            <p class="analytics-stat-trend {{ ($remindersSent['trend_up'] ?? true) ? 'analytics-stat-trend--up' : 'analytics-stat-trend--down' }}">
                                {{ $remindersSent['trend'] ?? '0' }}
                            </p>
                        </div>
                    </div>
                @endif
            </div>
            @unless ($canStatCards)
                @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $upgradePlan, 'height' => 120])
            @endunless
        </div>

        {{-- Key insight --}}
        @if (filled($keyInsight['message'] ?? null))
            <div class="analytics-insight">
                <span class="analytics-insight-dot" aria-hidden="true"></span>
                <p class="analytics-insight-text">
                    <strong>Key insight</strong> — {{ $keyInsight['message'] }}
                </p>
            </div>
        @endif

        <div class="analytics-charts-region tl-chart-skeleton-anchor">
            <x-loading.section-overlay
                alpine-show="chartsBooting"
                variant="skeleton"
                class="tl-chart-skeleton-overlay"
            />
            <x-loading.section-overlay
                variant="skeleton"
                class="tl-chart-skeleton-overlay"
                wire:loading
                wire:target="setPeriod, applyFilters, clearDateRange"
            />

        {{-- Section 1: Appointments booked vs completed + Appointment status --}}
        <div class="analytics-two-col">
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Performance trend</span>
                <h2 class="analytics-chart-title">Appointments booked vs completed</h2>
                <p class="analytics-chart-context">Based on appointment dates in the selected period</p>
                <div class="analytics-legend">
                    <span class="analytics-legend-item">
                        <span class="analytics-legend-swatch bg-[#1a6b9e]"></span> Booked
                    </span>
                    <span class="analytics-legend-sep">·</span>
                    <span class="analytics-legend-item">
                        <span class="analytics-legend-swatch bg-[#155a7f]"></span> Completed
                    </span>
                </div>
                @if ($chartsReady && ($bookedVsCompleted['has_data'] ?? false))
                    <div
                        class="analytics-chart-wrap h-[220px]"
                        wire:key="chart-booked-{{ $chartsRevision }}"
                    >
                        <canvas id="chart-booked-vs-completed" wire:ignore></canvas>
                    </div>
                @else
                    @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 220, 'icon' => 'calendar-off'])
                @endif
            </div>
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Session mix</span>
                <h2 class="analytics-chart-title">Appointment status</h2>
                <p class="analytics-chart-context">Based on appointment dates in the selected period</p>
                @if ($canSessionStatus)
                    @if ($chartsReady && ($appointmentStatus['has_data'] ?? false))
                        <div
                            class="analytics-chart-wrap h-[160px]"
                            wire:key="chart-status-{{ $chartsRevision }}"
                        >
                            <canvas id="chart-appointment-status" wire:ignore></canvas>
                        </div>
                        <div class="analytics-legend analytics-legend--center">
                            @foreach ($appointmentStatus['legend'] ?? [] as $item)
                                @if (! $loop->first)
                                    <span class="analytics-legend-sep">·</span>
                                @endif
                                <span class="analytics-legend-item">
                                    <span class="analytics-legend-swatch analytics-legend-swatch--round" style="background:{{ $item['color'] }};"></span>
                                    {{ ($item['label'] ?? '') === 'No-show' ? 'Missed' : ($item['label'] ?? '') }} {{ $item['pct'] }}%
                                </span>
                            @endforeach
                        </div>
                    @else
                        @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 160, 'icon' => 'chart-donut-off'])
                    @endif
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $upgradePlan, 'height' => 160])
                @endif
            </div>
        </div>

        @if ($canRemindersSent)
            <div class="analytics-card analytics-chart-card analytics-reminders-card">
                <span class="analytics-eyebrow">Patient reminders</span>
                <h2 class="analytics-chart-title">WhatsApp reminders sent</h2>
                <p class="analytics-chart-context">Counted on the appointment date, not the day the reminder went out</p>
                <div class="analytics-legend">
                    <span class="analytics-legend-item">
                        <span class="analytics-legend-swatch analytics-legend-swatch--reminders"></span> Reminders sent
                    </span>
                </div>
                @if ($chartsReady && ($remindersSentSeries['has_data'] ?? false))
                    <div
                        class="analytics-chart-wrap analytics-chart-wrap--reminders"
                        wire:key="chart-reminders-{{ $chartsRevision }}"
                    >
                        <canvas id="chart-reminders-sent" wire:ignore></canvas>
                    </div>
                @else
                    @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 200, 'icon' => 'calendar-off'])
                @endif
            </div>
        @endif

        {{-- Section 2: Cases opened vs closed + Peak hours --}}
        <div class="analytics-two-col analytics-two-col--equal">
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Caseload</span>
                <h2 class="analytics-chart-title">Cases opened vs closed</h2>
                <p class="analytics-chart-context">Based on case open and close dates — may differ from appointment activity below</p>
                @if ($canCasesOpenedClosed)
                    <div class="analytics-legend">
                        <span class="analytics-legend-item">
                            <span class="analytics-legend-swatch bg-[#155a7f]"></span> Opened
                        </span>
                        <span class="analytics-legend-sep">·</span>
                        <span class="analytics-legend-item">
                            <span class="analytics-legend-swatch bg-[#1a6b9e]"></span> Closed
                        </span>
                    </div>
                    @if ($chartsReady && ($casesOpenedVsClosed['has_data'] ?? false))
                        <div
                            class="analytics-chart-wrap h-[200px]"
                            wire:key="chart-cases-{{ $chartsRevision }}"
                        >
                            <canvas id="chart-cases-opened-closed" wire:ignore></canvas>
                        </div>
                    @else
                        @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 200, 'icon' => 'folder-off'])
                    @endif
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $upgradePlan, 'height' => 200])
                @endif
            </div>
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Capacity</span>
                <h2 class="analytics-chart-title">Peak appointment hours</h2>
                <p class="analytics-chart-context">Based on scheduled appointment start times</p>
                @if ($canPeakHours)
                    @if ($chartsReady && ($peakHours['has_data'] ?? false))
                        <div
                            class="analytics-peak-chart-wrap"
                            wire:key="chart-peak-{{ $chartsRevision }}"
                        >
                            <canvas id="chart-peak-hours" wire:ignore></canvas>
                            {{-- HTML overlay: canvas fillText inherits Chart.js ctx transforms and can paint flipped glyphs --}}
                            <span
                                id="analytics-peak-label"
                                class="analytics-peak-label"
                                hidden
                                aria-hidden="true"
                            >Peak</span>
                        </div>
                    @else
                        @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 220, 'icon' => 'clock-off'])
                    @endif
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $upgradePlan, 'height' => 220])
                @endif
            </div>
        </div>

        {{-- Section 3: Clinical row --}}
        <div class="analytics-three-col">
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Clinical insights</span>
                <h2 class="analytics-chart-title">Body areas treated</h2>
                <p class="analytics-chart-context">Based on completed session body areas — independent of appointment scheduling</p>
                @if ($canBodyAreas)
                    @if ($chartsReady && ($bodyAreas['has_data'] ?? false))
                        <div
                            class="analytics-chart-wrap h-[220px]"
                            wire:key="chart-body-{{ $chartsRevision }}"
                        >
                            <canvas id="chart-body-areas" wire:ignore></canvas>
                        </div>
                    @else
                        @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 220, 'icon' => 'body-scan'])
                    @endif
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $upgradePlan, 'height' => 220])
                @endif
            </div>
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Clinical insights</span>
                <h2 class="analytics-chart-title">Case severity</h2>
                @if ($canCaseSeverity)
                    @if ($chartsReady && ($caseSeverity['has_data'] ?? false))
                        <div
                            class="analytics-chart-wrap h-[160px]"
                            wire:key="chart-severity-{{ $chartsRevision }}"
                        >
                            <canvas id="chart-case-severity" wire:ignore></canvas>
                        </div>
                    @else
                        @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 160, 'icon' => 'chart-pie-off'])
                    @endif
                    <div class="analytics-legend analytics-legend--center">
                        @foreach ($caseSeverity['legend'] ?? [] as $item)
                            @if (! $loop->first)
                                <span class="analytics-legend-sep">·</span>
                            @endif
                            <span class="analytics-legend-item">
                                <span class="analytics-legend-swatch analytics-legend-swatch--round" style="background:{{ $item['color'] }};"></span>
                                {{ $item['label'] }} {{ $item['pct'] }}%
                            </span>
                        @endforeach
                    </div>
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $upgradePlan, 'height' => 160])
                @endif
            </div>
            <div
                class="analytics-card analytics-chart-card analytics-case-completion-card"
                wire:key="case-completion-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ $caseCompletionRate['closed_this_period'] ?? 0 }}-{{ $caseCompletionRate['trend'] ?? 0 }}"
            >
                <span class="analytics-eyebrow">Clinical insights</span>
                <h2 class="analytics-chart-title">Case completion rate</h2>
                @if ($canCaseCompletionRate)
                    @if (filled($caseCompletionRate['period_range'] ?? null))
                        <p class="analytics-case-completion-period">{{ $caseCompletionRate['period_range'] }}</p>
                    @endif
                    <p class="analytics-case-completion-rate-value">{{ number_format((float) ($caseCompletionRate['rate'] ?? 0), 1) }}%</p>
                    <p class="analytics-case-completion-rate-caption">Completion rate</p>
                    <p class="analytics-case-completion-counts">
                        {{ $caseCompletionRate['closed_this_period'] ?? 0 }} of {{ $caseCompletionRate['caseload_in_period'] ?? 0 }} cases closed
                    </p>
                    <p class="analytics-case-completion-active">
                        {{ $caseCompletionRate['total_active'] ?? 0 }} currently active
                    </p>
                    <span
                        class="analytics-case-completion-trend-chip {{ ($caseCompletionRate['trend_positive'] ?? false) ? 'analytics-case-completion-trend-chip--up' : (($caseCompletionRate['trend_negative'] ?? false) ? 'analytics-case-completion-trend-chip--down' : 'analytics-case-completion-trend-chip--neutral') }}"
                    >
                        @if ($caseCompletionRate['trend_positive'] ?? false)
                            <x-ui.icon name="trending-up" class="analytics-case-completion-trend-chip__icon" aria-hidden="true" />
                        @elseif ($caseCompletionRate['trend_negative'] ?? false)
                            <x-ui.icon name="trending-down" class="analytics-case-completion-trend-chip__icon" aria-hidden="true" />
                        @endif
                        <span>{{ $caseCompletionRate['trend_display'] ?? (($caseCompletionRate['trend_label'] ?? '0').' vs previous period') }}</span>
                    </span>
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $upgradePlan, 'height' => 180])
                @endif
            </div>
        </div>

        {{-- Section 4: Busiest days + Inactive patients --}}
        <div class="analytics-two-col analytics-two-col--equal">
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Scheduling</span>
                <h2 class="analytics-chart-title">Busiest days of the week</h2>
                <p class="analytics-chart-context">Based on scheduled appointment dates</p>
                @if ($canBusiestDays)
                    @if ($chartsReady && ($busiestDays['has_data'] ?? false))
                        <div
                            class="analytics-chart-wrap h-[200px]"
                            wire:key="chart-busiest-{{ $chartsRevision }}"
                        >
                            <canvas id="chart-busiest-days" wire:ignore></canvas>
                        </div>
                    @else
                        @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 200, 'icon' => 'calendar-off'])
                    @endif
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $upgradePlan, 'height' => 200])
                @endif
            </div>
            <div class="analytics-card analytics-chart-card analytics-inactive-card">
                <span class="analytics-eyebrow">Patient activity</span>
                <div class="analytics-inactive-header">
                    <h2 class="analytics-chart-title">Inactive patients</h2>
                    @if ($canInactivePatients && ($inactivePatients['flagged_count'] ?? 0) > 0)
                        <div class="analytics-inactive-header-actions">
                            <span class="analytics-flag-badge">{{ $inactivePatients['flagged_count'] }} flagged</span>
                            @if ($exportsEnabled)
                                <x-physio.export-form
                                    route="filament.physio.exports.inactive-patients"
                                    label="Export"
                                    :compact="true"
                                />
                            @else
                                <span
                                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit pcd-btn--compact analytics-export-btn--locked"
                                    aria-disabled="true"
                                    title="Available on {{ $upgradePlan }} plan"
                                >
                                    <x-ui.icon name="download" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    <span class="pcd-btn__label">Export</span>
                                </span>
                            @endif
                        </div>
                    @endif
                </div>

                @if ($canInactivePatients)
                    <table class="analytics-table analytics-inactive-table analytics-inactive-table--header">
                        <thead>
                            <tr>
                                <th class="analytics-inactive-col-patient">Patient</th>
                                <th class="analytics-inactive-col-session">Last session</th>
                                <th class="analytics-inactive-col-days">Days inactive</th>
                                <th class="analytics-inactive-col-cases">Open cases</th>
                            </tr>
                        </thead>
                    </table>

                    <div class="analytics-inactive-scroll inactive-scroll">
                        <table class="analytics-table analytics-inactive-table">
                            <tbody>
                                @forelse ($inactivePatients['patients'] ?? [] as $patient)
                                    <tr wire:key="inactive-patient-{{ $patient['patient_id'] }}">
                                        <td class="analytics-inactive-col-patient">
                                            <div class="analytics-patient-cell">
                                                <span class="analytics-avatar">{{ $patient['initials'] }}</span>
                                                <span>{{ $patient['full_name'] }}</span>
                                            </div>
                                        </td>
                                        <td class="analytics-inactive-col-session">
                                            @if (filled($patient['last_session_date']))
                                                {{ $patient['last_session_date'] }}
                                            @else
                                                <span class="analytics-null">—</span>
                                            @endif
                                        </td>
                                        <td class="analytics-inactive-col-days">
                                            @php
                                                $days = (int) $patient['days_inactive'];
                                                $pillClass = $days > 35 ? 'analytics-pill--red' : 'analytics-pill--amber';
                                            @endphp
                                            <span class="analytics-pill {{ $pillClass }}">{{ $days }} days</span>
                                        </td>
                                        <td class="analytics-inactive-col-cases">
                                            @php
                                                $openCases = (int) ($patient['open_cases_count'] ?? 0);
                                            @endphp
                                            <span @class(['analytics-inactive-open-cases--muted' => $openCases === 0])>
                                                {{ $openCases }} open
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="analytics-inactive-empty">
                                            <x-ui.icon name="check-circle" class="analytics-inactive-empty__icon" aria-hidden="true" />
                                            <p>No inactive patients with open cases</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if (($inactivePatients['truncated'] ?? false) === true)
                        <p class="analytics-inactive-truncated-note">
                            Showing {{ count($inactivePatients['patients'] ?? []) }} of {{ $inactivePatients['flagged_count'] }} —
                            export for the full list.
                        </p>
                    @endif
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $upgradePlan, 'height' => 240])
                @endif
            </div>
        </div>{{-- /analytics-three-col --}}
        </div>{{-- /analytics-charts-region --}}
    </div>

    @php
        $embeddedChartPayload = $chartsReady
            ? ($chartPayload ?? [])
            : [
                'period' => $period,
                'dateFrom' => $dateFrom,
                'dateTo' => $dateTo,
                'bookedVsCompleted' => ['has_data' => false],
                'appointmentStatus' => ['has_data' => false],
                'casesOpenedVsClosed' => ['has_data' => false],
                'peakHours' => ['has_data' => false],
                'bodyAreas' => ['has_data' => false],
                'caseSeverity' => ['has_data' => false],
                'busiestDays' => ['has_data' => false],
                'remindersSent' => ['has_data' => false],
            ];
    @endphp
    <script
        type="application/json"
        id="analytics-chart-payload"
        wire:ignore
        wire:key="analytics-charts-{{ $chartsRevision }}"
    >
        @json($embeddedChartPayload)
    </script>

    <x-chart-js-script :dataAttributes="['analytics-chartjs' => '1']" async />
    @script
    <script nonce="{{ $cspNonce }}">
        (function () {
            var chartInstances = window.__theralinkAnalyticsChartInstances || {};
            window.__theralinkAnalyticsChartInstances = chartInstances;

            var axisGrid = { display: false };
            var yAxisLight = {
                beginAtZero: true,
                border: { display: false },
                grid: { color: 'rgba(0,0,0,0.06)', drawTicks: false },
                ticks: { padding: 6 },
            };
            var xAxisNoGrid = { grid: axisGrid, border: { display: false } };
            var basePlugins = { legend: { display: false }, title: { display: false } };

            function hidePeakLabel() {
                var label = document.getElementById('analytics-peak-label');
                if (label) {
                    label.hidden = true;
                    label.style.left = '';
                    label.style.top = '';
                }
            }

            function positionPeakLabel(chart, bar) {
                var label = document.getElementById('analytics-peak-label');
                var canvas = chart.canvas;
                if (!label || !canvas || !bar) {
                    hidePeakLabel();
                    return;
                }

                // Position with left/top only — never scale/rotate (avoids canvas ctx flip inheritance).
                label.hidden = false;
                label.style.transform = 'none';
                var width = label.offsetWidth;
                var height = label.offsetHeight;
                label.style.left = Math.round(canvas.offsetLeft + bar.x - (width / 2)) + 'px';
                label.style.top = Math.round(canvas.offsetTop + bar.y - 8 - height) + 'px';
            }

            var peakHoursLabelPlugin = {
                id: 'peakHoursLabel',
                afterDatasetsDraw: function (chart) {
                    if (chart.canvas.id !== 'chart-peak-hours') {
                        return;
                    }
                    var peakIndex = chart.options.plugins.peakHoursLabel.peakIndex;
                    if (peakIndex < 0) {
                        hidePeakLabel();
                        return;
                    }
                    var bar = chart.getDatasetMeta(0).data[peakIndex];
                    if (!bar) {
                        hidePeakLabel();
                        return;
                    }
                    positionPeakLabel(chart, bar);
                },
            };

            var pendingKeys = [];
            var idleHandle = null;
            var chartObserver = null;
            var chartDefaultsReady = false;

            function cancelIdleWork() {
                if (idleHandle === null) {
                    return;
                }
                if (typeof window.cancelIdleCallback === 'function') {
                    window.cancelIdleCallback(idleHandle);
                } else {
                    clearTimeout(idleHandle);
                }
                idleHandle = null;
            }

            function scheduleIdle(callback, options) {
                if (typeof window.requestIdleCallback === 'function') {
                    return window.requestIdleCallback(callback, options || { timeout: 500 });
                }

                return window.setTimeout(function () {
                    callback({
                        timeRemaining: function () {
                            return 16;
                        },
                        didTimeout: true,
                    });
                }, 32);
            }

            function destroyOneChart(key) {
                if (!chartInstances[key]) {
                    return;
                }
                chartInstances[key].destroy();
                delete chartInstances[key];
                if (key === 'peak') {
                    hidePeakLabel();
                }
            }

            function destroyCharts() {
                cancelIdleWork();
                pendingKeys = [];
                Object.keys(chartInstances).forEach(function (key) {
                    destroyOneChart(key);
                });
            }

            function disconnectChartObserver() {
                if (chartObserver) {
                    chartObserver.disconnect();
                    chartObserver = null;
                }
            }

            function peakBarBackgroundColor(ctx) {
                var data = ctx.chart.data.datasets[0].data;
                var value = ctx.parsed ? ctx.parsed.y : 0;
                var max = Math.max.apply(null, data.length ? data : [0]);
                var maxCount = data.filter(function (v) { return v === max; }).length;

                return value === max && maxCount === 1 && max > 0 ? '#f59e0b' : '#155a7f';
            }

            function createChartIfExists(canvasId, config) {
                var canvas = document.getElementById(canvasId);
                if (!canvas) {
                    return null;
                }

                return new Chart(canvas, config);
            }

            function toNumericSeries(values) {
                return (values || []).map(function (value) {
                    return Number(value) || 0;
                });
            }

            function buildBarDataset(label, values, color, sparse) {
                var dataset = {
                    label: label,
                    data: toNumericSeries(values),
                    backgroundColor: color,
                    borderRadius: 3,
                    borderSkipped: false,
                };

                if (sparse) {
                    dataset.maxBarThickness = 48;
                }

                return dataset;
            }

            function readChartPayload() {
                var el = document.getElementById('analytics-chart-payload');
                if (!el || !el.textContent) {
                    return {};
                }
                try {
                    return JSON.parse(el.textContent);
                } catch (e) {
                    return {};
                }
            }

            /**
             * One builder per canvas — mounted individually when visible + idle.
             * @type {Array<{key: string, canvasId: string, build: function(Object): (Object|null)}>}
             */
            var chartBuilders = [
                {
                    key: 'bookedVsCompleted',
                    canvasId: 'chart-booked-vs-completed',
                    build: function (payload) {
                        var bookedVsCompleted = payload.bookedVsCompleted || {};

                        return {
                            type: 'line',
                            data: {
                                labels: bookedVsCompleted.labels || [],
                                datasets: [
                                    {
                                        label: 'Booked',
                                        data: bookedVsCompleted.booked || [],
                                        borderColor: '#1a6b9e',
                                        backgroundColor: 'rgba(55,138,221,0.08)',
                                        fill: true,
                                        tension: 0.4,
                                        pointRadius: 3,
                                        borderWidth: 2,
                                    },
                                    {
                                        label: 'Completed',
                                        data: bookedVsCompleted.completed || [],
                                        borderColor: '#155a7f',
                                        backgroundColor: 'rgba(45,184,154,0.08)',
                                        fill: true,
                                        tension: 0.4,
                                        pointRadius: 3,
                                        borderWidth: 2,
                                    },
                                ],
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: { mode: 'index', intersect: false },
                                plugins: basePlugins,
                                scales: { x: xAxisNoGrid, y: yAxisLight },
                            },
                        };
                    },
                },
                {
                    key: 'remindersSent',
                    canvasId: 'chart-reminders-sent',
                    build: function (payload) {
                        var reminders = payload.remindersSent || {};

                        return {
                            type: 'line',
                            data: {
                                labels: reminders.labels || [],
                                datasets: [
                                    {
                                        label: 'Reminders sent',
                                        data: toNumericSeries(reminders.sent),
                                        borderColor: '#2db89a',
                                        backgroundColor: 'rgba(45,184,154,0.10)',
                                        fill: true,
                                        tension: 0.4,
                                        pointRadius: 3,
                                        borderWidth: 2,
                                    },
                                ],
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: { mode: 'index', intersect: false },
                                plugins: basePlugins,
                                scales: { x: xAxisNoGrid, y: yAxisLight },
                            },
                        };
                    },
                },
                {
                    key: 'status',
                    canvasId: 'chart-appointment-status',
                    build: function (payload) {
                        var appointmentStatus = payload.appointmentStatus || {};
                        var statusColors = ['#155a7f', '#e24b4a', '#d1d5db', '#1a6b9e'];

                        return {
                            type: 'doughnut',
                            data: {
                                datasets: [{
                                    data: appointmentStatus.donut_data || [],
                                    backgroundColor: statusColors,
                                    borderWidth: 0,
                                }],
                            },
                            options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: basePlugins },
                        };
                    },
                },
                {
                    key: 'cases',
                    canvasId: 'chart-cases-opened-closed',
                    build: function (payload) {
                        var cases = payload.casesOpenedVsClosed || {};
                        var casesSparse = cases.sparse === true;

                        return {
                            type: 'bar',
                            data: {
                                labels: cases.labels || [],
                                datasets: [
                                    buildBarDataset('Opened', cases.opened, '#155a7f', casesSparse),
                                    buildBarDataset('Closed', cases.closed, '#1a6b9e', casesSparse),
                                ],
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: basePlugins,
                                scales: { x: xAxisNoGrid, y: yAxisLight },
                            },
                        };
                    },
                },
                {
                    key: 'peak',
                    canvasId: 'chart-peak-hours',
                    build: function (payload) {
                        var peakHours = payload.peakHours || {};
                        var peakCounts = peakHours.counts || [];

                        return {
                            type: 'bar',
                            data: {
                                labels: peakHours.labels || [],
                                datasets: [{
                                    data: peakCounts,
                                    backgroundColor: peakBarBackgroundColor,
                                    borderRadius: 3,
                                    borderSkipped: false,
                                }],
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                layout: { padding: { top: 18 } },
                                plugins: {
                                    legend: basePlugins.legend,
                                    title: basePlugins.title,
                                    peakHoursLabel: { peakIndex: peakHours.peak_index ?? -1 },
                                },
                                scales: { x: xAxisNoGrid, y: yAxisLight },
                            },
                        };
                    },
                },
                {
                    key: 'body',
                    canvasId: 'chart-body-areas',
                    build: function (payload) {
                        var bodyAreas = payload.bodyAreas || {};

                        return {
                            type: 'bar',
                            data: {
                                labels: bodyAreas.labels || [],
                                datasets: [{
                                    data: bodyAreas.counts || [],
                                    backgroundColor: '#1a6b9e',
                                    borderRadius: 3,
                                    borderSkipped: false,
                                }],
                            },
                            options: {
                                indexAxis: 'y',
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: basePlugins,
                                scales: { x: yAxisLight, y: { grid: axisGrid, border: { display: false } } },
                            },
                        };
                    },
                },
                {
                    key: 'severity',
                    canvasId: 'chart-case-severity',
                    build: function (payload) {
                        var caseSeverity = payload.caseSeverity || {};
                        var severityData = caseSeverity.donut_data || [];
                        var severityColors = ['#155a7f', '#f59e0b', '#e24b4a'].slice(0, severityData.length);

                        return {
                            type: 'doughnut',
                            data: {
                                datasets: [{
                                    data: severityData,
                                    backgroundColor: severityColors,
                                    borderWidth: 0,
                                }],
                            },
                            options: { responsive: true, maintainAspectRatio: false, cutout: '65%', plugins: basePlugins },
                        };
                    },
                },
                {
                    key: 'busiest',
                    canvasId: 'chart-busiest-days',
                    build: function (payload) {
                        var busiestDays = payload.busiestDays || {};
                        var busiestCounts = busiestDays.counts || [];

                        return {
                            type: 'bar',
                            data: {
                                labels: busiestDays.labels || [],
                                datasets: [{
                                    data: busiestCounts,
                                    backgroundColor: peakBarBackgroundColor,
                                    borderRadius: 3,
                                    borderSkipped: false,
                                }],
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: basePlugins,
                                scales: { x: xAxisNoGrid, y: yAxisLight },
                            },
                        };
                    },
                },
            ];

            function findBuilder(key) {
                for (var i = 0; i < chartBuilders.length; i += 1) {
                    if (chartBuilders[i].key === key) {
                        return chartBuilders[i];
                    }
                }

                return null;
            }

            function mountChart(key) {
                if (typeof Chart === 'undefined' || chartInstances[key]) {
                    return;
                }

                var builder = findBuilder(key);
                if (!builder || !document.getElementById(builder.canvasId)) {
                    return;
                }

                var config = builder.build(readChartPayload());
                if (!config) {
                    return;
                }

                chartInstances[key] = createChartIfExists(builder.canvasId, config);
            }

            function enqueueChart(key) {
                if (chartInstances[key] || pendingKeys.indexOf(key) !== -1) {
                    return;
                }
                pendingKeys.push(key);
                drainPendingCharts();
            }

            function drainPendingCharts() {
                if (idleHandle !== null || pendingKeys.length === 0) {
                    return;
                }

                idleHandle = scheduleIdle(function (deadline) {
                    idleHandle = null;
                    // Create at most one chart per idle slice so INP stays responsive.
                    if (pendingKeys.length > 0 && (deadline.timeRemaining() > 0 || deadline.didTimeout)) {
                        mountChart(pendingKeys.shift());
                    }
                    if (pendingKeys.length > 0) {
                        drainPendingCharts();
                    }
                }, { timeout: 400 });
            }

            function ensureChartDefaults() {
                if (chartDefaultsReady || typeof Chart === 'undefined') {
                    return typeof Chart !== 'undefined';
                }

                Chart.defaults.font.family = 'Inter, system-ui, sans-serif';
                Chart.defaults.font.size = 12;
                Chart.defaults.color = '#888780';

                if (!window.__analyticsPeakHoursPluginRegistered) {
                    Chart.register(peakHoursLabelPlugin);
                    window.__analyticsPeakHoursPluginRegistered = true;
                }

                chartDefaultsReady = true;

                return true;
            }

            function observeChartTargets() {
                disconnectChartObserver();

                if (typeof IntersectionObserver === 'undefined') {
                    // Fallback: still break work into idle slices.
                    chartBuilders.forEach(function (builder) {
                        if (document.getElementById(builder.canvasId)) {
                            enqueueChart(builder.key);
                        }
                    });

                    return;
                }

                chartObserver = new IntersectionObserver(function (entries) {
                    entries.forEach(function (entry) {
                        var key = entry.target.getAttribute('data-analytics-chart');
                        if (!key) {
                            return;
                        }
                        if (entry.isIntersecting) {
                            enqueueChart(key);
                        } else {
                            // Far offscreen: free Chart.js work; rootMargin keeps near-viewport charts alive.
                            var pendingIdx = pendingKeys.indexOf(key);
                            if (pendingIdx !== -1) {
                                pendingKeys.splice(pendingIdx, 1);
                            }
                            destroyOneChart(key);
                        }
                    });
                }, {
                    root: null,
                    rootMargin: '240px 0px',
                    threshold: 0.01,
                });

                chartBuilders.forEach(function (builder) {
                    var canvas = document.getElementById(builder.canvasId);
                    if (!canvas) {
                        return;
                    }
                    var target = canvas.closest('.analytics-chart-card') || canvas.parentElement;
                    if (!target) {
                        return;
                    }
                    target.setAttribute('data-analytics-chart', builder.key);
                    chartObserver.observe(target);
                });
            }

            function bootstrapCharts() {
                if (!ensureChartDefaults()) {
                    return false;
                }

                if (!document.getElementById('analytics-chart-payload')) {
                    return false;
                }

                destroyCharts();
                observeChartTargets();
                window.dispatchEvent(new CustomEvent('theralink-analytics-charts-mounted'));

                return true;
            }

            function ensureChartJs(callback) {
                if (typeof Chart !== 'undefined') {
                    callback();
                    return;
                }

                var script = document.querySelector('script[data-analytics-chartjs]')
                    || document.querySelector('script[src*="chart.umd.js"]');

                if (!script) {
                    var csp = window.__theralinkCsp || {};
                    var chartJs = csp.chartJs || {};

                    script = document.createElement('script');
                    script.src = chartJs.url || @js(asset(config('vendor-assets.chart_js')));
                    script.dataset.analyticsChartjs = '1';
                    script.setAttribute('data-navigate-once', '');
                    script.async = true;

                    if (csp.nonce) {
                        script.nonce = csp.nonce;
                    }

                    document.head.appendChild(script);
                }

                script.addEventListener('load', callback, { once: true });
            }

            function scheduleInitCharts() {
                if (!document.querySelector('.analytics-page')) {
                    disconnectChartObserver();
                    destroyCharts();

                    return;
                }

                requestAnimationFrame(function () {
                    ensureChartJs(function () {
                        bootstrapCharts();
                    });
                });
            }

            if (window.__theralinkAnalyticsNavHandler) {
                document.removeEventListener('theralink-analytics-ready', window.__theralinkAnalyticsNavHandler);
            }

            window.__theralinkAnalyticsNavHandler = scheduleInitCharts;
            document.addEventListener('theralink-analytics-ready', window.__theralinkAnalyticsNavHandler);

            scheduleInitCharts();

            $wire.on('analytics-charts-updated', function () {
                scheduleInitCharts();
            });
        })();
    </script>
    @endscript
</x-filament::page>
