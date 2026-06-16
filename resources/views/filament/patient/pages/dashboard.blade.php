<x-filament::page>
    @php
        $user     = auth()->user();
        $name     = $user?->first_name ?? 'there';
        $hour     = (int) now()->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    @endphp

    <link
        href="{{ asset('css/filament/Patient/Pages/dashboard.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/dashboard.css')) ? filemtime(public_path('css/filament/Patient/Pages/dashboard.css')) : 1 }}"
        rel="stylesheet"
    >

    <div class="pt-page">

        {{-- ── Hero welcome card ────────────────────────────────── --}}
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
                    <p class="pt-hero-stat-value">—</p>
                    <p class="pt-hero-stat-label">Next appointment</p>
                </div>
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">—</p>
                    <p class="pt-hero-stat-label">Reports available</p>
                </div>
                <div class="pt-hero-stat">
                    <p class="pt-hero-stat-value">Active</p>
                    <p class="pt-hero-stat-label">Account status</p>
                </div>
            </div>
        </div>

        {{-- ── Next appointment ─────────────────────────────────── --}}
        <section class="pt-section">
            <p class="pt-section-label">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z"/>
                </svg>
                Next appointment
            </p>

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
        </section>

        {{-- ── Quick access ─────────────────────────────────────── --}}
        <section class="pt-section">
            <p class="pt-section-label">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z"/>
                </svg>
                Quick access
            </p>

            <div class="pt-quick-grid">

                {{-- My Reports --}}
                <a href="{{ \App\Filament\Patient\Pages\Reports::getUrl(panel: 'patient') }}" class="pt-quick-card">
                    <span class="pt-quick-icon pt-quick-icon--sky">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25M9 16.5v.75m3-3v3M15 12v5.25m-4.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>
                        </svg>
                    </span>
                    <div class="pt-quick-copy">
                        <p class="pt-quick-title">My Reports</p>
                        <p class="pt-quick-sub">View &amp; download reports shared by your therapist</p>
                    </div>
                    <svg class="pt-quick-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/>
                    </svg>
                </a>

                {{-- Security --}}
                <a href="{{ \App\Filament\Patient\Pages\ChangePassword::getUrl(panel: 'patient') }}" class="pt-quick-card">
                    <span class="pt-quick-icon pt-quick-icon--emerald">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/>
                        </svg>
                    </span>
                    <div class="pt-quick-copy">
                        <p class="pt-quick-title">Security</p>
                        <p class="pt-quick-sub">Update your account password</p>
                    </div>
                    <svg class="pt-quick-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/>
                    </svg>
                </a>

            </div>
        </section>

        {{-- ── Portal notice ────────────────────────────────────── --}}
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
