<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/patients.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card patients-page">
            <header class="patients-page__header">
                <div>
                    <h1 class="patients-page__title">Patients</h1>
                    <p class="patients-page__subtitle">
                        This page provides a system-level overview of patient accounts and assignments.
                    </p>
                </div>
            </header>

            <section class="patients-page__toolbar" aria-label="Patient filters and search">
                <div class="patients-page__search">
                    <label class="patients-page__label" for="patient-search">Search</label>
                    <input
                        id="patient-search"
                        name="search"
                        type="search"
                        class="patients-page__input"
                        placeholder="Search by name or email..."
                    />
                </div>

                <div class="patients-page__filters" role="group" aria-label="Filter controls">
                    <div class="patients-page__filter">
                        <label class="patients-page__label" for="filter-therapist">Filter by therapist</label>
                        <select id="filter-therapist" class="patients-page__select">
                            <option>All therapists</option>
                            <option>Dr. Maya Chen</option>
                            <option>Dr. Ethan Brooks</option>
                            <option>Dr. Noah Patel</option>
                            <option>Dr. Sofia Alvarez</option>
                        </select>
                    </div>

                    <div class="patients-page__filter">
                        <label class="patients-page__label" for="filter-status">Filter by account status</label>
                        <select id="filter-status" class="patients-page__select">
                            <option>All account statuses</option>
                            <option>Active</option>
                            <option>Pending</option>
                            <option>Disabled</option>
                        </select>
                    </div>

                    <div class="patients-page__filter">
                        <label class="patients-page__label" for="filter-date">Filter by registration date</label>
                        <select id="filter-date" class="patients-page__select">
                            <option>Any time</option>
                            <option>Last 30 days</option>
                            <option>Last 90 days</option>
                            <option>Older than 90 days</option>
                        </select>
                    </div>
                </div>
            </section>

            <section class="patients-page__table-scroller" aria-label="Patients table">
                <div class="patients-page__table-wrap">
                    <table class="patients-page__table">
                        <thead>
                            <tr>
                                <th>Patient Name</th>
                                <th>Assigned Therapist</th>
                                <th>Status</th>
                                <th>Registration Date</th>
                                <th>Last Activity</th>
                                <th class="patients-page__actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <div class="patients-page__name">
                                        <span class="patients-page__avatar" aria-hidden="true">JA</span>
                                        <div class="patients-page__name-meta">
                                            <p class="patients-page__name-title">John Anderson</p>
                                            <p class="patients-page__name-sub">Patient ID: PT-0192</p>
                                        </div>
                                    </div>
                                </td>
                                <td>Dr. Maya Chen</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                </td>
                                <td>2025-01-18</td>
                                <td>Today · 10:22 AM</td>
                                <td class="patients-page__actions-col">
                                    <details class="patients-page__actions">
                                        <summary class="patients-page__actions-trigger" aria-label="Actions">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M5 12h.01"></path>
                                                <path d="M12 12h.01"></path>
                                                <path d="M19 12h.01"></path>
                                            </svg>
                                        </summary>
                                        <div class="patients-page__actions-panel" role="menu" aria-label="Patient actions">
                                            <a class="patients-page__action-item" href="#" onclick="return false;">View profile</a>
                                            <a class="patients-page__action-item" href="#" onclick="return false;">View therapist</a>
                                            <a class="patients-page__action-item patients-page__action-item--danger" href="#" onclick="return false;">Disable account</a>
                                        </div>
                                    </details>
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="patients-page__name">
                                        <span class="patients-page__avatar" aria-hidden="true">MR</span>
                                        <div class="patients-page__name-meta">
                                            <p class="patients-page__name-title">Maria Rivera</p>
                                            <p class="patients-page__name-sub">Patient ID: PT-0247</p>
                                        </div>
                                    </div>
                                </td>
                                <td>Dr. Ethan Brooks</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--warning">Pending</span>
                                </td>
                                <td>2025-03-02</td>
                                <td>Yesterday · 6:41 PM</td>
                                <td class="patients-page__actions-col">
                                    <details class="patients-page__actions">
                                        <summary class="patients-page__actions-trigger" aria-label="Actions">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M5 12h.01"></path>
                                                <path d="M12 12h.01"></path>
                                                <path d="M19 12h.01"></path>
                                            </svg>
                                        </summary>
                                        <div class="patients-page__actions-panel" role="menu" aria-label="Patient actions">
                                            <a class="patients-page__action-item" href="#" onclick="return false;">View profile</a>
                                            <a class="patients-page__action-item" href="#" onclick="return false;">View therapist</a>
                                            <a class="patients-page__action-item patients-page__action-item--danger" href="#" onclick="return false;">Disable account</a>
                                        </div>
                                    </details>
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="patients-page__name">
                                        <span class="patients-page__avatar" aria-hidden="true">SK</span>
                                        <div class="patients-page__name-meta">
                                            <p class="patients-page__name-title">Samuel Kim</p>
                                            <p class="patients-page__name-sub">Patient ID: PT-0111</p>
                                        </div>
                                    </div>
                                </td>
                                <td>Dr. Noah Patel</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--danger">Disabled</span>
                                </td>
                                <td>2024-11-09</td>
                                <td>2 weeks ago · 1:09 PM</td>
                                <td class="patients-page__actions-col">
                                    <details class="patients-page__actions">
                                        <summary class="patients-page__actions-trigger" aria-label="Actions">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M5 12h.01"></path>
                                                <path d="M12 12h.01"></path>
                                                <path d="M19 12h.01"></path>
                                            </svg>
                                        </summary>
                                        <div class="patients-page__actions-panel" role="menu" aria-label="Patient actions">
                                            <a class="patients-page__action-item" href="#" onclick="return false;">View profile</a>
                                            <a class="patients-page__action-item" href="#" onclick="return false;">View therapist</a>
                                            <a class="patients-page__action-item patients-page__action-item--danger" href="#" onclick="return false;">Disable account</a>
                                        </div>
                                    </details>
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="patients-page__name">
                                        <span class="patients-page__avatar" aria-hidden="true">EL</span>
                                        <div class="patients-page__name-meta">
                                            <p class="patients-page__name-title">Emma Lee</p>
                                            <p class="patients-page__name-sub">Patient ID: PT-0310</p>
                                        </div>
                                    </div>
                                </td>
                                <td>Dr. Sofia Alvarez</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                </td>
                                <td>2025-06-22</td>
                                <td>Today · 8:03 AM</td>
                                <td class="patients-page__actions-col">
                                    <details class="patients-page__actions">
                                        <summary class="patients-page__actions-trigger" aria-label="Actions">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M5 12h.01"></path>
                                                <path d="M12 12h.01"></path>
                                                <path d="M19 12h.01"></path>
                                            </svg>
                                        </summary>
                                        <div class="patients-page__actions-panel" role="menu" aria-label="Patient actions">
                                            <a class="patients-page__action-item" href="#" onclick="return false;">View profile</a>
                                            <a class="patients-page__action-item" href="#" onclick="return false;">View therapist</a>
                                            <a class="patients-page__action-item patients-page__action-item--danger" href="#" onclick="return false;">Disable account</a>
                                        </div>
                                    </details>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</x-filament::page>
