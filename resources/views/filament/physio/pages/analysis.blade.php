<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/analytics.css') }}" rel="stylesheet">

    <div
        class="analytics-page"
        x-data="{ loadingAnalytics: true }"
        x-on:analysis-loading.window="loadingAnalytics = $event.detail.loading"
    >
        <div class="analytics-header">
            <p>Track your sessions, patient activity, and performance over time.</p>
        </div>

        <div class="analytics-toolbar card-surface">
            <div class="toolbar-group toolbar-period">
                <span class="toolbar-label">Period</span>
                <div class="analytics-filters">
                    <button type="button" class="filter-btn active">Weekly</button>
                    <button type="button" class="filter-btn">Monthly</button>
                    <button type="button" class="filter-btn">Yearly</button>
                </div>
            </div>
            <div class="toolbar-group toolbar-dates">
                <span class="toolbar-label">Date range</span>
                <div class="date-range">
                    <input type="date" id="dateFrom" aria-label="From date">
                    <span class="date-separator">to</span>
                    <input type="date" id="dateTo" aria-label="To date">
                </div>
            </div>
            <div class="toolbar-actions">
                <button type="button" class="apply-btn">Apply</button>
                <button type="button" class="export-btn">Export PDF</button>
                <button type="button" class="export-btn">Export CSV</button>
            </div>
        </div>

        <div class="analytics-stats">
            <div class="stat-card sessions card-surface">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M7 3v3M17 3v3M4 9h16M6 6h12a2 2 0 0 1 2 2v10a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3V8a2 2 0 0 1 2-2Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <div class="stat-copy">
                    <p class="stat-title">Sessions</p>
                    <p class="stat-number">124</p>
                    <p class="stat-context">+18 completed this week</p>
                </div>
            </div>
            <div class="stat-card active-patients card-surface">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M16 20a4 4 0 0 0-8 0M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm7 8a4 4 0 0 0-3-3.87M17 4.13A4 4 0 0 1 17 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <div class="stat-copy">
                    <p class="stat-title">Active Patients</p>
                    <p class="stat-number">48</p>
                    <p class="stat-context">+6 returning this month</p>
                </div>
            </div>
            <div class="stat-card new-patients card-surface">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <div class="stat-copy">
                    <p class="stat-title">New Patients</p>
                    <p class="stat-number">12</p>
                    <p class="stat-context">+3 above weekly average</p>
                </div>
            </div>
            <div class="stat-card cancelled card-surface">
                <div class="stat-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="m15 9-6 6M9 9l6 6M7 3h10a2 2 0 0 1 2 2v14l-3-2-3 2-3-2-3 2V5a2 2 0 0 1 2-2Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <div class="stat-copy">
                    <p class="stat-title">Cancelled Sessions</p>
                    <p class="stat-number">6</p>
                    <p class="stat-context">2 fewer than last week</p>
                </div>
            </div>
        </div>

        <div class="analytics-insight card-surface">
            <span class="insight-label">Key insight</span>
            <p>12 new patients joined this week, cancellations remain below target, and <strong>2pm</strong> is your busiest appointment window.</p>
        </div>

        <div class="tl-loading-section-anchor tl-loading-section-anchor--min">
            <x-loading.section-overlay
                alpine-show="loadingAnalytics"
                variant="spinner"
                message="Loading analytics…"
            />

        <div class="chart-card card-surface">
            <div class="card-heading">
                <span class="eyebrow">Performance trend</span>
                <h2>Sessions Over Time</h2>
            </div>
            <div class="chart-wrap">
                <canvas id="sessionsChart"></canvas>
            </div>
        </div>

        <div class="chart-grid">
            <div class="chart-card card-surface">
                <div class="card-heading">
                    <span class="eyebrow">Patient flow</span>
                    <h2>Patient Growth</h2>
                </div>
                <div class="chart-wrap">
                    <canvas id="patientChart"></canvas>
                </div>
            </div>
            <div class="chart-card card-surface">
                <div class="card-heading">
                    <span class="eyebrow">Session mix</span>
                    <h2>Appointment Status</h2>
                </div>
                <div class="chart-wrap doughnut-wrap">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>

        <div class="chart-card card-surface">
            <div class="card-heading">
                <span class="eyebrow">Capacity</span>
                <h2>Peak Appointment Hours</h2>
            </div>
            <div class="chart-wrap">
                <canvas id="hoursChart"></canvas>
            </div>
        </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="{{ asset('js/filament/filament/analysis.js') }}"></script>
</x-filament::page>
