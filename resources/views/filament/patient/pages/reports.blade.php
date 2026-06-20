<x-filament::page>
    <link
        href="{{ asset('css/filament/Patient/Pages/dashboard.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/dashboard.css')) ? filemtime(public_path('css/filament/Patient/Pages/dashboard.css')) : 1 }}"
        rel="stylesheet"
    >
    <link
        href="{{ asset('css/filament/Patient/Pages/reports.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/reports.css')) ? filemtime(public_path('css/filament/Patient/Pages/reports.css')) : 1 }}"
        rel="stylesheet"
    >

    @php
        $pendingPatients  = $this->pendingPatients;
        $approvedPatients = $this->approvedPatients;
        $declinedPatients = $this->declinedPatients;

        $relationshipCards = $pendingPatients
            ->map(static fn ($patient): array => ['patient' => $patient])
            ->concat($approvedPatients->map(static fn ($patient): array => ['patient' => $patient]))
            ->concat($declinedPatients->map(static fn ($patient): array => ['patient' => $patient]))
            ->values();

        $hasAnyVisible = $relationshipCards->isNotEmpty();
        $pendingCount  = $pendingPatients->count();
        $approvedCount = $approvedPatients->count();
    @endphp

    <div class="pt-page">

        <div class="pt-hero">
            <div class="pt-hero-badge">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25M9 16.5v.75m3-3v3M15 12v5.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
                </svg>
                Shared files · Read only
            </div>

            <h2 class="pt-hero-title">My Files</h2>
            <p class="pt-hero-sub">Reports and documents your therapists have made available to you.</p>

            <div class="pt-hero-stats">
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">{{ $relationshipCards->count() }}</p>
                    <p class="pt-hero-stat-label">{{ str('Therapist')->plural($relationshipCards->count()) }}</p>
                </div>
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">{{ $approvedCount }}</p>
                    <p class="pt-hero-stat-label">Access approved</p>
                </div>
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">{{ $pendingCount }}</p>
                    <p class="pt-hero-stat-label">Pending approval</p>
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

                <div class="pt-file-list">
                    @foreach ($relationshipCards as $card)
                        @php
                            /** @var \App\Domains\Patients\Models\Patient $relationship */
                            $relationship = $card['patient'];
                            $status = $relationship->reports_access_status;
                            $therapistUser = $relationship->therapist?->user;
                            $therapistName = trim(collect([$therapistUser?->first_name, $therapistUser?->last_name])->filter()->implode(' '));
                            $therapistName = $therapistName !== '' ? \Illuminate\Support\Str::title($therapistName) : 'Your therapist';
                            $therapistType = $relationship->therapist?->type?->value;
                            $initials = strtoupper(substr($therapistUser?->first_name ?? '?', 0, 1)).strtoupper(substr($therapistUser?->last_name ?? '', 0, 1));
                            $countdown = $status->value === 'pending' ? $this->pendingCountdown($relationship) : null;
                            $isExpired = $countdown === 'Expired';
                        @endphp

                        <article
                            class="pt-file-card pt-file-card--{{ $status->value }}"
                            wire:key="file-card-{{ $relationship->id }}-{{ $status->value }}"
                        >
                            <div class="pt-selector-avatar" aria-hidden="true">
                                {{ $initials !== '' ? $initials : '?' }}
                            </div>

                            <div class="pt-file-card-main">
                                <p class="pt-selector-name">{{ $therapistName }}</p>
                                <p class="pt-selector-meta">{{ $therapistType ?? 'Therapist' }}</p>

                                @if ($status->value === 'pending')
                                    <p class="pt-file-card-note">
                                        Your therapist has requested access to share reports with you.
                                    </p>
                                    @if ($countdown !== null)
                                        <p @class([
                                            'pt-file-card-countdown',
                                            'pt-file-card-countdown--expired' => $isExpired,
                                        ])>
                                            {{ $countdown }}
                                        </p>
                                    @endif
                                @elseif ($status->value === 'declined')
                                    <p class="pt-file-card-note pt-file-card-note--muted">You declined access</p>
                                @else
                                    <p class="pt-file-card-note pt-file-card-note--muted">Files shared with you by this therapist</p>
                                @endif
                            </div>

                            <div class="pt-file-card-aside">
                                @if ($status->value === 'approved')
                                    <span class="pt-badge pt-badge--sky">
                                        <span class="pt-badge-dot"></span>
                                        Access approved
                                    </span>
                                    <a
                                        href="{{ \App\Filament\Patient\Pages\TherapistFiles::getUrl(['patient' => $relationship->id], panel: 'patient') }}"
                                        class="pt-file-btn pt-file-btn--primary"
                                    >
                                        View
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/>
                                        </svg>
                                    </a>
                                @elseif ($status->value === 'pending')
                                    <span class="pt-badge pt-badge--amber">
                                        <span class="pt-badge-dot pt-badge-dot--amber"></span>
                                        Pending approval
                                    </span>
                                    @if (! $isExpired)
                                        <div class="pt-file-card-actions">
                                            <button
                                                type="button"
                                                class="pt-file-btn pt-file-btn--ghost"
                                                wire:click="declineAccess({{ $relationship->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="declineAccess({{ $relationship->id }})"
                                            >
                                                Decline
                                            </button>
                                            <button
                                                type="button"
                                                class="pt-file-btn pt-file-btn--primary"
                                                wire:click="approveAccess({{ $relationship->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="approveAccess({{ $relationship->id }})"
                                            >
                                                Approve
                                            </button>
                                        </div>
                                    @endif
                                @else
                                    <span class="pt-file-status-muted">Access declined</span>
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
