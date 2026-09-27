<x-filament::page>
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/analytics.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/analytics.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/appointments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/appointments.css')) }}">
    @endpush
    @include('filament.physio.partials.modal-draft-js')
    @include('filament.physio.partials.appointment-booking-host-alpine')
    @script
    <script>
    (() => {
        window.physioAnalyticsPage = (defaultTherapistLocationId) => {
            const bookingHost = typeof window.theralinkAppointmentBookingHost === 'function'
                ? window.theralinkAppointmentBookingHost()
                : {};

            return {
                ...bookingHost,
                chartsBooting: true,
                defaultTherapistLocationId,
                init() {
                    if (typeof this.initAppointmentBookingHost === 'function') {
                        this.initAppointmentBookingHost();
                    }
                },
                bookPatient(patientId, patientName) {
                    this.bookingPatientId = patientId;
                    this.bookingPatientName = patientName;
                    this.openSharedAppointmentBooking();
                },
            };
        };
    })();
    </script>
    @endscript
<div
    class="analytics-page"
    x-data="window.physioAnalyticsPage ? physioAnalyticsPage(@js($this->defaultBookingLocationId())) : { chartsBooting: true, appointmentModalOpen: false, bookPatient() {} }"
    x-on:theralink-analytics-charts-mounted.window="chartsBooting = false"
    x-on:close-appointment-modal.window="typeof handleSharedAppointmentBookingClosed === 'function' && handleSharedAppointmentBookingClosed()"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('analytics', appointmentModalOpen)"
>
        @php
            $gate = \App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate::class;
            $canStatCards = ($metricAccess[$gate::STAT_CARDS] ?? false) && $statCards !== null;
            $canCasesOpenedClosed = (bool) ($metricAccess[$gate::CASE_OPENED_CLOSED] ?? false);
            $canPeakHours = (bool) ($metricAccess[$gate::SESSION_PEAK_HOURS] ?? false);
            $canCaseCompletionRate = ($metricAccess[$gate::CASE_COMPLETION_RATE] ?? false) && $caseCompletionRate !== null;
            $canBusiestDays = (bool) ($metricAccess[$gate::SESSION_BUSIEST_DAYS] ?? false);
            $canPainChange = ($metricAccess[$gate::CLINICAL_PAIN_CHANGE] ?? false) && $clinicalPainChange !== null;
            $exportsEnabled = $this->analyticsExportsEnabled();
            $exportsUpgradePlan = $exportsEnabled ? null : $this->exportsUpgradePlan();
            $appointmentsByStatus = $chartPayload['appointmentsByStatus'] ?? ['has_data' => false];
            $noShowBySlot = $chartPayload['noShowBySlot'] ?? ['has_data' => false];
            $bookingLeadTime = $chartPayload['bookingLeadTime'] ?? ['has_data' => false];
            $canUnbooked = ($metricAccess[$gate::UNBOOKED_PATIENTS_LIST] ?? false) && $unbookedPatients !== null;
            $canNoShowBySlot = (bool) ($metricAccess[$gate::NO_SHOW_BY_SLOT] ?? false);
            $canBookingLeadTime = (bool) ($metricAccess[$gate::BOOKING_LEAD_TIME] ?? false);
            $casesOpenedVsClosed = $chartPayload['casesOpenedVsClosed'] ?? ['has_data' => false];
            $peakHours = $chartPayload['peakHours'] ?? ['has_data' => false];
            $busiestDays = $chartPayload['busiestDays'] ?? ['has_data' => false];
            $canRemindersSent = ($metricAccess[$gate::REMINDERS_SENT] ?? false) && $remindersSent !== null;
            $canExerciseUsage = ($metricAccess[$gate::EXERCISE_USAGE] ?? false) && $exerciseUsage !== null;
            $canBodyAreas = ($metricAccess[$gate::CASE_BODY_AREAS] ?? false) && $bodyAreas !== null;
            $remindersSentSeries = $chartPayload['remindersSent'] ?? ['has_data' => false];
            $chartsReady = $chartsLoaded === true;
            $unbookedCount = (int) ($unbookedPatients['flagged_count'] ?? 0);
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
                    @include('filament.physio.pages.partials.analytics-locked-export-button', [
                        'label' => 'Export PDF',
                        'tipId' => 'analytics-export-pdf-lock',
                        'planName' => $exportsUpgradePlan,
                    ])
                    @include('filament.physio.pages.partials.analytics-locked-export-button', [
                        'label' => 'Export Excel',
                        'tipId' => 'analytics-export-xlsx-lock',
                        'planName' => $exportsUpgradePlan,
                    ])
                @endif
            </div>
        </header>

        {{-- One-time note: completed sessions now need confirming --}}
        @if ($showConfirmationNote)
            <div class="analytics-release-note" role="status">
                <x-heroicon-o-information-circle class="analytics-release-note__icon" />
                <div class="analytics-release-note__body">
                    <p class="analytics-release-note__title">Appointments now need confirming</p>
                    <p class="analytics-release-note__text">
                        Sessions that pass their end time are closed automatically and shown as
                        <strong>Unconfirmed</strong>. Confirm them from the appointment so they count
                        towards your completed sessions here.
                    </p>
                </div>
                <button
                    type="button"
                    class="analytics-btn-outline analytics-release-note__dismiss"
                    wire:click="dismissConfirmationNote"
                >
                    Got it
                </button>
            </div>
        @endif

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

        {{-- Stat cards. Tooltip alignment per row is handled in CSS from the
             same container thresholds that set the column count. --}}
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
                        <p class="analytics-stat-label">
                            Sessions confirmed
                            @component('filament.physio.pages.partials.analytics-info-tip', [
                                'tipId' => 'analytics-sessions-confirmed-tip',
                                'label' => 'About sessions confirmed',
                            ])
                                Appointments added in this period.
                            @endcomponent
                        </p>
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
                        <p class="analytics-stat-label">
                            Appointments held
                            @component('filament.physio.pages.partials.analytics-info-tip', [
                                'tipId' => 'analytics-appointments-held-tip',
                                'label' => 'About appointments held',
                            ])
                                Completed appointments in this period.
                            @endcomponent
                        </p>
                        <p class="analytics-stat-value">{{ $statCards['sessions_in_period'] ?? 0 }}</p>
                        <p class="analytics-stat-trend {{ ($statCards['sessions_in_period_trend_up'] ?? true) ? 'analytics-stat-trend--up' : 'analytics-stat-trend--down' }}">
                            {{ $statCards['sessions_in_period_trend'] ?? '0' }}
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
                                @component('filament.physio.pages.partials.analytics-info-tip', [
                                    'tipId' => 'analytics-reminders-sent-tip',
                                    'label' => 'About reminders sent',
                                ])
                                    WhatsApp reminders handed to the provider for appointments in this
                                    period. Delivery to the patient's phone is not tracked yet.
                                @endcomponent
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
                @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $this->upgradePlanFor($gate::STAT_CARDS), 'height' => 120])
            @endunless
        </div>

        {{-- Key insight: each clause names its own window (the service writes it). --}}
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

        {{-- Row 1: demand — by hour and by day. Demand, not capacity: there is
             no availability data to measure capacity against. --}}
        <div class="analytics-two-col analytics-two-col--equal">
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Demand by hour</span>
                <h2 class="analytics-chart-title">
                    Peak appointment hours
                    @component('filament.physio.pages.partials.analytics-info-tip', [
                        'tipId' => 'analytics-peak-hours-tip',
                        'label' => 'About peak appointment hours',
                    ])
                        Busiest start times, excluding cancelled appointments.
                    @endcomponent
                </h2>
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
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $this->upgradePlanFor($gate::SESSION_PEAK_HOURS), 'height' => 220])
                @endif
            </div>
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Demand by day</span>
                <h2 class="analytics-chart-title">
                    Busiest days of the week
                    @component('filament.physio.pages.partials.analytics-info-tip', [
                        'tipId' => 'analytics-busiest-days-tip',
                        'label' => 'About busiest days of the week',
                    ])
                        Busiest weekdays, excluding cancelled appointments.
                    @endcomponent
                </h2>
                @if ($canBusiestDays)
                    @if ($chartsReady && ($busiestDays['has_data'] ?? false))
                        <div
                            class="analytics-chart-wrap h-[220px]"
                            wire:key="chart-busiest-{{ $chartsRevision }}"
                        >
                            <canvas id="chart-busiest-days" wire:ignore></canvas>
                        </div>
                    @else
                        @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 220, 'icon' => 'calendar-off'])
                    @endif
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $this->upgradePlanFor($gate::SESSION_BUSIEST_DAYS), 'height' => 220])
                @endif
            </div>
        </div>

        @if ($canUnbooked)
            <div class="analytics-card analytics-chart-card analytics-inactive-card analytics-unbooked-card">
                <span class="analytics-eyebrow">Needs attention</span>
                <div class="analytics-inactive-header">
                    <h2 class="analytics-chart-title">
                        Mid-treatment, nothing booked
                        @component('filament.physio.pages.partials.analytics-info-tip', [
                            'tipId' => 'analytics-unbooked-tip',
                            'label' => 'About mid-treatment, nothing booked',
                        ])
                            Open cases with no next appointment.
                        @endcomponent
                    </h2>
                    @if ($unbookedCount > 0)
                        <div class="analytics-inactive-header-actions">
                            <span class="analytics-flag-badge">{{ $unbookedCount }} {{ \Illuminate\Support\Str::plural('patient', $unbookedCount) }}</span>
                            @if ($exportsEnabled)
                                <x-physio.export-form
                                    route="filament.physio.exports.unbooked-patients"
                                    label="Export"
                                    :compact="true"
                                />
                            @else
                                @include('filament.physio.pages.partials.analytics-locked-export-button', [
                                    'label' => 'Export',
                                    'tipId' => 'analytics-export-unbooked-lock',
                                    'planName' => $exportsUpgradePlan,
                                    'compact' => true,
                                ])
                            @endif
                        </div>
                    @endif
                </div>
                @include('filament.physio.pages.partials.analytics-patient-table', [
                    'patients' => $unbookedPatients['patients'] ?? [],
                    'keyPrefix' => 'unbooked-patient',
                    'daysLabel' => 'Days since activity',
                    'emptyText' => 'Every patient with an open case has a next appointment',
                ])
                @if (($unbookedPatients['truncated'] ?? false) === true)
                    <p class="analytics-inactive-truncated-note">
                        Showing the {{ count($unbookedPatients['patients'] ?? []) }} longest-waiting of {{ $unbookedCount }} —
                        export for the full list.
                    </p>
                @endif
            </div>
        @endif

        {{-- Row 1: appointment outcomes + the Clinical insights slot --}}
        <div class="analytics-two-col">
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Appointment outcomes</span>
                <h2 class="analytics-chart-title">
                    Appointments by status
                    @component('filament.physio.pages.partials.analytics-info-tip', [
                        'tipId' => 'analytics-appointments-status-tip',
                        'label' => 'About appointments by status',
                    ])
                        Completed, missed, and cancelled appointments.
                    @endcomponent
                </h2>
                <div class="analytics-legend">
                    @foreach ([
                        'completed' => 'Completed',
                        'missed' => 'Missed',
                        'cancelled' => 'Cancelled',
                    ] as $statusKey => $statusLabel)
                        @if (! $loop->first)
                            <span class="analytics-legend-sep">·</span>
                        @endif
                        <span class="analytics-legend-item">
                            <span class="analytics-legend-swatch analytics-legend-swatch--{{ $statusKey }}"></span>
                            {{ $statusLabel }}
                            {{-- Always rendered, as a dash until the pack lands, so
                                 the legend does not rewrap when counts arrive. --}}
                            <span class="analytics-legend-count">{{ $chartsReady ? ($appointmentsByStatus['totals'][$statusKey] ?? 0) : '–' }}</span>
                        </span>
                    @endforeach
                </div>
                @if ($chartsReady && ($appointmentsByStatus['has_data'] ?? false))
                    <div
                        class="analytics-chart-wrap h-[220px]"
                        wire:key="chart-appointments-status-{{ $chartsRevision }}"
                    >
                        <canvas id="chart-appointments-by-status" wire:ignore></canvas>
                    </div>
                @else
                    @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 220, 'icon' => 'calendar-off'])
                @endif
            </div>
            @include('filament.physio.pages.partials.analytics-pain-change-card', [
                'pain' => $canPainChange ? $clinicalPainChange : null,
                'planName' => $canPainChange ? null : $this->upgradePlanFor($gate::CLINICAL_PAIN_CHANGE),
            ])
        </div>

        @if ($canRemindersSent)
            <div class="analytics-card analytics-chart-card analytics-reminders-card">
                <span class="analytics-eyebrow">Patient reminders</span>
                <h2 class="analytics-chart-title">
                    WhatsApp reminders sent
                    @component('filament.physio.pages.partials.analytics-info-tip', [
                        'tipId' => 'analytics-reminders-chart-tip',
                        'label' => 'About WhatsApp reminders sent',
                    ])
                        Reminders grouped by appointment date.
                    @endcomponent
                </h2>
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

        {{-- Row 2: caseload — cases opened vs closed, and the completion rate
             that divides the same cases (moved here from Clinical insights). --}}
        <div class="analytics-two-col">
            <div class="analytics-card analytics-chart-card">
                <span class="analytics-eyebrow">Caseload</span>
                <h2 class="analytics-chart-title">
                    Cases opened vs closed
                    @component('filament.physio.pages.partials.analytics-info-tip', [
                        'tipId' => 'analytics-cases-opened-closed-tip',
                        'label' => 'About cases opened vs closed',
                    ])
                        Cases opened and closed in this period.
                    @endcomponent
                </h2>
                @if ($canCasesOpenedClosed)
                    <div class="analytics-legend">
                        <span class="analytics-legend-item">
                            <span class="analytics-legend-swatch analytics-legend-swatch--opened"></span> Opened
                            <span class="analytics-legend-count">{{ $chartsReady ? array_sum($casesOpenedVsClosed['opened'] ?? []) : '–' }}</span>
                        </span>
                        <span class="analytics-legend-sep">·</span>
                        <span class="analytics-legend-item">
                            <span class="analytics-legend-swatch analytics-legend-swatch--closed"></span> Closed
                            <span class="analytics-legend-count">{{ $chartsReady ? array_sum($casesOpenedVsClosed['closed'] ?? []) : '–' }}</span>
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
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $this->upgradePlanFor($gate::CASE_OPENED_CLOSED), 'height' => 200])
                @endif
            </div>
            <div
                class="analytics-card analytics-chart-card analytics-case-completion-card"
                wire:key="case-completion-{{ $period }}-{{ $dateFrom }}-{{ $dateTo }}-{{ $caseCompletionRate['closed_this_period'] ?? 0 }}-{{ $caseCompletionRate['trend'] ?? 0 }}"
            >
                <span class="analytics-eyebrow">Throughput</span>
                <h2 class="analytics-chart-title">Case completion rate</h2>
                @if ($canCaseCompletionRate)
                    <div
                        class="analytics-case-completion-body"
                        style="--completion-rate: {{ min(100, max(0, (float) ($caseCompletionRate['rate'] ?? 0))) }};"
                    >
                        @if (filled($caseCompletionRate['period_range'] ?? null))
                            <p class="analytics-case-completion-period">{{ $caseCompletionRate['period_range'] }}</p>
                        @endif
                        <div class="analytics-case-completion-ring">
                            <p class="analytics-case-completion-rate-value">{{ number_format((float) ($caseCompletionRate['rate'] ?? 0), 1) }}%</p>
                            <p class="analytics-case-completion-rate-caption">Completion rate</p>
                        </div>
                        <p class="analytics-case-completion-counts">
                            {{ $caseCompletionRate['closed_this_period'] ?? 0 }} of {{ $caseCompletionRate['caseload_in_period'] ?? 0 }} cases closed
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
                    </div>
                @else
                    @include('filament.physio.pages.partials.analytics-feature-lock', ['planName' => $this->upgradePlanFor($gate::CASE_COMPLETION_RATE), 'height' => 180])
                @endif
            </div>
        </div>

        {{-- Row 3: attendance — no-show by weekday/hour + booking lead time --}}
        @include('filament.physio.pages.partials.analytics-attendance-section')

        {{-- Reference: exercise library usage + body areas of new cases.
             Context rather than something to act on, so it sits below every
             actionable panel. Each is omitted outright when the plan does not
             grant it — no locked zero state this far down the page. --}}
        @if ($canExerciseUsage || $canBodyAreas)
            <div class="analytics-reference">
                <h2 class="analytics-reference__heading">For reference</h2>
                <div @class(['analytics-two-col', 'analytics-two-col--equal', 'analytics-two-col--single' => ! ($canExerciseUsage && $canBodyAreas)])>
                    @if ($canExerciseUsage)
                        <div class="analytics-card analytics-chart-card analytics-barlist-card">
                            <span class="analytics-eyebrow">Exercise library</span>
                            <h2 class="analytics-chart-title">
                                Exercise library usage
                                @component('filament.physio.pages.partials.analytics-info-tip', [
                                    'tipId' => 'analytics-exercise-usage-tip',
                                    'label' => 'About exercise library usage',
                                ])
                                    Most prescribed exercises in this period.
                                @endcomponent
                            </h2>
                            @if ($exerciseUsage['has_data'] ?? false)
                                <ul class="analytics-barlist">
                                    @foreach ($exerciseUsage['rows'] as $row)
                                        <li class="analytics-barlist__row" wire:key="exercise-usage-{{ $row['exercise_id'] }}">
                                            <a
                                                class="analytics-barlist__label analytics-patient-link"
                                                href="{{ \App\Filament\Physio\Pages\ExerciseDetails::getUrl(panel: 'physio') }}?exercise={{ $row['exercise_id'] }}"
                                                wire:navigate
                                            >{{ $row['name'] }}</a>
                                            <span class="analytics-barlist__track" aria-hidden="true">
                                                <span class="analytics-barlist__fill" style="width: {{ $row['share'] }}%"></span>
                                            </span>
                                            <span class="analytics-barlist__value">
                                                {{ $row['times_prescribed'] }}×
                                                <span class="analytics-barlist__sub">{{ $row['patients'] }} {{ \Illuminate\Support\Str::plural('patient', $row['patients']) }}</span>
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 200, 'icon' => 'chart-bar-off'])
                            @endif
                        </div>
                    @endif

                    @if ($canBodyAreas)
                        <div class="analytics-card analytics-chart-card analytics-barlist-card">
                            <span class="analytics-eyebrow">Case mix</span>
                            <h2 class="analytics-chart-title">
                                Body areas of new cases
                                @component('filament.physio.pages.partials.analytics-info-tip', [
                                    'tipId' => 'analytics-body-areas-tip',
                                    'label' => 'About body areas of new cases',
                                ])
                                    New cases grouped by body area.
                                @endcomponent
                            </h2>
                            @if ($bodyAreas['has_data'] ?? false)
                                <ul class="analytics-barlist">
                                    @foreach ($bodyAreas['rows'] as $row)
                                        <li class="analytics-barlist__row" wire:key="body-area-{{ $loop->index }}">
                                            <span class="analytics-barlist__label">{{ $row['body_area'] }}</span>
                                            <span class="analytics-barlist__track" aria-hidden="true">
                                                <span class="analytics-barlist__fill analytics-barlist__fill--caseload" style="width: {{ $row['share'] }}%"></span>
                                            </span>
                                            <span class="analytics-barlist__value">
                                                {{ $row['count'] }}
                                                <span class="analytics-barlist__sub">{{ \Illuminate\Support\Str::plural('case', $row['count']) }}</span>
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                @include('filament.physio.pages.partials.analytics-chart-empty', ['height' => 200, 'icon' => 'body-scan'])
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endif
        </div>{{-- /analytics-charts-region --}}

        @livewire(\App\Filament\Physio\Livewire\AppointmentBookingModal::class, key('appointment-booking-modal-analytics'))
    </div>

    @php
        $embeddedChartPayload = $chartsReady
            ? ($chartPayload ?? [])
            : [
                'period' => $period,
                'dateFrom' => $dateFrom,
                'dateTo' => $dateTo,
                'appointmentsByStatus' => ['has_data' => false],
                'casesOpenedVsClosed' => ['has_data' => false],
                'peakHours' => ['has_data' => false],
                'busiestDays' => ['has_data' => false],
                'remindersSent' => ['has_data' => false],
                'noShowBySlot' => ['has_data' => false],
                'bookingLeadTime' => ['has_data' => false],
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

            /*
             * Chart palette. Status colours belong to appointment status only
             * (the appointments-by-status chart). Every single-count chart uses
             * one volume colour, and a unique peak is the same hue at full
             * strength with the rest recessed — plus the "Peak" text label —
             * so no colour carries two meanings. Values validated with the
             * dataviz palette checker in both modes (CVD ΔE 31.1 light / 17.3
             * dark); the light-mode aqua sits under 3:1 contrast, so the cases
             * legend carries visible totals.
             */
            function chartPalette() {
                var page = document.querySelector('.analytics-page');
                var styles = page ? window.getComputedStyle(page) : null;
                var readVar = function (name, fallback) {
                    if (!styles) {
                        return fallback;
                    }
                    var value = styles.getPropertyValue(name).trim();

                    return value || fallback;
                };

                return {
                    volume: readVar('--analytics-volume', '#207FBF'),
                    volumeMuted: readVar('--analytics-volume-muted', 'rgba(32, 127, 191, 0.42)'),
                    volumeFill: readVar('--analytics-volume-fill', 'rgba(32, 127, 191, 0.10)'),
                    closed: readVar('--analytics-closed', '#4CAF93'),
                    status: {
                        completed: '#155a7f',
                        missed: '#e24b4a',
                        cancelled: '#cbd5e1',
                    },
                };
            }

            function peakBarBackgroundColor(ctx) {
                var palette = chartPalette();
                var data = ctx.chart.data.datasets[0].data;
                var value = ctx.parsed ? ctx.parsed.y : 0;
                var max = Math.max.apply(null, data.length ? data : [0]);
                var maxCount = data.filter(function (v) { return v === max; }).length;

                return value === max && maxCount === 1 && max > 0 ? palette.volume : palette.volumeMuted;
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
                    key: 'appointmentsByStatus',
                    canvasId: 'chart-appointments-by-status',
                    build: function (payload) {
                        var byStatus = payload.appointmentsByStatus || {};
                        var sparse = byStatus.sparse === true;
                        var status = chartPalette().status;
                        var series = [
                            ['Completed', 'completed', status.completed],
                            ['Missed', 'missed', status.missed],
                            ['Cancelled', 'cancelled', status.cancelled],
                        ];

                        return {
                            type: 'bar',
                            data: {
                                labels: byStatus.labels || [],
                                datasets: series.map(function (entry) {
                                    var dataset = buildBarDataset(entry[0], byStatus[entry[1]], entry[2], sparse);
                                    dataset.stack = 'status';

                                    return dataset;
                                }),
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: { mode: 'index', intersect: false },
                                plugins: basePlugins,
                                scales: {
                                    x: Object.assign({}, xAxisNoGrid, { stacked: true }),
                                    y: Object.assign({}, yAxisLight, { stacked: true }),
                                },
                            },
                        };
                    },
                },
                {
                    key: 'bookingLeadTime',
                    canvasId: 'chart-booking-lead-time',
                    build: function (payload) {
                        var leadTime = payload.bookingLeadTime || {};

                        return {
                            type: 'bar',
                            data: {
                                labels: leadTime.labels || [],
                                datasets: [buildBarDataset('Bookings', leadTime.counts, chartPalette().volume, false)],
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
                                        borderColor: chartPalette().volume,
                                        backgroundColor: chartPalette().volumeFill,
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
                                    buildBarDataset('Opened', cases.opened, chartPalette().volume, casesSparse),
                                    buildBarDataset('Closed', cases.closed, chartPalette().closed, casesSparse),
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
