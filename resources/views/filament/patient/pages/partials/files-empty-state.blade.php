<div class="pt-empty-state">
    <div class="pt-empty-icon-wrap">
        <div class="pt-empty-icon-inner">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25M9 16.5v.75m3-3v3M15 12v5.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
            </svg>
        </div>
        @if ($showWaitingBadge ?? false)
            <span class="pt-empty-icon-badge">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                </svg>
            </span>
        @endif
    </div>

    <h3 class="pt-empty-title">No reports yet</h3>
    <p class="pt-empty-sub">
        Your therapist hasn't shared any reports with you yet.
        Reports will appear here once they're available.
    </p>

    @if ($showWaitingBadge ?? false)
        <span class="pt-badge pt-badge--amber">
            <span class="pt-badge-dot pt-badge-dot--amber"></span>
            Waiting for therapist
        </span>
    @endif
</div>
