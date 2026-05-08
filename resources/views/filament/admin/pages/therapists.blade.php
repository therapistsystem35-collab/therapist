<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/therapists.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card therapists-page">
            <header class="therapists-page__header">
                <div>
                    <h1 class="therapists-page__title">Therapists</h1>
                    <p class="therapists-page__subtitle">
                        Manage therapist accounts, subscriptions, verification, and storage usage in one place.
                    </p>
                </div>
            </header>

            <section class="therapists-page__toolbar" aria-label="Therapist filters">
                <div class="therapists-page__filterbar">
                    <div class="therapists-page__filterbar-left" role="group" aria-label="Filter controls">
                        <div class="therapists-page__filter therapists-page__filterbar-search">
                            <label class="therapists-page__label" for="therapist-search">Search</label>
                            <input
                                id="therapist-search"
                                name="search"
                                type="search"
                                class="therapists-page__input"
                                placeholder="Search by name or email..."
                            />
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-status">Status</label>
                            <select id="filter-status" class="therapists-page__select">
                                <option>All account statuses</option>
                                <option>Active</option>
                                <option>Suspended</option>
                            </select>
                        </div>

                        <div class="therapists-page__filter therapists-page__filterbar-filter">
                            <label class="therapists-page__label" for="filter-subscription">Subscription</label>
                            <select id="filter-subscription" class="therapists-page__select">
                                <option>All plans</option>
                                <option>Basic</option>
                                <option>Professional</option>
                                <option>Enterprise</option>
                                <option>Trial</option>
                            </select>
                        </div>
                    </div>

                    <div class="therapists-page__filterbar-right" aria-label="Top action">
                        <button class="therapists-page__primary-btn" type="button" onclick="openAddTherapist()">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 5v14"></path>
                                <path d="M5 12h14"></path>
                            </svg>
                            Add therapist
                        </button>
                    </div>
                </div>
            </section>

            <section class="therapists-page__table-scroller" aria-label="Therapists table">
                <div class="therapists-page__table-wrap">
                    <table class="therapists-page__table">
                        <thead>
                            <tr>
                                <th>Therapist Name</th>
                                <th>Phone Number</th>
                                <th>Email</th>
                                <th>Subscription Status</th>
                                <th>Patients Count</th>
                                <th>Storage Used</th>
                                <th>Account Status</th>
                                <th class="therapists-page__actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <div class="therapists-page__name">
                                        <span class="therapists-page__avatar" aria-hidden="true">MC</span>
                                        <div class="therapists-page__name-meta">
                                            <p class="therapists-page__name-title">
                                                <a href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 1]) }}"
                                                   class="therapists-page__name-link">
                                                    Dr. Maya Chen
                                                </a>
                                            </p>
                                            <p class="therapists-page__name-sub">Telehealth · Orthopedics</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="therapists-page__phone">+1 (555) 010-1001</span>
                                </td>
                                <td>maya.chen@example.com</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                </td>
                                <td><strong>42</strong></td>
                                <td>
                                    <div class="therapists-page__storage">
                                        <div class="therapists-page__storage-top">
                                            <span class="therapists-page__storage-usage">620 GB / 1 TB</span>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--success">Normal</span>
                                        </div>
                                        <div class="therapists-page__progress" aria-hidden="true">
                                            <div class="therapists-page__progress-bar" style="--progress: 62%; --bar-color: #3e6ab3;"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                </td>
                                <td class="therapists-page__actions-col">
                                    <div class="therapists-page__row-actions" role="group" aria-label="Therapist actions">
                                        <a class="therapists-page__action-btn" href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 1]) }}" aria-label="View therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn" href="#" aria-label="Edit therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn therapists-page__action-btn--danger" href="#" aria-label="Delete therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M3 6h18"></path>
                                                <path d="M8 6V4h8v2"></path>
                                                <path d="M6 6l1 16h10l1-16"></path>
                                                <path d="M10 11v6"></path>
                                                <path d="M14 11v6"></path>
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="therapists-page__name">
                                        <span class="therapists-page__avatar" aria-hidden="true">EB</span>
                                        <div class="therapists-page__name-meta">
                                            <p class="therapists-page__name-title">
                                                <a href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 2]) }}"
                                                   class="therapists-page__name-link">
                                                    Dr. Ethan Brooks
                                                </a>
                                            </p>
                                            <p class="therapists-page__name-sub">Sports Rehab · Manual therapy</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="therapists-page__phone">+1 (555) 010-1002</span>
                                </td>
                                <td>ethan.brooks@example.com</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Trial</span>
                                </td>
                                <td><strong>15</strong></td>
                                <td>
                                    <div class="therapists-page__storage">
                                        <div class="therapists-page__storage-top">
                                            <span class="therapists-page__storage-usage">870 GB / 1 TB</span>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--danger">Full</span>
                                        </div>
                                        <div class="therapists-page__progress" aria-hidden="true">
                                            <div class="therapists-page__progress-bar" style="--progress: 87%; --bar-color: #b91c1c;"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--danger">Suspended</span>
                                </td>
                                <td class="therapists-page__actions-col">
                                    <div class="therapists-page__row-actions" role="group" aria-label="Therapist actions">
                                        <a class="therapists-page__action-btn" href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 2]) }}" aria-label="View therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn" href="#" aria-label="Edit therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn therapists-page__action-btn--danger" href="#" aria-label="Delete therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M3 6h18"></path>
                                                <path d="M8 6V4h8v2"></path>
                                                <path d="M6 6l1 16h10l1-16"></path>
                                                <path d="M10 11v6"></path>
                                                <path d="M14 11v6"></path>
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="therapists-page__name">
                                        <span class="therapists-page__avatar" aria-hidden="true">SA</span>
                                        <div class="therapists-page__name-meta">
                                            <p class="therapists-page__name-title">
                                                <a href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 3]) }}"
                                                   class="therapists-page__name-link">
                                                    Dr. Sofia Alvarez
                                                </a>
                                            </p>
                                            <p class="therapists-page__name-sub">Chronic pain · Rehab planning</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="therapists-page__phone">+1 (555) 010-1003</span>
                                </td>
                                <td>sofia.alvarez@example.com</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--danger">Expired</span>
                                </td>
                                <td><strong>33</strong></td>
                                <td>
                                    <div class="therapists-page__storage">
                                        <div class="therapists-page__storage-top">
                                            <span class="therapists-page__storage-usage">1.9 TB / 2 TB</span>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--warning">Warning</span>
                                        </div>
                                        <div class="therapists-page__progress" aria-hidden="true">
                                            <div class="therapists-page__progress-bar" style="--progress: 95%; --bar-color: #b45309;"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--danger">Suspended</span>
                                </td>
                                <td class="therapists-page__actions-col">
                                    <div class="therapists-page__row-actions" role="group" aria-label="Therapist actions">
                                        <a class="therapists-page__action-btn" href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 3]) }}" aria-label="View therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn" href="#" aria-label="Edit therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn therapists-page__action-btn--danger" href="#" aria-label="Delete therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M3 6h18"></path>
                                                <path d="M8 6V4h8v2"></path>
                                                <path d="M6 6l1 16h10l1-16"></path>
                                                <path d="M10 11v6"></path>
                                                <path d="M14 11v6"></path>
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="therapists-page__name">
                                        <span class="therapists-page__avatar" aria-hidden="true">NP</span>
                                        <div class="therapists-page__name-meta">
                                            <p class="therapists-page__name-title">
                                                <a href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 4]) }}"
                                                   class="therapists-page__name-link">
                                                    Dr. Noah Patel
                                                </a>
                                            </p>
                                            <p class="therapists-page__name-sub">Neuro rehab · Balance training</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="therapists-page__phone">+1 (555) 010-1004</span>
                                </td>
                                <td>noah.patel@example.com</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                </td>
                                <td><strong>65</strong></td>
                                <td>
                                    <div class="therapists-page__storage">
                                        <div class="therapists-page__storage-top">
                                            <span class="therapists-page__storage-usage">3.2 TB / 4 TB</span>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--success">Normal</span>
                                        </div>
                                        <div class="therapists-page__progress" aria-hidden="true">
                                            <div class="therapists-page__progress-bar" style="--progress: 80%; --bar-color: #3e6ab3;"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                </td>
                                <td class="therapists-page__actions-col">
                                    <div class="therapists-page__row-actions" role="group" aria-label="Therapist actions">
                                        <a class="therapists-page__action-btn" href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 4]) }}" aria-label="View therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn" href="#" aria-label="Edit therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn therapists-page__action-btn--danger" href="#" aria-label="Delete therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M3 6h18"></path>
                                                <path d="M8 6V4h8v2"></path>
                                                <path d="M6 6l1 16h10l1-16"></path>
                                                <path d="M10 11v6"></path>
                                                <path d="M14 11v6"></path>
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="therapists-page__name">
                                        <span class="therapists-page__avatar" aria-hidden="true">AJ</span>
                                        <div class="therapists-page__name-meta">
                                            <p class="therapists-page__name-title">
                                                <a href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 5]) }}"
                                                   class="therapists-page__name-link">
                                                    Dr. Amara Johnson
                                                </a>
                                            </p>
                                            <p class="therapists-page__name-sub">Cardio rehab · Strength & conditioning</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="therapists-page__phone">+1 (555) 010-1005</span>
                                </td>
                                <td>amara.johnson@example.com</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--danger">Expired</span>
                                </td>
                                <td><strong>24</strong></td>
                                <td>
                                    <div class="therapists-page__storage">
                                        <div class="therapists-page__storage-top">
                                            <span class="therapists-page__storage-usage">950 GB / 1 TB</span>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--danger">Full</span>
                                        </div>
                                        <div class="therapists-page__progress" aria-hidden="true">
                                            <div class="therapists-page__progress-bar" style="--progress: 95%; --bar-color: #b91c1c;"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--danger">Suspended</span>
                                </td>
                                <td class="therapists-page__actions-col">
                                    <div class="therapists-page__row-actions" role="group" aria-label="Therapist actions">
                                        <a class="therapists-page__action-btn" href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 5]) }}" aria-label="View therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn" href="#" aria-label="Edit therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn therapists-page__action-btn--danger" href="#" aria-label="Delete therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M3 6h18"></path>
                                                <path d="M8 6V4h8v2"></path>
                                                <path d="M6 6l1 16h10l1-16"></path>
                                                <path d="M10 11v6"></path>
                                                <path d="M14 11v6"></path>
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="therapists-page__name">
                                        <span class="therapists-page__avatar" aria-hidden="true">LW</span>
                                        <div class="therapists-page__name-meta">
                                            <p class="therapists-page__name-title">
                                                <a href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 6]) }}"
                                                   class="therapists-page__name-link">
                                                    Dr. Liam Wright
                                                </a>
                                            </p>
                                            <p class="therapists-page__name-sub">Rehab planning · Mobility</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="therapists-page__phone">+1 (555) 010-1006</span>
                                </td>
                                <td>liam.wright@example.com</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Trial</span>
                                </td>
                                <td><strong>12</strong></td>
                                <td>
                                    <div class="therapists-page__storage">
                                        <div class="therapists-page__storage-top">
                                            <span class="therapists-page__storage-usage">120 GB / 500 GB</span>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--success">Normal</span>
                                        </div>
                                        <div class="therapists-page__progress" aria-hidden="true">
                                            <div class="therapists-page__progress-bar" style="--progress: 24%; --bar-color: #3e6ab3;"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--success">Active</span>
                                </td>
                                <td class="therapists-page__actions-col">
                                    <div class="therapists-page__row-actions" role="group" aria-label="Therapist actions">
                                        <a class="therapists-page__action-btn" href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 6]) }}" aria-label="View therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn" href="#" aria-label="Edit therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn therapists-page__action-btn--danger" href="#" aria-label="Delete therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M3 6h18"></path>
                                                <path d="M8 6V4h8v2"></path>
                                                <path d="M6 6l1 16h10l1-16"></path>
                                                <path d="M10 11v6"></path>
                                                <path d="M14 11v6"></path>
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>

                            <tr>
                                <td>
                                    <div class="therapists-page__name">
                                        <span class="therapists-page__avatar" aria-hidden="true">GK</span>
                                        <div class="therapists-page__name-meta">
                                            <p class="therapists-page__name-title">Dr. Grace Kim</p>
                                            <p class="therapists-page__name-sub">Pediatric rehab · Developmental care</p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="therapists-page__phone">+1 (555) 010-1007</span>
                                </td>
                                <td>grace.kim@example.com</td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Trial</span>
                                </td>
                                <td><strong>58</strong></td>
                                <td>
                                    <div class="therapists-page__storage">
                                        <div class="therapists-page__storage-top">
                                            <span class="therapists-page__storage-usage">440 GB / 500 GB</span>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--danger">Full</span>
                                        </div>
                                        <div class="therapists-page__progress" aria-hidden="true">
                                            <div class="therapists-page__progress-bar" style="--progress: 88%; --bar-color: #b91c1c;"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="admin-dashboard__badge admin-dashboard__badge--danger">Suspended</span>
                                </td>
                                <td class="therapists-page__actions-col">
                                    <div class="therapists-page__row-actions" role="group" aria-label="Therapist actions">
                                        <a class="therapists-page__action-btn" href="{{ \App\Filament\Admin\Pages\TherapistDetails::getUrl(['therapist_id' => 6]) }}" aria-label="View therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M1.5 12s4-7.5 10.5-7.5S22.5 12 22.5 12s-4 7.5-10.5 7.5S1.5 12 1.5 12z"></path>
                                                <circle cx="12" cy="12" r="3"></circle>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn" href="#" aria-label="Edit therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M12 20h9"></path>
                                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"></path>
                                            </svg>
                                        </a>
                                        <a class="therapists-page__action-btn therapists-page__action-btn--danger" href="#" aria-label="Delete therapist" onclick="return false;">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M3 6h18"></path>
                                                <path d="M8 6V4h8v2"></path>
                                                <path d="M6 6l1 16h10l1-16"></path>
                                                <path d="M10 11v6"></path>
                                                <path d="M14 11v6"></path>
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="therapists-page__details" aria-label="Selected therapist summary">
                <div class="therapists-page__details-card">
                    <div class="therapists-page__details-head">
                        <h2 class="therapists-page__details-title">Selected therapist summary</h2>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Placeholder</span>
                    </div>

                    <p class="therapists-page__details-empty">
                        Select a therapist from the table to preview their profile, verification state, subscription details, and storage usage.
                    </p>

                    <div class="therapists-page__details-grid" aria-hidden="true">
                        <article class="therapists-page__detail-metric">
                            <p class="therapists-page__metric-label">Verification</p>
                            <p class="therapists-page__metric-value">
                                <span class="admin-dashboard__badge admin-dashboard__badge--warning">Pending</span>
                            </p>
                        </article>

                        <article class="therapists-page__detail-metric">
                            <p class="therapists-page__metric-label">Subscription</p>
                            <p class="therapists-page__metric-value">
                                <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Professional · Trial</span>
                            </p>
                        </article>

                        <article class="therapists-page__detail-metric">
                            <p class="therapists-page__metric-label">Storage</p>
                            <p class="therapists-page__metric-value">87% used</p>
                        </article>
                    </div>
                </div>
            </section>
        </div>
    </div>

    @include('filament.admin.TherapistPage.AddTherapist')

    <script src="/js/filament/Therapist/AddTherapistJS.js" defer></script>
</x-filament::page>
