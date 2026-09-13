<section class="exercises-page__stats admin-exercise-details__usage-stats" aria-label="Session usage statistics">
    <article class="exercises-page__stat-card admin-exercise-details__usage-stat-card admin-exercise-details__usage-stat-card--records">
        <p class="exercises-page__stat-label">Matching records</p>
        <p class="exercises-page__stat-value" x-text="formatCount(sessionUsage.stats.total)"></p>
        <p class="exercises-page__stat-meta" x-show="sessionUsage.pagination.capped" x-cloak>Capped at 5,000 rows (100 pages)</p>
        <p class="exercises-page__stat-meta" x-show="!sessionUsage.pagination.capped" x-cloak>Rows matching current filters</p>
    </article>
    <article class="exercises-page__stat-card admin-exercise-details__usage-stat-card admin-exercise-details__usage-stat-card--sessions">
        <p class="exercises-page__stat-label">Unique sessions</p>
        <p class="exercises-page__stat-value" x-text="formatCount(sessionUsage.stats.unique_sessions)"></p>
        <p class="exercises-page__stat-meta">
            Across <span x-text="formatCount(sessionUsage.stats.unique_patients)"></span>
            <span x-text="sessionUsage.stats.unique_patients === 1 ? 'patient account' : 'patient accounts'"></span>
        </p>
    </article>
</section>

<div class="exercises-page__filters admin-exercise-details__usage-filters" aria-label="Filter session usage">
    <div class="admin-exercise-details__usage-filters-row">
        <div class="exercises-page__filter-search admin-exercise-details__usage-search">
            <svg class="exercises-page__filter-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="currentColor" d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z"/>
            </svg>
            <input type="search" class="exercises-page__filter-input" placeholder="Search patient or therapist name…" x-model.debounce.300ms="sessionUsage.filters.search" autocomplete="off" />
        </div>

        <label class="exercises-page__filter-field admin-exercise-details__usage-therapist">
            <span class="exercises-page__filter-label">Therapist</span>
            <select class="exercises-page__filter-select" x-model="sessionUsage.filters.therapist_id">
                <option value="">All therapists</option>
                <template x-for="therapist in sessionUsage.therapistOptions" :key="therapist.user_id">
                    <option x-bind:value="String(therapist.user_id)" x-text="therapist.label"></option>
                </template>
            </select>
        </label>

        <div class="exercises-page__filter-actions admin-exercise-details__usage-filter-actions">
            <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--section-edit" x-on:click="resetSessionUsageFilters()">
                <span class="pcd-btn__label">Reset filters</span>
            </button>
        </div>
    </div>

    <p class="exercises-page__filter-summary admin-exercise-details__usage-filter-summary" x-show="sessionUsageHasActiveFilters()" x-cloak>
        Filters active — page <span x-text="sessionUsage.pagination.current_page"></span> of <span x-text="sessionUsage.pagination.last_page"></span>
    </p>
</div>

<div
    class="admin-exercise-details__usage-table-area tl-loading-section-anchor tl-loading-section-anchor--min"
    x-bind:aria-busy="sessionUsage.loading ? 'true' : 'false'"
>
    <x-loading.section-overlay
        alpine-show="sessionUsage.loading"
        variant="spinner"
        message="Loading session usage…"
    />

    <div
        x-show="!sessionUsage.loading && sessionUsage.loaded && sessionUsage.rows.length === 0"
        x-cloak
    >
        <x-ui.empty-state
            x-show="sessionUsageHasActiveFilters()"
            title="No rows match the current filters"
            description="Try adjusting or clearing your filters."
            icon="magnifying-glass"
            size="compact"
        />
        <x-ui.empty-state
            x-show="!sessionUsageHasActiveFilters()"
            title="No session usage yet"
            description="This exercise is not assigned to any workout session yet."
            icon="heart"
            size="compact"
        />
    </div>

    <div class="admin-exercise-details__table-wrap" x-show="!sessionUsage.loading && sessionUsage.rows.length > 0" x-cloak>
        <table class="admin-exercise-details__table">
            <thead>
                <tr>
                    <th scope="col">Patient ID</th>
                    <th scope="col">Therapist</th>
                    <th scope="col">Date</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="row in sessionUsage.rows" x-bind:key="row.session_exercise_id">
                    <tr>
                        <td data-label="Patient ID"><span x-text="row.patient_user_id ? '#' + row.patient_user_id : '—'"></span></td>
                        <td data-label="Therapist" x-text="row.therapist_name"></td>
                        <td data-label="Date" x-text="row.date || '—'"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <section class="admin-exercise-details__pagination" x-show="!sessionUsage.loading && sessionUsage.pagination.last_page > 1" x-cloak aria-label="Session usage pagination">
        <div class="admin-exercise-details__pagination-wrap">
            <p class="admin-exercise-details__pagination-info">
                Showing <strong x-text="sessionUsage.pagination.from"></strong>–<strong x-text="sessionUsage.pagination.to"></strong>
                of <strong x-text="formatCount(sessionUsage.pagination.total)"></strong>
                <span x-show="sessionUsage.pagination.capped" x-cloak> (max 5,000 displayed)</span>
            </p>
            <div class="admin-exercise-details__pagination-controls" role="navigation" aria-label="Page navigation">
                <button type="button" class="admin-exercise-details__page-btn admin-exercise-details__page-btn--arrow" aria-label="Previous page" x-bind:disabled="sessionUsage.pagination.current_page <= 1 || sessionUsage.loading" x-on:click="goToSessionUsagePage(sessionUsage.pagination.current_page - 1)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                </button>
                <template x-for="pageNum in sessionUsageVisiblePages()" x-bind:key="'usage-page-' + pageNum">
                    <button type="button" class="admin-exercise-details__page-btn" x-bind:class="{ 'admin-exercise-details__page-btn--active': pageNum === sessionUsage.pagination.current_page }" x-bind:disabled="sessionUsage.loading" x-bind:aria-current="pageNum === sessionUsage.pagination.current_page ? 'page' : false" x-on:click="goToSessionUsagePage(pageNum)" x-text="pageNum"></button>
                </template>
                <button type="button" class="admin-exercise-details__page-btn admin-exercise-details__page-btn--arrow" aria-label="Next page" x-bind:disabled="sessionUsage.pagination.current_page >= sessionUsage.pagination.last_page || sessionUsage.loading" x-on:click="goToSessionUsagePage(sessionUsage.pagination.current_page + 1)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </button>
            </div>
        </div>
    </section>
</div>
