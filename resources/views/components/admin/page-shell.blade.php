@props([
    'emptyTitle' => 'Content coming soon',
    'emptyDescription' => 'This section will be built out in a later step.',
])

<div class="admin-page-shell">
    <div class="admin-page-shell__card">
        <div class="admin-page-shell__placeholder">
            <div class="admin-page-shell__placeholder-icon" aria-hidden="true">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none">
                    <path
                        d="M12 6v6l4 2"
                        stroke="currentColor"
                        stroke-width="1.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                    <path
                        d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20Z"
                        stroke="currentColor"
                        stroke-width="1.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
            </div>
            <h3 class="admin-page-shell__placeholder-title">{{ $emptyTitle }}</h3>
            <p class="admin-page-shell__placeholder-text">{{ $emptyDescription }}</p>
        </div>
    </div>
</div>
