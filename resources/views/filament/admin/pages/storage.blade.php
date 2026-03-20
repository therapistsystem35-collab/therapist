<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/storage.css') }}" rel="stylesheet">

    <div class="admin-page-shell">
        <div class="admin-page-shell__card storage-page">
            <header class="storage-page__header">
                <div>
                    <h1 class="storage-page__title">Storage</h1>
                    <p class="storage-page__subtitle">
                        Monitor file storage usage across therapists with clear capacity indicators and alerts.
                    </p>
                </div>
            </header>

            <section class="storage-page__summary" aria-label="Storage summary cards">
                <article class="storage-page__summary-card">
                    <p class="storage-page__summary-label">Total storage used</p>
                    <p class="storage-page__summary-value">86.4 TB</p>
                    <p class="storage-page__summary-meta">Across all therapist workspaces</p>
                </article>

                <article class="storage-page__summary-card">
                    <p class="storage-page__summary-label">Total storage available</p>
                    <p class="storage-page__summary-value">102.0 TB</p>
                    <p class="storage-page__summary-meta">Pooled capacity remaining</p>
                </article>

                <article class="storage-page__summary-card">
                    <p class="storage-page__summary-label">Therapists near limit</p>
                    <p class="storage-page__summary-value">9</p>
                    <p class="storage-page__summary-meta">Utilization above 80%</p>
                </article>

                <article class="storage-page__summary-card">
                    <p class="storage-page__summary-label">Heavy file usage alerts</p>
                    <p class="storage-page__summary-value">3</p>
                    <p class="storage-page__summary-meta">Warning + Full statuses</p>
                </article>
            </section>

            @php
                $rows = [
                    ['id' => 1, 'name' => 'Dr. Maya Chen', 'files' => 312, 'used' => '620 GB', 'limit' => '1 TB', 'percent' => 62, 'status' => 'Normal'],
                    ['id' => 2, 'name' => 'Dr. Ethan Brooks', 'files' => 845, 'used' => '870 GB', 'limit' => '1 TB', 'percent' => 87, 'status' => 'Warning'],
                    ['id' => 3, 'name' => 'Dr. Sofia Alvarez', 'files' => 1240, 'used' => '1.9 TB', 'limit' => '2 TB', 'percent' => 95, 'status' => 'Full'],
                    ['id' => 4, 'name' => 'Dr. Noah Patel', 'files' => 510, 'used' => '3.2 TB', 'limit' => '4 TB', 'percent' => 80, 'status' => 'Warning'],
                    ['id' => 5, 'name' => 'Dr. Grace Kim', 'files' => 201, 'used' => '440 GB', 'limit' => '500 GB', 'percent' => 88, 'status' => 'Warning'],
                ];

                $badge = function (string $status): string {
                    return match ($status) {
                        'Normal' => 'neutral',
                        'Warning' => 'warning',
                        default => 'danger', // Full
                    };
                };

                $barColor = function (int $percent): string {
                    return match (true) {
                        $percent >= 100 => '#b91c1c',
                        $percent >= 80 => '#b45309',
                        default => '#3e6ab3',
                    };
                };

                $initials = function (string $name): string {
                    return collect(explode(' ', $name))
                        ->map(fn($p) => mb_substr($p, 0, 1))
                        ->join('');
                };
            @endphp

            <section class="storage-page__table-section" aria-label="Storage usage table">
                <div class="storage-page__table-wrap">
                    <table class="storage-page__table">
                        <thead>
                            <tr>
                                <th>Therapist</th>
                                <th>Files Count</th>
                                <th>Storage Used</th>
                                <th>Storage Limit</th>
                                <th>Usage Progress</th>
                                <th>Status</th>
                                <th class="storage-page__actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $r)
                                <tr>
                                    <td>
                                        <div class="storage-page__therapist">
                                            <span class="storage-page__avatar" aria-hidden="true">
                                                {{ $initials($r['name']) }}
                                            </span>
                                            <div class="storage-page__therapist-meta">
                                                <p class="storage-page__therapist-name">{{ $r['name'] }}</p>
                                                <p class="storage-page__therapist-sub">Workspace storage health</p>
                                            </div>
                                        </div>
                                    </td>

                                    <td><strong>{{ $r['files'] }}</strong></td>
                                    <td>{{ $r['used'] }}</td>
                                    <td>{{ $r['limit'] }}</td>

                                    <td>
                                        <div class="storage-page__progress" aria-hidden="true">
                                            <div class="storage-page__progress-top">
                                                <span class="storage-page__progress-percent">{{ $r['percent'] }}%</span>
                                                <span class="storage-page__progress-muted">Utilized</span>
                                            </div>

                                            <div class="storage-page__progress-track">
                                                <div
                                                    class="storage-page__progress-bar"
                                                    style="--storage-bar-color: {{ $barColor($r['percent']) }}; --storage-progress: {{ min($r['percent'], 100) }}%;"
                                                ></div>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $badge($r['status']) }}">
                                            {{ $r['status'] }}
                                        </span>
                                    </td>

                                    <td class="storage-page__actions-col">
                                        <details class="storage-page__actions">
                                            <summary class="storage-page__actions-trigger" aria-label="Actions">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M5 12h.01"></path>
                                                    <path d="M12 12h.01"></path>
                                                    <path d="M19 12h.01"></path>
                                                </svg>
                                            </summary>

                                            <div class="storage-page__actions-panel" role="menu" aria-label="Storage actions">
                                                <a class="storage-page__action-item" href="#" onclick="return false;">View files</a>
                                                <a class="storage-page__action-item" href="#" onclick="return false;">View therapist</a>
                                                <a class="storage-page__action-item" href="#" onclick="return false;">Increase limit</a>
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="storage-page__visuals" aria-label="Storage usage highlights">
                <div class="storage-page__visual-head">
                    <h2 class="storage-page__visual-title">Usage highlights</h2>
                    <span class="admin-dashboard__badge admin-dashboard__badge--neutral">At-risk therapists</span>
                </div>

                <div class="storage-page__visual-grid">
                    @foreach(array_slice($rows, 0, 3) as $r)
                        <article class="storage-page__visual-card">
                            <div class="storage-page__visual-row">
                                <p class="storage-page__visual-name">{{ $r['name'] }}</p>
                                <span class="admin-dashboard__badge admin-dashboard__badge--{{ $badge($r['status']) }}">
                                    {{ $r['status'] }}
                                </span>
                            </div>

                            <div class="storage-page__visual-track" aria-hidden="true">
                                <div
                                    class="storage-page__visual-bar"
                                    style="--storage-bar-width: {{ min($r['percent'], 100) }}%; --storage-bar-color: {{ $barColor($r['percent']) }};"
                                ></div>
                            </div>

                            <p class="storage-page__visual-meta">
                                {{ $r['used'] }} used · {{ $r['limit'] }} limit
                            </p>
                        </article>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</x-filament::page>
