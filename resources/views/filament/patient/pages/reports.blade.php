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
                <div class="pt-hero-stat" role="img" aria-label="{{ $this->connectedTherapistCount }} connected therapists">
                    <p class="pt-hero-stat-value" aria-hidden="true">{{ $this->connectedTherapistCount }}</p>
                    <p class="pt-hero-stat-label" aria-hidden="true">Connected therapist{{ $this->connectedTherapistCount === 1 ? '' : 's' }}</p>
                </div>
                <div class="pt-hero-stat" role="img" aria-label="{{ $this->activeTherapistCount }} active {{ $this->activeTherapistCount === 1 ? 'therapist' : 'therapists' }}">
                    <p class="pt-hero-stat-value" aria-hidden="true">{{ $this->activeTherapistCount }}</p>
                    <p class="pt-hero-stat-label" aria-hidden="true">{{ $this->activeTherapistCount === 1 ? 'Active therapist' : 'Active therapists' }}</p>
                </div>
                <div class="pt-hero-stat" role="img" aria-label="{{ $this->totalFilesCount }} total files">
                    <p class="pt-hero-stat-value" aria-hidden="true">{{ $this->totalFilesCount }}</p>
                    <p class="pt-hero-stat-label" aria-hidden="true">Total files</p>
                </div>
            </div>
        </div>

        @if ($hasAnyVisible)
            <section class="pt-section therapists-section">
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
                                @if ($isCaseActive)
                                    <span class="badge-active">Active</span>
                                @else
                                    <span class="badge-inactive">Inactive</span>
                                @endif
                                <div class="pt-therapist-card-avatar" aria-hidden="true">
                                    {{ $initials !== '' ? $initials : '?' }}
                                </div>
                            </div>

                            <div class="pt-therapist-card-panel">
                                <div class="pt-therapist-card-identity">
                                    <h3 class="pt-therapist-card-name">{{ $therapistName }}</h3>
                                    <p class="pt-therapist-card-type">{{ $therapistType ?? 'Therapist' }}</p>

                                    <ul class="pt-therapist-card-contact">
                                        @if ($therapistUser?->phone)
                                            <li>
                                                <a href="tel:{{ $therapistUser->phone }}"
                                                   class="contact-link">
                                                    <svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"
                                                         width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                         stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07
                                                                 A19.5 19.5 0 0 1 4.69 13.5 19.79 19.79 0 0 1 1.61 4.93
                                                                 2 2 0 0 1 3.59 3h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81
                                                                 a2 2 0 0 1-.45 2.11L7.91 10.91
                                                                 a16 16 0 0 0 6 6l1.06-1.06
                                                                 a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7
                                                                 A2 2 0 0 1 22 16.92z"/>
                                                    </svg>
                                                    {{ $therapistUser->phone }}
                                                </a>
                                            </li>
                                        @endif
                                        @if ($therapistUser?->email)
                                            <li>
                                                <a href="mailto:{{ $therapistUser->email }}"
                                                   class="contact-link">
                                                    <svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"
                                                         width="16" height="16" viewBox="0 0 24 24" fill="none"
                                                         stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M4 4h16c1.1 0 2 .9 2 2v12
                                                                 c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                                        <polyline points="22,6 12,12 2,6"/>
                                                    </svg>
                                                    {{ $therapistUser->email }}
                                                </a>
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
                                </div>

                                @if ($status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Approved)
                                    @php
                                        $caseCount = $this->caseCountForPatient($relationship);
                                    @endphp

                                    <div class="mf-case-count">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z"/>
                                        </svg>
                                        {{ $caseCount }} {{ \Illuminate\Support\Str::plural('case', $caseCount) }} on record
                                    </div>

                                    <div class="pt-therapist-card-actions">
                                        @if ($isCaseActive)
                                            <a
                                                href="{{ \App\Filament\Patient\Pages\TherapistDetail::getUrl(['patientId' => $relationship->id], panel: 'patient') }}"
                                                class="pt-therapist-card-btn pt-therapist-card-btn--primary"
                                                aria-label="View files and details for {{ $therapistName }}"
                                            >
                                                View files &amp; details
                                            </a>
                                        @else
                                            <a
                                                href="{{ \App\Filament\Patient\Pages\TherapistDetail::getUrl(['patientId' => $relationship->id], panel: 'patient') }}"
                                                class="pt-therapist-card-btn btn-outline-muted"
                                                aria-label="View past record for {{ $therapistName }}"
                                            >
                                                View past record
                                            </a>
                                        @endif
                                    </div>
                                @else
                                    <div class="pt-therapist-card-actions">
                                        @if ($status === \App\Domains\Patients\Enums\PatientReportsAccessStatus::Pending)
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
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>

                @if ($this->totalFilesCount === 0)
                    <div class="empty-state-card">
                        <svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"
                             width="48" height="48" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                        </svg>
                        <p><strong>No files shared yet</strong></p>
                        <p>Files will appear here once your therapist uploads documents or closes a case with a report.
                           If you are expecting a file, please contact your clinic.</p>
                    </div>
                @endif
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

    </div>
</x-filament::page>
