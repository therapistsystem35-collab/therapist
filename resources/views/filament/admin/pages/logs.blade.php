<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/logs.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card logs-page">
            <header class="logs-page__header">
                <div>
                    <h1 class="logs-page__title">Logs</h1>
                    <p class="logs-page__subtitle">
                        Audit-style activity history for admin and system events. UI-only preview.
                    </p>
                </div>

                <div class="logs-page__header-meta" aria-label="Log context">
                    <span class="logs-page__pill">Admin view</span>
                </div>
            </header>

            @php
                $logs = [
                    [
                        'datetime' => '2026-03-20 09:12',
                        'user' => 'maya.chen@example.com',
                        'role' => 'Admin',
                        'action' => 'Login',
                        'target' => 'Therapist Dashboard',
                        'status' => 'Success',
                    ],
                    [
                        'datetime' => '2026-03-20 08:41',
                        'user' => 'system@platform.local',
                        'role' => 'System',
                        'action' => 'Upload file',
                        'target' => 'Patient attachments',
                        'status' => 'Security Alert',
                    ],
                    [
                        'datetime' => '2026-03-19 18:03',
                        'user' => 'ethan.brooks@example.com',
                        'role' => 'Therapist',
                        'action' => 'Updated patient',
                        'target' => 'PT-0247 · Medical notes',
                        'status' => 'Success',
                    ],
                    [
                        'datetime' => '2026-03-19 16:27',
                        'user' => 'system@platform.local',
                        'role' => 'System',
                        'action' => 'Changed subscription',
                        'target' => 'Therapist billing schedule',
                        'status' => 'Failed',
                    ],
                    [
                        'datetime' => '2026-03-19 13:10',
                        'user' => 'noah.patel@example.com',
                        'role' => 'Therapist',
                        'action' => 'Changed password',
                        'target' => 'Account credentials',
                        'status' => 'Success',
                    ],
                    [
                        'datetime' => '2026-03-19 10:54',
                        'user' => 'grace.kim@example.com',
                        'role' => 'Therapist',
                        'action' => 'Upload file',
                        'target' => 'Exercises export',
                        'status' => 'Denied',
                    ],
                    [
                        'datetime' => '2026-03-18 21:22',
                        'user' => 'system@platform.local',
                        'role' => 'System',
                        'action' => 'Login',
                        'target' => 'Background jobs',
                        'status' => 'Failed',
                    ],
                    [
                        'datetime' => '2026-03-18 15:06',
                        'user' => 'admin@platform.local',
                        'role' => 'Admin',
                        'action' => 'Changed subscription',
                        'target' => 'Plan: Professional → Enterprise',
                        'status' => 'Success',
                    ],
                ];

                $statusToBadge = function (string $status): string {
                    return match ($status) {
                        'Success' => 'success',
                        'Denied' => 'warning',
                        'Security Alert' => 'danger',
                        default => 'danger', // Failed
                    };
                };
            @endphp

            <section class="logs-page__filters" aria-label="Log filters">
                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-search">Search</label>
                    <input
                        id="log-search"
                        name="search"
                        type="search"
                        class="logs-page__input"
                        placeholder="Search user, action, or target..."
                    />
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-user-type">Filter by user type</label>
                    <select id="log-user-type" class="logs-page__select">
                        <option>All users</option>
                        <option>Admin</option>
                        <option>Therapist</option>
                        <option>System</option>
                    </select>
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-action-type">Filter by action type</label>
                    <select id="log-action-type" class="logs-page__select">
                        <option>All actions</option>
                        <option>Login</option>
                        <option>Upload file</option>
                        <option>Updated patient</option>
                        <option>Changed subscription</option>
                        <option>Changed password</option>
                    </select>
                </div>

                <div class="logs-page__filter">
                    <label class="logs-page__label" for="log-date">Filter by date</label>
                    <select id="log-date" class="logs-page__select">
                        <option>Last 24 hours</option>
                        <option>Last 7 days</option>
                        <option>Last 30 days</option>
                        <option>Custom range</option>
                    </select>
                </div>
            </section>

            <section class="logs-page__layout" aria-label="Logs content">
                <aside class="logs-page__side" aria-label="Log summaries">
                    <div class="logs-page__side-grid">
                        <article class="logs-page__summary-card">
                            <p class="logs-page__summary-label">Logins today</p>
                            <p class="logs-page__summary-value">12</p>
                            <p class="logs-page__summary-meta">Successful login events</p>
                        </article>

                        <article class="logs-page__summary-card">
                            <p class="logs-page__summary-label">Failed actions</p>
                            <p class="logs-page__summary-value">4</p>
                            <p class="logs-page__summary-meta">Needs investigation</p>
                        </article>

                        <article class="logs-page__summary-card">
                            <p class="logs-page__summary-label">Admin actions</p>
                            <p class="logs-page__summary-value">7</p>
                            <p class="logs-page__summary-meta">Privileged changes</p>
                        </article>

                        <article class="logs-page__summary-card">
                            <p class="logs-page__summary-label">Security alerts</p>
                            <p class="logs-page__summary-value">2</p>
                            <p class="logs-page__summary-meta">Flagged activity</p>
                        </article>
                    </div>
                </aside>

                <main class="logs-page__main" aria-label="Logs table">
                    <div class="logs-page__table-wrap">
                        <table class="logs-page__table">
                            <thead>
                                <tr>
                                    <th>Date/Time</th>
                                    <th>User</th>
                                    <th>Role</th>
                                    <th>Action</th>
                                    <th>Target</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($logs as $log)
                                    <tr>
                                        <td class="logs-page__datetime">{{ $log['datetime'] }}</td>
                                        <td>
                                            <div class="logs-page__user">
                                                <span class="logs-page__avatar" aria-hidden="true">
                                                    {{ strtoupper(mb_substr(explode('@', $log['user'])[0], 0, 2)) }}
                                                </span>
                                                <div class="logs-page__user-meta">
                                                    <p class="logs-page__user-name">{{ $log['user'] }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td>{{ $log['role'] }}</td>
                                        <td>{{ $log['action'] }}</td>
                                        <td>
                                            <span class="logs-page__target">{{ $log['target'] }}</span>
                                        </td>
                                        <td>
                                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $statusToBadge($log['status']) }}">
                                                {{ $log['status'] }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </main>
            </section>
        </div>
    </div>
</x-filament::page>
