<x-filament::page>
    <link
        href="{{ asset('css/filament/Patient/Pages/reports.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/reports.css')) ? filemtime(public_path('css/filament/Patient/Pages/reports.css')) : 1 }}"
        rel="stylesheet"
    >

    <div class="pt-page">

        {{-- ── Page header card ─────────────────────────────────── --}}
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
            {{-- Count badge — Phase 2: replace 0 with $this->reports->count() --}}
            <span class="pt-reports-count-badge">0 reports</span>
        </div>

        {{-- ── Report list / empty state ─────────────────────────── --}}
        {{--
            Phase 1 — UI scaffold only.
            Replace this block with a @forelse loop over $this->reports
            when the report-sharing feature is built.
        --}}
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

        {{-- ── Portal notice ─────────────────────────────────────── --}}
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
