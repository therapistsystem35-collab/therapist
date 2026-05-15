<section class="exercises-stats exercises-stats--session-usage" aria-label="Session usage statistics">
    <article class="exercise-stat-card exercise-stat-card--highlight">
        <p class="exercise-stat-label">Matching records</p>
        <p class="exercise-stat-value" x-text="formatCount(sessionUsageStats.total)"></p>
        <p class="exercise-stat-meta">Rows matching current filters</p>
    </article>
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">Unique patients</p>
        <p class="exercise-stat-value" x-text="formatCount(sessionUsageStats.unique_patients)"></p>
        <p class="exercise-stat-meta">Distinct patient accounts</p>
    </article>
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">Unique sessions</p>
        <p class="exercise-stat-value" x-text="formatCount(sessionUsageStats.unique_sessions)"></p>
        <p class="exercise-stat-meta">Distinct workout sessions</p>
    </article>
    <article class="exercise-stat-card">
        <p class="exercise-stat-label">Date range</p>
        <p class="exercise-stat-value exercise-stat-value--compact physio-exercise-details__usage-date-range" x-text="sessionUsageDateRangeLabel()"></p>
        <p class="exercise-stat-meta">Earliest to latest session date</p>
    </article>
</section>

<section class="exercises-filters physio-exercise-details__usage-filters" aria-label="Filter session usage">
    <div class="exercises-filters__search-row">
        <div class="filter-search">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z" />
            </svg>
            <input type="search" placeholder="Search patient name or IDs…" x-model.debounce.200ms="sessionUsage.filters.search" autocomplete="off" />
        </div>
    </div>

    <div class="exercises-filters__chips" aria-label="Quick date filters">
        <span class="exercises-filters__chips-label">Date</span>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': sessionUsage.filters.date_preset === 'all' }" x-on:click="setSessionUsageDatePreset('all')">All</button>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': sessionUsage.filters.date_preset === '7d' }" x-on:click="setSessionUsageDatePreset('7d')">7 days</button>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': sessionUsage.filters.date_preset === '30d' }" x-on:click="setSessionUsageDatePreset('30d')">30 days</button>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': sessionUsage.filters.date_preset === '90d' }" x-on:click="setSessionUsageDatePreset('90d')">90 days</button>
        <button type="button" class="exercises-filter-chip" x-bind:class="{ 'exercises-filter-chip--active': sessionUsage.filters.date_preset === 'custom' }" x-on:click="setSessionUsageDatePreset('custom')">Custom</button>
    </div>

    <div class="exercises-filters__grid">
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Patient</span>
            <select class="filter-select" x-model="sessionUsage.filters.patient_user_id">
                <option value="">All patients</option>
                <template x-for="patient in sessionUsagePatientOptions" x-bind:key="patient.user_id">
                    <option x-bind:value="String(patient.user_id)" x-text="patient.label"></option>
                </template>
            </select>
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Injury ID</span>
            <input type="number" min="1" class="filter-select" placeholder="Any" x-model.debounce.200ms="sessionUsage.filters.injury_id" />
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Session ID</span>
            <input type="number" min="1" class="filter-select" placeholder="Any" x-model.debounce.200ms="sessionUsage.filters.session_id" />
        </label>
        <label class="exercises-filters__field">
            <span class="exercises-filters__label">Session exercise ID</span>
            <input type="number" min="1" class="filter-select" placeholder="Any" x-model.debounce.200ms="sessionUsage.filters.session_exercise_id" />
        </label>
        <label class="exercises-filters__field" x-show="sessionUsage.filters.date_preset === 'custom'" x-cloak>
            <span class="exercises-filters__label">From</span>
            <input type="date" class="filter-select" x-model="sessionUsage.filters.date_from" />
        </label>
        <label class="exercises-filters__field" x-show="sessionUsage.filters.date_preset === 'custom'" x-cloak>
            <span class="exercises-filters__label">To</span>
            <input type="date" class="filter-select" x-model="sessionUsage.filters.date_to" />
        </label>
    </div>

    <div class="exercises-filters__foot">
        <button type="button" class="secondary-btn exercises-filters__clear" x-show="sessionUsageHasActiveFilters()" x-on:click="resetSessionUsageFilters()" x-cloak>
            Reset filters
        </button>
        <p class="exercises-filters__summary" x-show="sessionUsageHasActiveFilters()" x-cloak>
            Filters active — page <strong x-text="sessionUsagePagination.current_page"></strong> of <strong x-text="sessionUsagePagination.last_page"></strong>
        </p>
    </div>
</section>

<div class="physio-exercise-details__usage-table-area">
    <p class="physio-exercise-details__usage-empty" x-show="sessionUsage.allRows.length === 0" x-cloak>
        This exercise is not used in any of your patients' workout sessions yet.
    </p>

    <p class="physio-exercise-details__usage-empty" x-show="sessionUsage.allRows.length > 0 && sessionUsageFilteredRows.length === 0" x-cloak>
        No rows match the current filters.
    </p>

    <div class="physio-exercise-details__table-wrap" x-show="sessionUsagePageRows.length > 0" x-cloak>
        <table class="physio-exercise-details__table">
            <thead>
                <tr>
                    <th scope="col">Patient</th>
                    <th scope="col">Session date</th>
                    <th scope="col">Injury</th>
                    <th scope="col">Session</th>
                    <th scope="col">Record</th>
                    <th scope="col">Sets</th>
                    <th scope="col">Reps</th>
                    <th scope="col">Weight</th>
                    <th scope="col">Duration</th>
                    <th scope="col">Notes</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="row in sessionUsagePageRows" x-bind:key="row.session_exercise_id">
                    <tr>
                        <td data-label="Patient">
                            <span class="physio-exercise-details__patient-name" x-text="row.patient_name"></span>
                            <span class="physio-exercise-details__patient-id" x-show="row.patient_user_id" x-text="'#' + row.patient_user_id"></span>
                        </td>
                        <td data-label="Session date" x-text="row.date || '—'"></td>
                        <td data-label="Injury" x-text="row.injury_id ? '#' + row.injury_id : '—'"></td>
                        <td data-label="Session" x-text="'#' + row.session_id"></td>
                        <td data-label="Record" x-text="'#' + row.session_exercise_id"></td>
                        <td data-label="Sets" x-text="row.sets !== null ? row.sets : '—'"></td>
                        <td data-label="Reps" x-text="row.reps !== null ? row.reps : '—'"></td>
                        <td data-label="Weight" x-text="row.weight_label"></td>
                        <td data-label="Duration" x-text="row.duration_label"></td>
                        <td data-label="Notes" class="physio-exercise-details__notes-cell" x-text="row.notes || '—'"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <section class="physio-exercise-details__pagination" x-show="sessionUsagePagination.last_page > 1" x-cloak aria-label="Session usage pagination">
        <div class="physio-exercise-details__pagination-wrap">
            <p class="physio-exercise-details__pagination-info">
                Showing <strong x-text="sessionUsagePagination.from"></strong>–<strong x-text="sessionUsagePagination.to"></strong>
                of <strong x-text="formatCount(sessionUsagePagination.total)"></strong>
            </p>
            <div class="physio-exercise-details__pagination-controls" role="navigation" aria-label="Page navigation">
                <button type="button" class="physio-exercise-details__page-btn physio-exercise-details__page-btn--arrow" aria-label="Previous page" x-bind:disabled="sessionUsagePagination.current_page <= 1" x-on:click="goToSessionUsagePage(sessionUsagePagination.current_page - 1)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                </button>
                <template x-for="pageNum in sessionUsageVisiblePages()" x-bind:key="'usage-page-' + pageNum">
                    <button type="button" class="physio-exercise-details__page-btn" x-bind:class="{ 'physio-exercise-details__page-btn--active': pageNum === sessionUsagePagination.current_page }" x-bind:aria-current="pageNum === sessionUsagePagination.current_page ? 'page' : false" x-on:click="goToSessionUsagePage(pageNum)" x-text="pageNum"></button>
                </template>
                <button type="button" class="physio-exercise-details__page-btn physio-exercise-details__page-btn--arrow" aria-label="Next page" x-bind:disabled="sessionUsagePagination.current_page >= sessionUsagePagination.last_page" x-on:click="goToSessionUsagePage(sessionUsagePagination.current_page + 1)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </button>
            </div>
        </div>
    </section>
</div>
