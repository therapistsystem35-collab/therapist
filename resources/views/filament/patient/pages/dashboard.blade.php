<x-filament::page>
    @php
        $user            = auth()->user();
        $name            = $user?->first_name ?? 'there';
        $hour            = (int) now()->format('G');
        $greeting        = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

        $visiblePatients = $this->visiblePatients;
        $nextAppt        = $this->nextAppointment;
        $reportsCount    = $this->reportsCount;
        $accountStatus   = $this->accountStatusLabel;
        $isGuardian      = $this->isViewingAsGuardian;
        $guardedName     = $this->guardedFirstName;
        $multiTherapist  = $visiblePatients->count() > 1;
        $careTeamNotices = $this->unreadCareTeamNotifications;
    @endphp

    <link
        href="{{ asset('css/filament/Patient/Pages/dashboard.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/dashboard.css')) ? filemtime(public_path('css/filament/Patient/Pages/dashboard.css')) : 1 }}"
        rel="stylesheet"
    >

    {{-- ── Guardian viewing indicator ──────────────────────────────── --}}
    @if ($isGuardian && $guardedName)
        <div class="pt-guardian-banner">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"/>
            </svg>
            Viewing: {{ $guardedName }}'s account
        </div>
    @endif

    @if ($careTeamNotices->isNotEmpty())
        <div class="pt-care-team-notices" role="status" aria-live="polite">
            @foreach ($careTeamNotices as $notice)
                <article class="pt-care-team-notice" wire:key="care-team-notice-{{ $notice->id }}">
                    <p class="pt-care-team-notice-title">{{ $notice->title }}</p>
                    <p class="pt-care-team-notice-message">{{ $notice->message }}</p>
                </article>
            @endforeach
        </div>
    @endif

    <div class="pt-page">

        {{-- ── Therapist selector (shown only when > 1 relationship) ──── --}}
        @if ($multiTherapist)
            <div class="pt-selector-section">
                <p class="pt-selector-label">My therapists</p>
                <div class="pt-selector-grid">
                    @foreach ($visiblePatients as $vp)
                        @php
                            $selectorAppt = $this->nextAppointmentForPatient((int) $vp->id);
                            $isSelected   = $this->selectedPatientId === (int) $vp->id;
                        @endphp
                        <button
                            type="button"
                            class="pt-selector-card {{ $isSelected ? 'pt-selector-card--active' : '' }}"
                            wire:click="selectPatient({{ $vp->id }})"
                            wire:loading.class="opacity-50"
                            wire:target="selectPatient({{ $vp->id }})"
                        >
                            <div class="pt-selector-avatar">
                                {{ strtoupper(substr($vp->therapist?->user?->first_name ?? '?', 0, 1)) }}{{ strtoupper(substr($vp->therapist?->user?->last_name ?? '', 0, 1)) }}
                            </div>
                            <div class="pt-selector-body">
                                <p class="pt-selector-name">
                                    {{ $vp->therapist?->user?->first_name }} {{ $vp->therapist?->user?->last_name }}
                                </p>
                                <p class="pt-selector-meta">{{ $vp->therapist?->type?->value ?? '—' }}</p>
                                <p class="pt-selector-next">
                                    @if ($selectorAppt)
                                        Next: {{ $selectorAppt->date->format('M j') }}
                                    @else
                                        No upcoming appointment
                                    @endif
                                </p>
                            </div>
                            @if ($isSelected)
                                <svg class="pt-selector-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/>
                                </svg>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- ── Hero welcome card ─────────────────────────────────────── --}}
        <div class="pt-hero">

            {{-- Read-only badge --}}
            <div class="pt-hero-badge">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"/>
                </svg>
                Patient portal · Read only
            </div>

            {{-- Greeting --}}
            <h1 class="pt-hero-title">{{ $greeting }}, {{ $name }}</h1>
            <p class="pt-hero-sub">Here's your health overview for today.</p>

            {{-- Stat strip --}}
            <div class="pt-hero-stats">
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">
                        {{ $nextAppt ? $nextAppt->date->format('M j') : '—' }}
                    </p>
                    <p class="pt-hero-stat-label">Next appointment</p>
                </div>
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">{{ $reportsCount }}</p>
                    <p class="pt-hero-stat-label">Reports available</p>
                </div>
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">{{ $accountStatus }}</p>
                    <p class="pt-hero-stat-label">Account status</p>
                </div>
            </div>
        </div>

        {{-- ── Next appointment ──────────────────────────────────────── --}}
        <section class="pt-section">
            <p class="pt-section-label">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z"/>
                </svg>
                Next appointment
            </p>

            @if ($nextAppt)
                {{-- Appointment found --}}
                <div class="pt-appt-card">
                    <div class="pt-appt-card-date">
                        <span class="pt-appt-card-day">{{ $nextAppt->date->format('d') }}</span>
                        <span class="pt-appt-card-month">{{ $nextAppt->date->format('M') }}</span>
                    </div>
                    <div class="pt-appt-card-body">
                        <p class="pt-appt-card-full-date">{{ $nextAppt->date->format('l, F j, Y') }}</p>
                        <p class="pt-appt-card-time">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" style="display:inline;vertical-align:middle;margin-right:4px">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                            </svg>
                            {{ \Carbon\Carbon::parse($nextAppt->time)->format('g:i A') }}&nbsp;·&nbsp;{{ $nextAppt->duration }}&nbsp;min
                        </p>
                    </div>
                    <span class="pt-badge pt-badge--sky">
                        <span class="pt-badge-dot"></span>
                        {{ $nextAppt->type->label() }}
                    </span>
                </div>
            @else
                {{-- Empty state --}}
                <div class="pt-appt-empty">
                    <div class="pt-appt-empty-rings">
                        <div class="pt-appt-empty-icon-wrap">
                            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z"/>
                            </svg>
                        </div>
                    </div>
                    <p class="pt-appt-empty-title">No upcoming appointments</p>
                    <p class="pt-appt-empty-sub">Your therapist will schedule your next session. Check back soon.</p>
                    <span class="pt-badge pt-badge--sky">
                        <span class="pt-badge-dot"></span>
                        Waiting for therapist
                    </span>
                </div>
            @endif
        </section>

        {{-- ── Quick access ───────────────────────────────────────────── --}}
        <section class="pt-section">
            <p class="pt-section-label">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z"/>
                </svg>
                Quick access
            </p>

            <div class="pt-quick-grid">

                {{-- My Files --}}
                <a href="{{ \App\Filament\Patient\Pages\Reports::getUrl(panel: 'patient') }}" class="pt-quick-card">
                    <span class="pt-quick-icon pt-quick-icon--sky">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25M9 16.5v.75m3-3v3M15 12v5.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
                        </svg>
                    </span>
                    <div class="pt-quick-copy">
                        <p class="pt-quick-title">My Files</p>
                        <p class="pt-quick-sub">View files shared by your therapists</p>
                    </div>
                    <svg class="pt-quick-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/>
                    </svg>
                </a>

                {{-- Security --}}
                <a href="{{ \App\Filament\Patient\Pages\Profile::getUrl(panel: 'patient') }}#change-password" class="pt-quick-card">
                    <span class="pt-quick-icon pt-quick-icon--emerald">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/>
                        </svg>
                    </span>
                    <div class="pt-quick-copy">
                        <p class="pt-quick-title">Profile</p>
                        <p class="pt-quick-sub">Manage identity &amp; password</p>
                    </div>
                    <svg class="pt-quick-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/>
                    </svg>
                </a>

            </div>
        </section>

        {{-- ── Portal notice ──────────────────────────────────────────── --}}
        <div class="pt-info-banner">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" style="flex-shrink:0;margin-top:1px">
                <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/>
            </svg>
            <span>
                This is a <strong>read-only</strong> portal. To book appointments or update personal
                details, please contact your therapist directly.
            </span>
        </div>

    </div>
</x-filament::page>
