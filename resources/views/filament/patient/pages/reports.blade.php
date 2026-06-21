<x-filament::page>
    <link
        href="{{ asset('css/filament/Patient/Pages/reports.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/reports.css')) ? filemtime(public_path('css/filament/Patient/Pages/reports.css')) : 1 }}"
        rel="stylesheet"
    >

    @php
        $visiblePatients  = $this->visiblePatients;
        $displayablePatients = $this->displayablePatients;
        $isGuardian       = $this->isViewingAsGuardian;
        $guardedName      = $this->guardedFirstName;
        $pendingCareTeamNotices = $this->pendingCareTeamNotices;

        $hasAnyVisible = $displayablePatients->isNotEmpty();
    @endphp

    @if ($isGuardian && $guardedName)
        <div class="pt-guardian-banner">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"/>
            </svg>
            Viewing: {{ $guardedName }}'s account
        </div>
    @endif

    @if ($pendingCareTeamNotices->isNotEmpty())
        <div class="pt-care-team-notices" role="status" aria-live="polite">
            @foreach ($pendingCareTeamNotices as $item)
                @php
                    $notice  = $item['notice'];
                    $patient = $item['patient'];
                @endphp
                <article class="pt-care-team-notice" wire:key="care-team-notice-{{ $notice->id }}">
                    <div class="pt-care-team-notice-body">
                        <p class="pt-care-team-notice-title">{{ $notice->title }}</p>
                        <p class="pt-care-team-notice-message">{{ $notice->message }}</p>
                    </div>
                    <button
                        type="button"
                        class="pt-care-team-notice-dismiss"
                        wire:click="dismissCareTeamNotice({{ $patient->id }})"
                        wire:loading.attr="disabled"
                        wire:target="dismissCareTeamNotice({{ $patient->id }})"
                        aria-label="Dismiss notice"
                    >
                        Got it
                    </button>
                </article>
            @endforeach
        </div>
    @endif

    <div class="pt-page">

        <div class="pt-hero">
            <div class="pt-hero-badge">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25M9 16.5v.75m3-3v3M15 12v5.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
                </svg>
                Shared files · Read only
            </div>

            <h1 class="pt-hero-title">My Files</h1>
            <p class="pt-hero-sub">Reports and documents your therapists have made available to you.</p>

            <div class="pt-hero-stats pt-hero-stats--triple">
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">{{ $this->connectedTherapistCount }}</p>
                    <p class="pt-hero-stat-label">Connected therapist{{ $this->connectedTherapistCount === 1 ? '' : 's' }}</p>
                </div>
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">{{ $this->activeTherapistCount }}</p>
                    <p class="pt-hero-stat-label">Active therapist{{ $this->activeTherapistCount === 1 ? '' : 's' }}</p>
                </div>
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">{{ $this->totalFilesCount }}</p>
                    <p class="pt-hero-stat-label">Total files</p>
                </div>
            </div>
        </div>

        @if ($hasAnyVisible)
            <section class="pt-section">
                <p class="pt-section-label">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z"/>
                    </svg>
                    Your therapists
                </p>

                <div class="pt-therapist-grid">
                    @foreach ($displayablePatients as $relationship)
                        @php
                            $status = $relationship->reports_access_status;
                            $therapistUser = $relationship->therapist?->user;
                            $therapistName = trim(collect([$therapistUser?->first_name, $therapistUser?->last_name])->filter()->implode(' '));
                            $therapistName = $therapistName !== '' ? \Illuminate\Support\Str::title($therapistName) : 'Your therapist';
                            $therapistType = $relationship->therapist?->type?->value;
                            $initials = strtoupper(substr($therapistUser?->first_name ?? '?', 0, 1)).strtoupper(substr($therapistUser?->last_name ?? '', 0, 1));
                            $countdown = $status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Pending
                                ? $this->pendingCountdown($relationship)
                                : null;
                            $isExpired = $countdown === 'Expired';
                            $isCaseActive = $this->isRelationshipActive($relationship);
                        @endphp

                        <article
                            @class([
                                'pt-therapist-card',
                                'pt-therapist-card--approved' => $status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Approved,
                                'pt-therapist-card--pending' => $status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Pending,
                                'pt-therapist-card--declined' => $status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Declined,
                                'pt-therapist-card--waiting' => $status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::NotApplicable,
                            ])
                            wire:key="file-card-{{ $relationship->id }}-{{ $status->value }}"
                        >
                            <div class="pt-therapist-card-header">
                                <span @class([
                                    'pt-therapist-card-watermark',
                                    'pt-therapist-card-watermark--active' => $isCaseActive,
                                    'pt-therapist-card-watermark--inactive' => ! $isCaseActive,
                                ])>
                                    {{ $isCaseActive ? 'Active' : 'Inactive' }}
                                </span>
                                <div class="pt-therapist-card-avatar" aria-hidden="true">
                                    {{ $initials !== '' ? $initials : '?' }}
                                </div>
                            </div>

                            <div class="pt-therapist-card-body">
                                <h3 class="pt-therapist-card-name">{{ $therapistName }}</h3>
                                <p class="pt-therapist-card-type">{{ $therapistType ?? 'Therapist' }}</p>

                                <ul class="pt-therapist-card-contact">
                                    @if ($therapistUser?->phone)
                                        <li>
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.023c-.37-.089-.77.036-1.004.29l-1.492 1.838a11.042 11.042 0 0 1-5.516-5.516l1.838-1.492a1.125 1.125 0 0 0 .29-1.004L8.091 4.852C7.966 4.351 7.516 4 7 4H5.75A2.25 2.25 0 0 0 3.5 6.25v.75Z"/>
                                            </svg>
                                            <span>{{ $therapistUser->phone }}</span>
                                        </li>
                                    @endif
                                    @if ($therapistUser?->email)
                                        <li>
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/>
                                            </svg>
                                            <span>{{ $therapistUser->email }}</span>
                                        </li>
                                    @endif
                                </ul>

                                <div class="pt-therapist-card-tags">
                                    @if ($status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Approved)
                                        <span class="pt-therapist-tag pt-therapist-tag--sky">Access approved</span>
                                    @elseif ($status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Pending)
                                        <span class="pt-therapist-tag pt-therapist-tag--amber">Pending approval</span>
                                        @if ($countdown !== null)
                                            <span @class([
                                                'pt-therapist-tag pt-therapist-tag--countdown',
                                                'pt-therapist-tag--expired' => $isExpired,
                                            ])>{{ $countdown }}</span>
                                        @endif
                                    @elseif ($status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::NotApplicable)
                                        <span class="pt-therapist-tag pt-therapist-tag--amber">Waiting for therapist</span>
                                    @else
                                        <span class="pt-therapist-tag pt-therapist-tag--muted">Access declined</span>
                                    @endif
                                </div>

                                @if ($status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Approved)
                                    @php
                                        $reportableCases = $this->reportableCasesForPatient($relationship);
                                    @endphp
                                    @if ($reportableCases->isNotEmpty())
                                        <div class="pt-case-reports">
                                            <p class="pt-case-reports-label">Case reports</p>
                                            @foreach ($reportableCases as $case)
                                                <article class="pt-case-report-card" wire:key="case-report-{{ $relationship->id }}-{{ $case->id }}">
                                                    <div class="pt-case-report-card-main">
                                                        <p class="pt-case-report-card-title">{{ $case->title ?: 'Untitled case' }}</p>
                                                        <p class="pt-case-report-card-meta">
                                                            Closed {{ $case->end_date ? \Illuminate\Support\Carbon::parse($case->end_date)->format('M d, Y') : '—' }}
                                                        </p>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        class="pt-therapist-card-btn pt-therapist-card-btn--ghost"
                                                        wire:click="downloadCaseReport({{ $case->id }})"
                                                        wire:loading.attr="disabled"
                                                        wire:target="downloadCaseReport({{ $case->id }})"
                                                    >
                                                        Download report
                                                    </button>
                                                </article>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="pt-case-reports-empty">No closed case reports available yet.</p>
                                    @endif
                                @endif
                            </div>

                            <div class="pt-therapist-card-actions">
                                @if ($status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Approved)
                                    <a
                                        href="{{ \App\Filament\Patient\Pages\TherapistFiles::getUrl(['patient' => $relationship->id], panel: 'patient') }}"
                                        class="pt-therapist-card-btn pt-therapist-card-btn--primary"
                                    >
                                        View details
                                    </a>
                                @elseif ($status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Pending)
                                    @if (! $isExpired)
                                        <button
                                            type="button"
                                            class="pt-therapist-card-btn pt-therapist-card-btn--ghost"
                                            wire:click="declineAccess({{ $relationship->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="declineAccess({{ $relationship->id }})"
                                        >
                                            Decline
                                        </button>
                                        <button
                                            type="button"
                                            class="pt-therapist-card-btn pt-therapist-card-btn--primary"
                                            wire:click="approveAccess({{ $relationship->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="approveAccess({{ $relationship->id }})"
                                        >
                                            Approve
                                        </button>
                                    @else
                                        <button
                                            type="button"
                                            class="pt-therapist-card-btn pt-therapist-card-btn--ghost"
                                            disabled
                                        >
                                            Expired
                                        </button>
                                    @endif
                                @elseif ($status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::NotApplicable)
                                    <button
                                        type="button"
                                        class="pt-therapist-card-btn pt-therapist-card-btn--ghost"
                                        disabled
                                    >
                                        Awaiting access
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        class="pt-therapist-card-btn pt-therapist-card-btn--ghost"
                                        disabled
                                    >
                                        Unavailable
                                    </button>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @else
            <section class="pt-section">
                <div class="pt-appt-empty">
                    <div class="pt-appt-empty-rings">
                        <div class="pt-appt-empty-icon-wrap">
                            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25M9 16.5v.75m3-3v3M15 12v5.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
                            </svg>
                        </div>
                    </div>
                    <p class="pt-appt-empty-title">No reports yet</p>
                    <p class="pt-appt-empty-sub">
                        Your therapist hasn't shared any reports with you yet.
                        Reports will appear here once they're available.
                    </p>
                    <span class="pt-badge pt-badge--amber">
                        <span class="pt-badge-dot pt-badge-dot--amber"></span>
                        Waiting for therapist
                    </span>
                </div>
            </section>
        @endif

        @include('filament.patient.pages.partials.files-portal-notice')

    </div>
</x-filament::page>
