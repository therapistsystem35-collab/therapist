<x-filament::page>
    @push('styles')
        <link
            href="{{ asset('css/filament/Patient/Pages/case-detail.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/case-detail.css')) ? filemtime(public_path('css/filament/Patient/Pages/case-detail.css')) : 1 }}"
            rel="stylesheet"
        >
    @endpush

    @php
        $injury = $this->injury;
        $patient = $this->patient;
        $therapistUser = $patient->therapist;
        $therapistName = trim(collect([$therapistUser?->first_name, $therapistUser?->last_name])->filter()->implode(' '));
        $therapistName = $therapistName !== '' ? \Illuminate\Support\Str::title($therapistName) : 'Therapist';
        $isActive = $injury->status === 'active';
        $sessions = $injury->workoutSessions;
        $showCaseReport = ! $isActive && $injury->hasReport();
    @endphp

    <div class="cd-page">

        <div class="cd-back-row">
            <a href="{{ \App\Filament\Patient\Pages\TherapistDetail::getUrl(['patientId' => $patient->id], panel: 'patient') }}" class="cd-back-link">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/>
                </svg>
                {{ $therapistName }}
            </a>
        </div>

        <div class="cd-case-header">
            <div class="cd-case-header-main">
                <h1 class="cd-case-title">{{ $injury->title ?: 'Untitled case' }}</h1>
                <span @class([
                    'cd-status-badge',
                    'cd-status-badge--active' => $isActive,
                    'cd-status-badge--closed' => ! $isActive,
                ])>
                    {{ $isActive ? 'Active' : 'Closed' }}
                </span>
            </div>
            <p class="cd-case-meta">
                @if ($isActive)
                    Active since {{ $injury->injury_date?->format('M d, Y') ?? '—' }}
                @else
                    Closed {{ $injury->end_date?->format('M d, Y') ?? '—' }}
                @endif
            </p>
        </div>

        @if ($showCaseReport)
            <div class="cd-report-banner">
                <div class="cd-report-banner-text">
                    <p class="cd-report-banner-title">Case report available</p>
                    <p class="cd-report-banner-sub">Full summary of this episode for doctor referral</p>
                </div>
                <div class="cd-report-banner-actions">
                    <a
                        href="{{ route('filament.patient.report.case.view', $injury->id) }}"
                        target="_blank"
                        class="cd-report-banner-btn cd-report-banner-btn--ghost"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                        </svg>
                        View
                    </a>
                    <button
                        type="button"
                        class="cd-report-banner-btn"
                        wire:click="downloadCaseReport"
                        wire:loading.attr="disabled"
                        wire:target="downloadCaseReport"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                        </svg>
                        Download
                    </button>
                </div>
            </div>
        @endif

        <section class="cd-sessions-section">
            <p class="cd-section-label">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/>
                </svg>
                Session history
            </p>

            @if ($sessions->isNotEmpty())
                <div class="cd-table-wrap">
                    <table class="cd-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Duration</th>
                                <th>Pain before</th>
                                <th>Pain after</th>
                                <th>Exercises</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sessions as $session)
                                @php
                                    $exerciseNames = $session->sessionExercises
                                        ->map(fn ($se) => $se->exercise?->name)
                                        ->filter()
                                        ->implode(', ');
                                @endphp
                                <tr wire:key="session-row-{{ $session->id }}">
                                    <td>{{ $session->session_date?->format('M d, Y') ?? '—' }}</td>
                                    <td>{{ $session->duration_minutes !== null ? $session->duration_minutes . ' min' : '—' }}</td>
                                    <td>{{ $session->pain_level_before !== null ? $session->pain_level_before . '/10' : '—' }}</td>
                                    <td>{{ $session->pain_level_after !== null ? $session->pain_level_after . '/10' : '—' }}</td>
                                    <td class="cd-cell-exercises">{{ $exerciseNames !== '' ? $exerciseNames : '—' }}</td>
                                    <td class="cd-cell-action">
                                        <div class="cd-action-group">
                                            <a
                                                href="{{ route('filament.patient.report.session.view', $session->id) }}"
                                                target="_blank"
                                                class="cd-download-icon-btn"
                                                title="View session report"
                                            >
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                                </svg>
                                            </a>
                                            <button
                                                type="button"
                                                class="cd-download-icon-btn"
                                                wire:click="downloadSessionReport({{ $session->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="downloadSessionReport({{ $session->id }})"
                                                title="Download session report"
                                            >
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="cd-sessions-empty">No sessions recorded yet.</p>
            @endif
        </section>

    </div>
</x-filament::page>
