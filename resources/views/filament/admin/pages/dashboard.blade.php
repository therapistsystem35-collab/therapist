@php
    use App\Filament\Admin\Pages\Billing;
    use App\Filament\Admin\Pages\LogsAccess;
    use App\Filament\Admin\Pages\SystemSettings;
    use App\Filament\Admin\Pages\Therapist\Therapists;
@endphp

<x-filament::page>
    <div class="admin-dashboard">
        <x-ui.admin-page-header
            title="Admin Dashboard"
            subtitle="Central control center for therapists, patients, billing, storage, and platform health."
        />

        @php
            // Same byte formatter as admin Storage page (storage.blade.php).
            $formatStorageBytes = static function (int $bytes): string {
                if ($bytes <= 0) {
                    return '0 B';
                }

                if ($bytes >= 1024 * 1024 * 1024) {
                    return number_format($bytes / (1024 * 1024 * 1024), 1) . ' GB';
                }

                if ($bytes >= 1024 * 1024) {
                    return number_format($bytes / (1024 * 1024), 1) . ' MB';
                }

                return number_format(max(1, (int) round($bytes / 1024)), 0) . ' KB';
            };

            $totalStorageUsedLabel = $formatStorageBytes((int) ($systemStats['total_used_bytes'] ?? 0));
        @endphp

        <section aria-labelledby="admin-dash-stats-heading">
            <h2 id="admin-dash-stats-heading" class="admin-dashboard__section-title">Key metrics</h2>
            <div class="admin-dashboard__stats">
                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Total therapists</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M18 18.72a9.09 9.09 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m6.92-11.38a3 3 0 1 0-5.92 0 3 3 0 0 0 5.92 0Z" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ number_format($therapistStats['total']) }}</p>
                    <p class="admin-dashboard__stat-meta">Across all clinics</p>
                    @if ((int) $therapistStats['total'] === 0)
                        <p class="admin-dashboard__stat-empty">No therapists yet. Add your first from Therapist Management.</p>
                    @endif
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Total patients</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ number_format($patientStats['total']) }}</p>
                    <p class="admin-dashboard__stat-meta">{{ number_format($patientStats['active']) }} active · {{ number_format($patientStats['disabled']) }} disabled</p>
                    @if ((int) $patientStats['total'] === 0)
                        <p class="admin-dashboard__stat-empty">No patients yet. They will appear here once therapists add them.</p>
                    @endif
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Active subscriptions</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ number_format((int) ($subscriptionStats['active_count'] ?? 0)) }}</p>
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Monthly revenue</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125H18.75v-3.379c0-.621-.504-1.125-1.125-1.125h-1.5a1.125 1.125 0 0 0-1.125 1.125v3.379H6.75v-3.379c0-.621-.504-1.125-1.125-1.125h-1.5a1.125 1.125 0 0 0-1.125 1.125v3.379H2.25V6Z" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ $monthlyRevenue['current_label'] }}</p>
                    <p class="admin-dashboard__stat-meta">
                        @if ($monthlyRevenue['has_prior_data'])
                            vs. {{ $monthlyRevenue['prior_label'] }} prior month
                            <span class="admin-dashboard__badge admin-dashboard__badge--{{ $monthlyRevenue['change_positive'] ? 'success' : 'danger' }}">{{ $monthlyRevenue['change_label'] }}</span>
                        @else
                            No prior-month data yet
                        @endif
                    </p>
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Total storage used</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M21.75 17.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H9.75a8.25 8.25 0 0 0-8.25 8.25v.75m19.5 4.5H9.75a3 3 0 0 1-3-3v-.75m16.5 0a3 3 0 0 0 3-3v-.75a8.25 8.25 0 0 0-8.25-8.25h-1.5a3.375 3.375 0 0 0-3.375 3.375v1.5c0 .621-.504 1.125-1.125 1.125h-1.5a3.375 3.375 0 0 0-3.375 3.375V17.25" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ $totalStorageUsedLabel }}</p>
                    <p class="admin-dashboard__stat-meta">Across {{ number_format((int) ($systemStats['total_therapists'] ?? 0)) }} therapists</p>
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Subscriptions expiring in 7 days</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ number_format((int) ($subscriptionStats['expiring_seven_days'] ?? 0)) }}</p>
                    <p class="admin-dashboard__stat-meta">Expires in 2–7 days <span class="admin-dashboard__badge admin-dashboard__badge--warning">Action</span></p>
                </article>
            </div>
        </section>

        <section aria-labelledby="admin-dash-insights-heading">
            <div class="admin-dashboard__section-head">
                <h2 id="admin-dash-insights-heading" class="admin-dashboard__section-title">Needs attention</h2>
                <span class="admin-dashboard__badge admin-dashboard__badge--neutral admin-dashboard__preview-badge">Coming soon</span>
            </div>
            <div class="admin-dashboard__insights admin-dashboard__insights--preview">
                <article class="admin-dashboard__insight">
                    <div class="admin-dashboard__insight-top">
                        <h3 class="admin-dashboard__insight-title">Expired subscriptions</h3>
                        <span class="admin-dashboard__badge admin-dashboard__badge--danger">Urgent</span>
                    </div>
                    <p class="admin-dashboard__insight-value">3</p>
                    <p class="admin-dashboard__insight-hint">Accounts past renewal date — follow up to avoid access loss.</p>
                </article>

                <article class="admin-dashboard__insight">
                    <div class="admin-dashboard__insight-top">
                        <h3 class="admin-dashboard__insight-title">Payment alerts</h3>
                        <span class="admin-dashboard__badge admin-dashboard__badge--warning">Review</span>
                    </div>
                    <p class="admin-dashboard__insight-value">2</p>
                    <p class="admin-dashboard__insight-hint">Failed or disputed charges flagged in the last 48 hours.</p>
                </article>

                <article class="admin-dashboard__insight">
                    <div class="admin-dashboard__insight-top">
                        <h3 class="admin-dashboard__insight-title">High storage users</h3>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Monitor</span>
                    </div>
                    <p class="admin-dashboard__insight-value">5</p>
                    <p class="admin-dashboard__insight-hint">Therapists above 85% of their allocated quota.</p>
                </article>

                <article class="admin-dashboard__insight">
                    <div class="admin-dashboard__insight-top">
                        <h3 class="admin-dashboard__insight-title">New therapist requests</h3>
                        <span class="admin-dashboard__badge admin-dashboard__badge--success">New</span>
                    </div>
                    <p class="admin-dashboard__insight-value">4</p>
                    <p class="admin-dashboard__insight-hint">Awaiting approval or credential verification.</p>
                </article>
            </div>
        </section>

        <div class="admin-dashboard__lower">
            <section class="admin-dashboard__panel" aria-labelledby="admin-dash-activity-heading">
                <div class="admin-dashboard__panel-head">
                    <h2 id="admin-dash-activity-heading" class="admin-dashboard__panel-title">Recent activity</h2>
                    <span class="admin-dashboard__badge admin-dashboard__badge--neutral admin-dashboard__preview-badge">Sample data</span>
                </div>
                <div class="admin-dashboard__panel-body admin-dashboard__panel-body--preview">
                    <ul class="admin-dashboard__activity-list">
                        <li class="admin-dashboard__activity-item">
                            <span class="admin-dashboard__activity-dot" aria-hidden="true"></span>
                            <div class="admin-dashboard__activity-main">
                                <p class="admin-dashboard__activity-text">Subscription renewed — Northside Physio</p>
                                <p class="admin-dashboard__activity-meta">Billing · Professional plan</p>
                            </div>
                            <div class="admin-dashboard__activity-aside">
                                <p class="admin-dashboard__activity-time">12 min ago</p>
                                <span class="admin-dashboard__badge admin-dashboard__badge--success">OK</span>
                            </div>
                        </li>
                        <li class="admin-dashboard__activity-item">
                            <span class="admin-dashboard__activity-dot" aria-hidden="true"></span>
                            <div class="admin-dashboard__activity-main">
                                <p class="admin-dashboard__activity-text">New therapist account created</p>
                                <p class="admin-dashboard__activity-meta">Dr. Morgan Ellis · Pending verification</p>
                            </div>
                            <div class="admin-dashboard__activity-aside">
                                <p class="admin-dashboard__activity-time">1 hr ago</p>
                                <span class="admin-dashboard__badge admin-dashboard__badge--warning">Pending</span>
                            </div>
                        </li>
                        <li class="admin-dashboard__activity-item">
                            <span class="admin-dashboard__activity-dot" aria-hidden="true"></span>
                            <div class="admin-dashboard__activity-main">
                                <p class="admin-dashboard__activity-text">Storage threshold warning</p>
                                <p class="admin-dashboard__activity-meta">Riverside Clinic · 87% of quota</p>
                            </div>
                            <div class="admin-dashboard__activity-aside">
                                <p class="admin-dashboard__activity-time">3 hr ago</p>
                                <span class="admin-dashboard__badge admin-dashboard__badge--warning">Alert</span>
                            </div>
                        </li>
                        <li class="admin-dashboard__activity-item">
                            <span class="admin-dashboard__activity-dot" aria-hidden="true"></span>
                            <div class="admin-dashboard__activity-main">
                                <p class="admin-dashboard__activity-text">Admin updated platform settings</p>
                                <p class="admin-dashboard__activity-meta">Session timeout &amp; notification defaults</p>
                            </div>
                            <div class="admin-dashboard__activity-aside">
                                <p class="admin-dashboard__activity-time">5 hr ago</p>
                                <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Config</span>
                            </div>
                        </li>
                        <li class="admin-dashboard__activity-item">
                            <span class="admin-dashboard__activity-dot" aria-hidden="true"></span>
                            <div class="admin-dashboard__activity-main">
                                <p class="admin-dashboard__activity-text">Patient record export completed</p>
                                <p class="admin-dashboard__activity-meta">Compliance request · Audit ID #4821</p>
                            </div>
                            <div class="admin-dashboard__activity-aside">
                                <p class="admin-dashboard__activity-time">Yesterday</p>
                                <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Export</span>
                            </div>
                        </li>
                    </ul>
                </div>
            </section>

            <section class="admin-dashboard__panel" aria-labelledby="admin-dash-quick-heading">
                <div class="admin-dashboard__panel-head">
                    <h2 id="admin-dash-quick-heading" class="admin-dashboard__panel-title">Quick actions</h2>
                </div>
                <div class="admin-dashboard__quick-grid">
                    <a href="{{ Therapists::getUrl(panel: 'admin') }}" class="admin-dashboard__quick-link">
                        <span class="admin-dashboard__quick-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        Review therapists
                        <span class="admin-dashboard__quick-chevron" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="m8.25 4.5 7.5 7.5-7.5 7.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </a>
                    <a href="{{ Billing::getUrl(panel: 'admin') }}" class="admin-dashboard__quick-link">
                        <span class="admin-dashboard__quick-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125H18.75v-3.379c0-.621-.504-1.125-1.125-1.125h-1.5a1.125 1.125 0 0 0-1.125 1.125v3.379H6.75v-3.379c0-.621-.504-1.125-1.125-1.125h-1.5a1.125 1.125 0 0 0-1.125 1.125v3.379H2.25V6Z" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        View billing
                        <span class="admin-dashboard__quick-chevron" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="m8.25 4.5 7.5 7.5-7.5 7.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </a>
                    @if (LogsAccess::isUiAvailable())
                    <a href="{{ LogsAccess::getLogBullUiUrl() }}" target="_blank" rel="noopener noreferrer" class="admin-dashboard__quick-link">
                        <span class="admin-dashboard__quick-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        Check logs
                        <span class="admin-dashboard__quick-chevron" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="m8.25 4.5 7.5 7.5-7.5 7.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </a>
                    @endif
                    <a href="{{ SystemSettings::getUrl(panel: 'admin') }}" class="admin-dashboard__quick-link">
                        <span class="admin-dashboard__quick-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                        Open settings
                        <span class="admin-dashboard__quick-chevron" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path d="m8.25 4.5 7.5 7.5-7.5 7.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </a>
                </div>
            </section>
        </div>
    </div>
</x-filament::page>
