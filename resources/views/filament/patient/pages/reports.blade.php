<x-filament::page>
    <link
        href="{{ asset('css/filament/Patient/Pages/reports.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/reports.css')) ? filemtime(public_path('css/filament/Patient/Pages/reports.css')) : 1 }}"
        rel="stylesheet"
    >

    @php
        $pendingPatients  = $this->pendingPatients;
        $approvedPatients = $this->approvedPatients;
        $declinedPatients = $this->declinedPatients;
        $hasAnyVisible    = $pendingPatients->isNotEmpty()
            || $approvedPatients->isNotEmpty()
            || $declinedPatients->isNotEmpty();
    @endphp

    <div class="pt-page">

        {{-- ── Page header card ─────────────────────────────────────── --}}
        <div class="pt-reports-header">
            <div class="pt-reports-header-inner">
                <span class="pt-reports-header-icon">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25M9 16.5v.75m3-3v3M15 12v5.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
                    </svg>
                </span>
                <div>
                    <h2 class="pt-reports-title">My Reports</h2>
                    <p class="pt-reports-subtitle">Reports your therapist has made available to you</p>
                </div>
            </div>
            <span class="pt-reports-count-badge">0 reports</span>
        </div>

        {{-- ── Pending-approval cards ────────────────────────────────── --}}
        @foreach ($pendingPatients as $pending)
            @php
                $countdown  = $this->pendingCountdown($pending);
                $isExpired  = $countdown === 'Expired';
            @endphp
            <div class="pt-approval-card" wire:key="approval-{{ $pending->id }}">
                <div class="pt-approval-card-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"/>
                    </svg>
                </div>
                <div class="pt-approval-card-body">
                    <p class="pt-approval-card-therapist">
                        {{ $pending->therapist?->user?->first_name }} {{ $pending->therapist?->user?->last_name }}
                    </p>
                    <p class="pt-approval-card-message">
                        Your therapist has requested access to share reports with you.
                    </p>
                    @if ($countdown !== null)
                        <p class="pt-approval-card-countdown {{ $isExpired ? 'pt-approval-card-countdown--expired' : '' }}">
                            @if ($isExpired)
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="display:inline;vertical-align:middle;margin-right:3px"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                Expired
                            @else
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="display:inline;vertical-align:middle;margin-right:3px"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                {{ $countdown }}
                            @endif
                        </p>
                    @endif
                </div>
                @if (! $isExpired)
                    <div class="pt-approval-card-actions">
                        <button
                            type="button"
                            class="pt-btn-approve"
                            wire:click="approveAccess({{ $pending->id }})"
                            wire:loading.attr="disabled"
                            wire:target="approveAccess({{ $pending->id }})"
                        >
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/>
                            </svg>
                            Approve
                        </button>
                        <button
                            type="button"
                            class="pt-btn-decline"
                            wire:click="declineAccess({{ $pending->id }})"
                            wire:loading.attr="disabled"
                            wire:target="declineAccess({{ $pending->id }})"
                        >
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                            </svg>
                            Decline
                        </button>
                    </div>
                @endif
            </div>
        @endforeach

        {{-- ── Approved relationships (real data, no "Waiting" text) ─── --}}
        @foreach ($approvedPatients as $approved)
            <div class="pt-reports-body" wire:key="approved-{{ $approved->id }}">
                <div class="pt-approved-header">
                    <div class="pt-approved-header-icon">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/>
                        </svg>
                    </div>
                    <p class="pt-approved-header-name">
                        {{ $approved->therapist?->user?->first_name }} {{ $approved->therapist?->user?->last_name }}
                    </p>
                    <span class="pt-approved-badge">Access approved</span>
                </div>

                <div class="pt-empty-state">
                    <div class="pt-empty-icon-wrap">
                        <div class="pt-empty-icon-inner">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25M9 16.5v.75m3-3v3M15 12v5.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
                            </svg>
                        </div>
                    </div>

                    <h3 class="pt-empty-title">No reports yet</h3>
                    <p class="pt-empty-sub">
                        Your therapist hasn't shared any reports with you yet.
                        Reports will appear here once they're available.
                    </p>
                    {{-- No "Waiting for therapist" badge for approved relationships --}}
                </div>
            </div>
        @endforeach

        {{-- ── Declined relationships (dismissed-state row) ─────────── --}}
        @foreach ($declinedPatients as $declined)
            <div class="pt-declined-row" wire:key="declined-{{ $declined->id }}">
                <div class="pt-declined-icon">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                    </svg>
                </div>
                <div class="pt-declined-body">
                    <p class="pt-declined-name">
                        {{ $declined->therapist?->user?->first_name }} {{ $declined->therapist?->user?->last_name }}
                    </p>
                    <p class="pt-declined-message">You declined access</p>
                </div>
            </div>
        @endforeach

        {{-- ── Default empty state (only when nothing else is shown) ─── --}}
        @if (! $hasAnyVisible)
            <div class="pt-reports-body">
                <div class="pt-empty-state">

                    <div class="pt-empty-icon-wrap">
                        <div class="pt-empty-icon-inner">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25M9 16.5v.75m3-3v3M15 12v5.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
                            </svg>
                        </div>
                        <span class="pt-empty-icon-badge">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                            </svg>
                        </span>
                    </div>

                    <h3 class="pt-empty-title">No reports yet</h3>
                    <p class="pt-empty-sub">
                        Your therapist hasn't shared any reports with you yet.
                        Reports will appear here once they're available.
                    </p>

                    <span class="pt-badge pt-badge--amber">
                        <span class="pt-badge-dot pt-badge-dot--amber"></span>
                        Waiting for therapist
                    </span>

                </div>
            </div>
        @endif

        {{-- ── Portal notice ─────────────────────────────────────────── --}}
        <div class="pt-info-banner">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" style="flex-shrink:0;margin-top:1px">
                <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/>
            </svg>
            <span>
                Reports are shared by your therapist.
                You cannot upload or edit reports in this portal.
            </span>
        </div>

    </div>
</x-filament::page>
