@php
    use App\Filament\Admin\Pages\Billing;
    use App\Filament\Admin\Pages\SystemActivity;
    use App\Filament\Admin\Pages\SystemErrors;
    use App\Filament\Admin\Pages\SystemSettings;
    use App\Filament\Admin\Pages\Therapist\Therapists;
@endphp

<x-filament::page>
    <div
        class="admin-dashboard"
        x-data="{
            onlineTherapistsOpen: false,
            presenceConnected: false,
            onlineStats: { total: 0, therapists: 0, patients: 0, admins: 0 },
            onlineTherapistIds: [],
            onlineTherapistNames: [],
            onlineNamesLoading: false,
            applyPresence(members) {
                const list = Array.isArray(members) ? members : [];
                let therapists = 0;
                let patients = 0;
                let admins = 0;
                const therapistIds = [];
                list.forEach((m) => {
                    const role = m && m.role != null ? String(m.role) : '';
                    const id = Number(m && m.id);
                    if (role === 'therapist') {
                        therapists++;
                        if (Number.isFinite(id) && id > 0) {
                            therapistIds.push(id);
                        }
                    } else if (role === 'patient') {
                        patients++;
                    } else if (role === 'admin') {
                        admins++;
                    }
                });
                this.onlineStats = {
                    total: therapists + patients + admins,
                    therapists,
                    patients,
                    admins,
                };
                this.onlineTherapistIds = therapistIds;
                this.presenceConnected = true;
                if (this.onlineTherapistsOpen) {
                    this.refreshOnlineTherapistNames();
                }
            },
            async openOnlineTherapists() {
                this.onlineTherapistsOpen = true;
                await this.refreshOnlineTherapistNames();
            },
            async refreshOnlineTherapistNames() {
                this.onlineNamesLoading = true;
                try {
                    const names = await $wire.resolveOnlineTherapistNames(this.onlineTherapistIds);
                    this.onlineTherapistNames = Array.isArray(names) ? names : [];
                } catch (e) {
                    this.onlineTherapistNames = [];
                } finally {
                    this.onlineNamesLoading = false;
                }
            },
        }"
        x-init="
            if (window.__theralinkPresenceOnline) {
                applyPresence((window.__theralinkPresenceOnline.members) || []);
            }
        "
        x-on:theralink:presence-online.window="applyPresence(($event.detail && $event.detail.members) || [])"
        x-on:keydown.escape.window="onlineTherapistsOpen = false"
    >
        <x-ui.admin-page-header
            title="Admin Dashboard"
            subtitle="Central control center for therapists, patients, billing, storage, and platform health."
        />

        @php
            $totalTherapistsForStorage = (int) ($systemStats['total_therapists'] ?? 0);
        @endphp

        <section aria-labelledby="admin-dash-stats-heading">
            <h2 id="admin-dash-stats-heading" class="admin-dashboard__section-title">Key metrics</h2>
            <div class="admin-dashboard__stats">
                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Total therapists</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <x-heroicon-o-users />
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ number_format($therapistStats['total']) }}</p>
                    <p class="admin-dashboard__stat-meta">Across all clinics</p>
                    @if ((int) $therapistStats['total'] === 0)
                        <x-ui.empty-state
                            title="No therapists yet"
                            description="Add your first from Therapist Management."
                            icon="users"
                            size="compact"
                        />
                    @endif
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Total patients</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <x-heroicon-o-heart />
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ number_format($patientStats['total']) }}</p>
                    <p class="admin-dashboard__stat-meta">{{ number_format($patientStats['active']) }} active · {{ number_format($patientStats['disabled']) }} disabled</p>
                    @if ((int) $patientStats['total'] === 0)
                        <x-ui.empty-state
                            title="No patients yet"
                            description="They will appear here once therapists add them."
                            icon="heart"
                            size="compact"
                        />
                    @endif
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Users online</p>
                        <div class="admin-dashboard__stat-head-actions">
                            <button
                                type="button"
                                class="admin-dashboard__view-btn"
                                x-on:click="openOnlineTherapists()"
                                aria-label="View online therapists"
                            >
                                View
                            </button>
                            <span class="admin-dashboard__stat-icon" aria-hidden="true">
                                <x-heroicon-o-signal />
                            </span>
                        </div>
                    </div>
                    <p class="admin-dashboard__stat-value" x-text="Number(onlineStats.total || 0).toLocaleString()"></p>
                    <p class="admin-dashboard__stat-meta">
                        <span x-text="presenceConnected ? 'Live' : 'Connecting…'"></span>
                        · <span x-text="Number(onlineStats.therapists || 0).toLocaleString()"></span> therapists
                        · <span x-text="Number(onlineStats.patients || 0).toLocaleString()"></span> patients
                    </p>
                    <div x-show="presenceConnected && onlineStats.total === 0" x-cloak>
                        <x-ui.empty-state
                            title="No one connected"
                            icon="signal"
                            size="compact"
                        />
                    </div>
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Active subscriptions</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <x-heroicon-o-check-circle />
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ number_format((int) ($subscriptionStats['active_count'] ?? 0)) }}</p>
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Monthly revenue</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <x-heroicon-o-banknotes />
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
                            <x-heroicon-o-server-stack />
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ $storageLabels['total_gb'] }}</p>
                    <p class="admin-dashboard__stat-meta">{{ $storageLabels['average_mb'] }} · Across {{ number_format($totalTherapistsForStorage) }} therapists</p>
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">Subscriptions expiring in 7 days</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <x-heroicon-o-clock />
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ number_format((int) ($subscriptionStats['expiring_seven_days'] ?? 0)) }}</p>
                    <p class="admin-dashboard__stat-meta">Expires in 2–7 days <span class="admin-dashboard__badge admin-dashboard__badge--warning">Action</span></p>
                </article>

                <article class="admin-dashboard__stat">
                    <div class="admin-dashboard__stat-head">
                        <p class="admin-dashboard__stat-label">WhatsApp messages (24h)</p>
                        <span class="admin-dashboard__stat-icon" aria-hidden="true">
                            <x-heroicon-o-chat-bubble-left-right />
                        </span>
                    </div>
                    <p class="admin-dashboard__stat-value">{{ number_format((int) ($whatsappStats['total'] ?? 0)) }}</p>
                    <p class="admin-dashboard__stat-meta">{{ number_format((int) ($whatsappStats['activation'] ?? 0)) }} activation · {{ number_format((int) ($whatsappStats['reminders'] ?? 0)) }} reminders</p>
                </article>
            </div>
        </section>

        <section aria-labelledby="admin-dash-insights-heading">
            <div class="admin-dashboard__section-head">
                <h2 id="admin-dash-insights-heading" class="admin-dashboard__section-title">Needs attention</h2>
            </div>
            <div class="admin-dashboard__insights">
                <article class="admin-dashboard__insight">
                    <div class="admin-dashboard__insight-top">
                        <h3 class="admin-dashboard__insight-title">Expired subscriptions</h3>
                        <span class="admin-dashboard__badge admin-dashboard__badge--danger">Urgent</span>
                    </div>
                    <p class="admin-dashboard__insight-value">{{ number_format((int) ($attentionStats['expired_subscriptions'] ?? 0)) }}</p>
                    <p class="admin-dashboard__insight-hint">Accounts past renewal date — follow up to avoid access loss.</p>
                </article>

                <article class="admin-dashboard__insight">
                    <div class="admin-dashboard__insight-top">
                        <h3 class="admin-dashboard__insight-title">Payment alerts</h3>
                        <span class="admin-dashboard__badge admin-dashboard__badge--warning">Review</span>
                    </div>
                    <p class="admin-dashboard__insight-value">{{ number_format((int) ($attentionStats['payment_alerts'] ?? 0)) }}</p>
                    <p class="admin-dashboard__insight-hint">Failed or overdue charges recorded in the last 48 hours.</p>
                </article>

                <article class="admin-dashboard__insight">
                    <div class="admin-dashboard__insight-top">
                        <h3 class="admin-dashboard__insight-title">High storage users</h3>
                        <span class="admin-dashboard__badge admin-dashboard__badge--neutral">Monitor</span>
                    </div>
                    <p class="admin-dashboard__insight-value">{{ number_format((int) ($attentionStats['high_storage_users'] ?? 0)) }}</p>
                    <p class="admin-dashboard__insight-hint">Therapists at 80% or more of their allocated quota.</p>
                </article>

                <article class="admin-dashboard__insight">
                    <div class="admin-dashboard__insight-top">
                        <h3 class="admin-dashboard__insight-title">Pending activations</h3>
                        <span class="admin-dashboard__badge admin-dashboard__badge--success">New</span>
                    </div>
                    <p class="admin-dashboard__insight-value">{{ number_format((int) ($attentionStats['pending_activations'] ?? 0)) }}</p>
                    <p class="admin-dashboard__insight-hint">Therapists who have not completed their first login yet.</p>
                </article>
            </div>
        </section>

        <div class="admin-dashboard__lower">
            <section class="admin-dashboard__panel" aria-labelledby="admin-dash-activity-heading">
                <div class="admin-dashboard__panel-head">
                    <h2 id="admin-dash-activity-heading" class="admin-dashboard__panel-title">Recent activity</h2>
                </div>
                <div class="admin-dashboard__panel-body">
                    @if ($recentActivity === [])
                        <x-ui.empty-state
                            title="No activity yet"
                            description="Audit events will appear here as admins and therapists use the platform."
                            icon="clipboard-document-list"
                            size="compact"
                        />
                    @else
                        <ul class="admin-dashboard__activity-list">
                            @foreach ($recentActivity as $activity)
                                <li class="admin-dashboard__activity-item" wire:key="admin-dash-activity-{{ $loop->index }}">
                                    <span class="admin-dashboard__activity-dot" aria-hidden="true"></span>
                                    <div class="admin-dashboard__activity-main">
                                        <p class="admin-dashboard__activity-text">{{ $activity['text'] }}</p>
                                        <p class="admin-dashboard__activity-meta">{{ $activity['meta'] }}</p>
                                    </div>
                                    <div class="admin-dashboard__activity-aside">
                                        <p class="admin-dashboard__activity-time">{{ $activity['time'] }}</p>
                                        <span class="admin-dashboard__badge admin-dashboard__badge--{{ $activity['badge_variant'] }}">{{ $activity['badge_label'] }}</span>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>

            <section class="admin-dashboard__panel" aria-labelledby="admin-dash-quick-heading">
                <div class="admin-dashboard__panel-head">
                    <h2 id="admin-dash-quick-heading" class="admin-dashboard__panel-title">Quick actions</h2>
                </div>
                <div class="admin-dashboard__quick-grid">
                    <a href="{{ Therapists::getUrl(panel: 'admin') }}" class="admin-dashboard__quick-link">
                        <span class="admin-dashboard__quick-icon" aria-hidden="true">
                            <x-heroicon-o-user-group />
                        </span>
                        Review therapists
                        <span class="admin-dashboard__quick-chevron" aria-hidden="true">
                            <x-heroicon-o-chevron-right />
                        </span>
                    </a>
                    <a href="{{ Billing::getUrl(panel: 'admin') }}" class="admin-dashboard__quick-link">
                        <span class="admin-dashboard__quick-icon" aria-hidden="true">
                            <x-heroicon-o-banknotes />
                        </span>
                        View billing
                        <span class="admin-dashboard__quick-chevron" aria-hidden="true">
                            <x-heroicon-o-chevron-right />
                        </span>
                    </a>
                    <a href="{{ SystemErrors::getUrl(panel: 'admin') }}" class="admin-dashboard__quick-link">
                        <span class="admin-dashboard__quick-icon" aria-hidden="true">
                            <x-heroicon-o-exclamation-triangle />
                        </span>
                        System errors
                        <span class="admin-dashboard__quick-chevron" aria-hidden="true">
                            <x-heroicon-o-chevron-right />
                        </span>
                    </a>
                    <a href="{{ SystemActivity::getUrl(panel: 'admin') }}" class="admin-dashboard__quick-link">
                        <span class="admin-dashboard__quick-icon" aria-hidden="true">
                            <x-heroicon-o-document-text />
                        </span>
                        System activity
                        <span class="admin-dashboard__quick-chevron" aria-hidden="true">
                            <x-heroicon-o-chevron-right />
                        </span>
                    </a>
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

        <template x-teleport="body">
            <div
                class="admin-dashboard__online-sheet-root"
                x-show="onlineTherapistsOpen"
                x-cloak
            >
                <div
                    class="admin-dashboard__online-sheet-backdrop"
                    x-on:click="onlineTherapistsOpen = false"
                ></div>
                <aside
                    class="admin-dashboard__online-sheet"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="admin-dash-online-therapists-title"
                    x-on:click.stop
                >
                    <div class="admin-dashboard__online-sheet-header">
                        <div>
                            <h2 id="admin-dash-online-therapists-title" class="admin-dashboard__online-sheet-title">Online therapists</h2>
                            <p class="admin-dashboard__online-sheet-subtitle">Connected now</p>
                        </div>
                        <button
                            type="button"
                            class="admin-dashboard__online-sheet-close"
                            x-on:click="onlineTherapistsOpen = false"
                            aria-label="Close"
                        >
                            <x-heroicon-o-x-mark />
                        </button>
                    </div>
                    <div class="admin-dashboard__online-sheet-body">
                        <div x-show="onlineNamesLoading" x-cloak>
                            <p class="admin-dashboard__online-sheet-subtitle">Loading…</p>
                        </div>
                        <div x-show="!onlineNamesLoading && onlineTherapistNames.length === 0" x-cloak>
                            <x-ui.empty-state
                                title="No therapists connected"
                                icon="users"
                                size="compact"
                            />
                        </div>
                        <table
                            class="admin-dashboard__online-table"
                            x-show="!onlineNamesLoading && onlineTherapistNames.length > 0"
                            x-cloak
                        >
                            <thead>
                                <tr>
                                    <th scope="col">Nb</th>
                                    <th scope="col">Name</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(name, index) in onlineTherapistNames" :key="name + '-' + index">
                                    <tr>
                                        <td x-text="index + 1"></td>
                                        <td x-text="name"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </aside>
            </div>
        </template>
    </div>
</x-filament::page>
