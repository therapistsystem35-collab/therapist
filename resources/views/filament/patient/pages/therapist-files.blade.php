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
        $relationship = $this->patientRelationship;
        $therapistUser = $relationship->therapist?->user;
        $therapistName = trim(collect([$therapistUser?->first_name, $therapistUser?->last_name])->filter()->implode(' '));
        $therapistName = $therapistName !== '' ? \Illuminate\Support\Str::title($therapistName) : 'Your therapist';
        $therapistType = $relationship->therapist?->type?->value;
        $initials = strtoupper(substr($therapistUser?->first_name ?? '?', 0, 1)).strtoupper(substr($therapistUser?->last_name ?? '', 0, 1));
    @endphp

    <div class="pt-page">

        <div class="pt-files-back-row">
            <a href="{{ \App\Filament\Patient\Pages\Reports::getUrl(panel: 'patient') }}" class="pt-files-back-link">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/>
                </svg>
                Back to My Files
            </a>
        </div>

        <div class="pt-files-detail-header">
            <div class="pt-selector-avatar" aria-hidden="true">{{ $initials !== '' ? $initials : '?' }}</div>
            <div class="pt-file-card-main">
                <p class="pt-selector-name">{{ $therapistName }}</p>
                <p class="pt-selector-meta">{{ $therapistType ?? 'Therapist' }}</p>
            </div>
            <span class="pt-badge pt-badge--sky">
                <span class="pt-badge-dot"></span>
                Access approved
            </span>
        </div>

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
            </div>
        </section>

        @include('filament.patient.pages.partials.files-portal-notice')

    </div>
</x-filament::page>
