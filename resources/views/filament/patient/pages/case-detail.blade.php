<x-filament::page>
    @push('styles')
        <link
            href="{{ asset('css/filament/Patient/Pages/case-detail.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/case-detail.css')) ? filemtime(public_path('css/filament/Patient/Pages/case-detail.css')) : 1 }}"
            rel="stylesheet"
        >
        <link
            href="{{ asset('css/filament/Patient/Pages/dark-overrides.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/dark-overrides.css')) ? filemtime(public_path('css/filament/Patient/Pages/dark-overrides.css')) : 1 }}"
            rel="stylesheet"
        >
    @endpush

    @php
        $injury = $this->injury;
        $isActive = $injury->status === 'active';
        $sessions = $injury->workoutSessions->sortBy([['session_date', 'desc'], ['id', 'desc']])->values();
        $latestSession = $sessions->first();
        $sessionPaymentPaidByDate = $this->sessionPaymentPaidByDate;
        $totalSessionCount = (int) ($injury->workout_sessions_count ?? $sessions->count());
        $sessionsCapped = $totalSessionCount > \App\Domains\PatientPortal\Support\PortalCaseDetailLimits::MAX_SESSIONS;
    @endphp

    <div
        class="cd-page"
        x-data="{
            exercisesModalOpen: false,
            exercisesModalSubmitting: false,
            openExercisesModal(sessionId) {
                if (this.exercisesModalSubmitting) {
                    return;
                }
                this.exercisesModalSubmitting = true;
                $wire.openSessionExercises(Number(sessionId))
                    .then(() => {
                        this.exercisesModalOpen = true;
                    })
                    .finally(() => {
                        this.exercisesModalSubmitting = false;
                    });
            },
            closeExercisesModal() {
                this.exercisesModalOpen = false;
                $wire.closeSessionExercises();
            },
            openSignedDocument(documentId, download) {
                $wire.exerciseDocumentUrl(Number(documentId), Boolean(download)).then((url) => {
                    if (typeof url === 'string' && url !== '') {
                        window.open(url, '_blank', 'noopener,noreferrer');
                    }
                });
            },
        }"
        x-effect="document.body.style.overflow = exercisesModalOpen ? 'hidden' : ''"
    >

        <a class="pt-back-link" href="{{ \App\Filament\Patient\Pages\TherapistDetail::getUrl(['encryptedPatientId' => \App\Core\Support\EncryptedId::encode($this->patientId)], panel: 'patient') }}">← Back to treatment cases</a>
        <x-ui.breadcrumb class="pt-desktop-breadcrumb" :items="$this->getPageBreadcrumbItems()" truncate />

        @php
            $caseSubtitle = $isActive
                ? 'Active since '.($injury->injury_date?->format('M d, Y') ?? '—')
                : 'Closed '.($injury->end_date?->format('M d, Y') ?? '—');
        @endphp

        <x-ui.admin-page-header
            :title="$injury->title ?: 'Untitled case'"
            :subtitle="$caseSubtitle"
        >
            <x-slot:meta>
                <span @class([
                    'admin-page-header__badge',
                    'admin-page-header__badge--success' => $isActive,
                    'admin-page-header__badge--muted' => ! $isActive,
                ])>
                    {{ $isActive ? 'Active' : 'Closed' }}
                </span>
            </x-slot:meta>
        </x-ui.admin-page-header>

        <section class="pt-treatment-summary" aria-label="Treatment activity">
            <div>
                <span class="pt-treatment-summary__value">{{ $totalSessionCount }}</span>
                <span class="pt-treatment-summary__label">{{ \Illuminate\Support\Str::plural('Session', $totalSessionCount) }} recorded</span>
            </div>
            <div>
                <span class="pt-treatment-summary__value pt-treatment-summary__value--date">{{ $latestSession?->session_date?->format('M j, Y') ?? 'No sessions yet' }}</span>
                <span class="pt-treatment-summary__label">Latest session</span>
            </div>
        </section>

        @php
            $progressPayload = $this->painProgressionPayload;
        @endphp
        @if ($progressPayload['sessionsWithPainData'] > 0)
            <section class="cd-progress-section" aria-label="Pain progression">
                <div class="cd-progress-stats">
                    <div class="cd-progress-stat">
                        <span class="cd-progress-stat__value">{{ $progressPayload['sessionsWithPainData'] }}</span>
                        <span class="cd-progress-stat__label">{{ \Illuminate\Support\Str::plural('Session', $progressPayload['sessionsWithPainData']) }} with pain data</span>
                    </div>
                    @if (! $isActive)
                        <a
                            href="{{ route('filament.patient.exports.case', \App\Core\Support\EncryptedId::encode((int) $injury->id)) }}"
                            class="cd-case-download-btn"
                            title="Download full case report PDF"
                        >
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                            </svg>
                            Download case report
                        </a>
                    @endif
                </div>

                @if ($progressPayload['hasChart'])
                    <div class="cd-pain-chart-card">
                        <div class="cd-pain-chart-card__head">
                            <p class="cd-pain-chart-card__label">Pain progression</p>
                            <p class="cd-pain-chart-card__sub">Before and after pain levels across sessions</p>
                        </div>
                        <div class="cd-pain-chart-card__canvas-wrap">
                            <canvas
                                id="cd-pain-chart-canvas"
                                wire:ignore
                                role="img"
                                aria-label="Pain levels before and after across your treatment sessions"
                            ></canvas>
                        </div>
                        <script
                            type="application/json"
                            id="cd-pain-chart-payload"
                            wire:ignore
                            wire:key="cd-pain-chart-{{ md5(json_encode($progressPayload)) }}"
                        >@json($progressPayload)</script>
                    </div>
                @endif
            </section>
        @endif

        @if (! $isActive && $progressPayload['sessionsWithPainData'] === 0)
            <div class="cd-case-download-row">
                <a
                    href="{{ route('filament.patient.exports.case', \App\Core\Support\EncryptedId::encode((int) $injury->id)) }}"
                    class="cd-case-download-btn"
                    title="Download full case report PDF"
                >
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                    </svg>
                    Download case report
                </a>
            </div>
        @endif

        <section class="cd-sessions-section">
            <div class="pt-section-heading">
                <h2 class="cd-section-label">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/>
                </svg>
                Session history
                </h2>
                <span class="pt-section-hint">
                    @if ($sessionsCapped)
                        Newest {{ $sessions->count() }} of {{ $totalSessionCount }}
                    @else
                        Newest first
                    @endif
                </span>
            </div>

            @if ($sessions->isNotEmpty())
                <div class="cd-table-wrap">
                    <table class="cd-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Duration</th>
                                <th>Exercises</th>
                                <th>Payment</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sessions as $session)
                                @php
                                    $exerciseNames = $session->sessionExercises
                                        ->map(fn ($se) => $se->exercise?->name)
                                        ->filter()
                                        ->implode(', ');
                                    $sessionDateKey = $session->session_date?->format('Y-m-d');
                                    $isSessionPaid = $sessionDateKey !== null
                                        && (bool) ($sessionPaymentPaidByDate[$sessionDateKey] ?? false);
                                    $dotClass = match(true) {
                                        $session->pain_level_after === null => 'cd-session-dot--neutral',
                                        $session->pain_level_after >= 7     => 'cd-session-dot--red',
                                        $session->pain_level_after >= 4     => 'cd-session-dot--amber',
                                        default                             => 'cd-session-dot--green',
                                    };
                                @endphp
                                <tr wire:key="session-row-{{ $session->id }}">
                                    <td><span aria-hidden="true" class="cd-session-dot {{ $dotClass }}"></span><span class="cd-session-number">Session {{ (int) ($session->case_ordinal ?? ($totalSessionCount - $loop->index)) }}</span>{{ $session->session_date?->format('M d, Y') ?? '—' }}</td>
                                    <td>{{ $session->duration_minutes !== null ? $session->duration_minutes . ' min' : '—' }}</td>
                                    <td class="cd-cell-exercises">{{ $exerciseNames !== '' ? $exerciseNames : '—' }}</td>
                                    <td class="cd-cell-payment">
                                        <span @class([
                                            'cd-payment-badge',
                                            'cd-payment-badge--paid' => $isSessionPaid,
                                            'cd-payment-badge--unpaid' => ! $isSessionPaid,
                                        ])>
                                            <span class="cd-payment-badge__dot" aria-hidden="true"></span>
                                            {{ $isSessionPaid ? 'Paid' : 'Not paid' }}
                                        </span>
                                    </td>
                                    <td class="cd-cell-action">
                                        <div class="cd-action-group">
                                            <a
                                                href="{{ route('filament.patient.report.session.view', \App\Core\Support\EncryptedId::encode((int) $session->id)) }}"
                                                target="_blank" rel="noopener noreferrer"
                                                class="cd-download-icon-btn"
                                                title="View session report"
                                            >
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                                </svg>
                                                <span>View report</span>
                                            </a>
                                            <a
                                                href="{{ route('filament.patient.exports.session', \App\Core\Support\EncryptedId::encode((int) $session->id)) }}"
                                                class="cd-download-icon-btn"
                                                title="Download session report"
                                            >
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                                                </svg>
                                                <span>Download PDF</span>
                                            </a>
                                            <button
                                                type="button"
                                                class="cd-download-icon-btn"
                                                title="View exercises"
                                                aria-label="View exercises"
                                                x-on:click="openExercisesModal({{ (int) $session->id }})"
                                            >
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                                                </svg>
                                                <span>Exercises</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="cd-session-cards" aria-label="Session history">
                    @foreach ($sessions as $session)
                        @php
                            $exerciseNames = $session->sessionExercises
                                ->map(fn ($se) => $se->exercise?->name)
                                ->filter()
                                ->implode(', ');
                            $sessionDateKey = $session->session_date?->format('Y-m-d');
                            $isSessionPaid = $sessionDateKey !== null
                                && (bool) ($sessionPaymentPaidByDate[$sessionDateKey] ?? false);
                            $dotClass = match(true) {
                                $session->pain_level_after === null => 'cd-session-dot--neutral',
                                $session->pain_level_after >= 7     => 'cd-session-dot--red',
                                $session->pain_level_after >= 4     => 'cd-session-dot--amber',
                                default                             => 'cd-session-dot--green',
                            };
                        @endphp
                        <article class="cd-session-card" wire:key="session-card-{{ $session->id }}">
                            <div class="cd-session-card__head">
                                <div>
                                    <span class="cd-session-card__label"><span aria-hidden="true" class="cd-session-dot {{ $dotClass }}"></span>Session {{ (int) ($session->case_ordinal ?? ($totalSessionCount - $loop->index)) }}{{ $loop->first ? ' · Latest' : '' }}</span>
                                    <p class="cd-session-card__title">{{ $session->session_date?->format('M d, Y') ?? '—' }}</p>
                                </div>
                                <span @class([
                                    'cd-payment-badge',
                                    'cd-payment-badge--paid' => $isSessionPaid,
                                    'cd-payment-badge--unpaid' => ! $isSessionPaid,
                                ])>
                                    <span class="cd-payment-badge__dot" aria-hidden="true"></span>
                                    {{ $isSessionPaid ? 'Paid' : 'Not paid' }}
                                </span>
                            </div>

                            <dl class="cd-session-card__details">
                                <div class="cd-session-card__detail">
                                    <dt>Duration</dt>
                                    <dd>{{ $session->duration_minutes !== null ? $session->duration_minutes . ' min' : '—' }}</dd>
                                </div>
                                <div class="cd-session-card__detail cd-session-card__detail--full">
                                    <dt>Exercises</dt>
                                    <dd>{{ $exerciseNames !== '' ? $exerciseNames : '—' }}</dd>
                                </div>
                            </dl>

                            <div class="cd-session-card__actions" aria-label="Session actions">
                                <a
                                    href="{{ route('filament.patient.report.session.view', \App\Core\Support\EncryptedId::encode((int) $session->id)) }}"
                                    target="_blank" rel="noopener noreferrer"
                                    class="cd-download-icon-btn"
                                    title="View session report"
                                    aria-label="View session report"
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                    </svg>
                                    <span>View report</span>
                                </a>
                                <a
                                    href="{{ route('filament.patient.exports.session', \App\Core\Support\EncryptedId::encode((int) $session->id)) }}"
                                    class="cd-download-icon-btn"
                                    title="Download session report"
                                    aria-label="Download session report"
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                                    </svg>
                                    <span>Download PDF</span>
                                </a>
                                <button
                                    type="button"
                                    class="cd-download-icon-btn"
                                    title="View exercises"
                                    aria-label="View exercises"
                                    x-on:click="openExercisesModal({{ (int) $session->id }})"
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                                    </svg>
                                    <span>Exercises</span>
                                </button>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <x-ui.empty-state
                    title="No sessions yet"
                    description="Sessions for this case will appear here once your therapist logs them."
                    icon="calendar-days"
                />
            @endif
        </section>

        <div x-trap.inert.noscroll="exercisesModalOpen">
        <x-form-modal
            title="Session exercises"
            subtitle="Sets, reps, and attachments for this session."
            alpine-show="exercisesModalOpen"
            alpine-close-method="closeExercisesModal"
            dialog-id="patient-session-exercises"
            modal-class="cd-exercises-modal"
        >
            <div class="cd-exercises-modal-body">
                @php
                    $session = $this->viewingExercisesSession;
                @endphp
                @if ($session === null)
                    <x-ui.empty-state
                        title="Select a session"
                        description="Choose Exercises on a session row to load details."
                        icon="calendar-days"
                        size="compact"
                    />
                @else
                    <div
                        wire:key="session-exercises-panel-{{ $session->id }}"
                        class="cd-session-exercises-panel"
                    >
                        <p class="cd-session-exercises-date">
                            {{ $session->session_date?->format('M d, Y') ?? 'Session' }}
                        </p>

                        @if (filled($session->notes) || filled($session->feedback) || filled($session->treatment))
                            <div class="cd-session-info-block">
                                @if (filled($session->notes))
                                    <div class="cd-session-info-field">
                                        <p class="cd-session-info-label">Session notes</p>
                                        <p class="cd-session-info-text">{{ $session->notes }}</p>
                                    </div>
                                @endif
                                @if (filled($session->feedback))
                                    <div class="cd-session-info-field">
                                        <p class="cd-session-info-label">Feedback</p>
                                        <p class="cd-session-info-text">{{ $session->feedback }}</p>
                                    </div>
                                @endif
                                @if (filled($session->treatment))
                                    <div class="cd-session-info-field">
                                        <p class="cd-session-info-label">Treatment</p>
                                        <p class="cd-session-info-text">{{ $session->treatment }}</p>
                                    </div>
                                @endif
                            </div>
                        @endif

                        @forelse ($session->sessionExercises as $sessionExercise)
                            @php
                                $exercise = $sessionExercise->exercise;
                                $documents = $exercise?->documents ?? collect();
                                $videoUrl = filled($exercise?->video_url) ? trim((string) $exercise->video_url) : null;
                                $hasAttachments = $videoUrl !== null || $documents->isNotEmpty();
                            @endphp
                            <article
                                wire:key="session-exercise-{{ $session->id }}-{{ $sessionExercise->id }}"
                                class="cd-exercise-card"
                            >
                                <h3 class="cd-exercise-card__title">{{ $exercise?->name ?: 'Exercise' }}</h3>

                                <dl class="cd-exercise-meta">
                                    @if ($sessionExercise->sets !== null)
                                        <div class="cd-stat-chip">
                                            <dt class="cd-visually-hidden">Sets</dt>
                                            <dd>
                                                <span class="cd-stat-chip__icon" aria-hidden="true">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m5 7 7-3 7 3-7 3-7-3Z"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 7 3 7-3M5 17l7 3 7-3"/>
                                                    </svg>
                                                </span>
                                                <span class="cd-stat-chip__value">{{ $sessionExercise->sets }}</span>
                                                <span class="cd-stat-chip__unit">sets</span>
                                            </dd>
                                        </div>
                                    @endif
                                    @if ($sessionExercise->reps !== null)
                                        <div class="cd-stat-chip">
                                            <dt class="cd-visually-hidden">Repetitions</dt>
                                            <dd>
                                                <span class="cd-stat-chip__icon" aria-hidden="true">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 7H7a4 4 0 0 0-4 4"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m14 4 3 3-3 3M7 17h10a4 4 0 0 0 4-4"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m10 20-3-3 3-3"/>
                                                    </svg>
                                                </span>
                                                <span class="cd-stat-chip__value">{{ $sessionExercise->reps }}</span>
                                                <span class="cd-stat-chip__unit">reps</span>
                                            </dd>
                                        </div>
                                    @endif
                                    @if ($sessionExercise->duration_seconds !== null)
                                        <div class="cd-stat-chip">
                                            <dt class="cd-visually-hidden">Duration</dt>
                                            <dd>
                                                <span class="cd-stat-chip__icon" aria-hidden="true">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                        <circle cx="12" cy="13" r="7"/>
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v3l2 2M9 3h6"/>
                                                    </svg>
                                                </span>
                                                <span class="cd-stat-chip__value">{{ $sessionExercise->duration_seconds }}</span>
                                                <span class="cd-stat-chip__unit">sec</span>
                                            </dd>
                                        </div>
                                    @endif
                                    @if ($sessionExercise->weight !== null)
                                        <div class="cd-stat-chip">
                                            <dt class="cd-visually-hidden">Weight</dt>
                                            <dd>
                                                <span class="cd-stat-chip__icon" aria-hidden="true">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9v6M3.5 10.5v3M18 9v6m2.5-4.5v3M6 12h12"/>
                                                    </svg>
                                                </span>
                                                <span class="cd-stat-chip__value">{{ rtrim(rtrim(number_format((float) $sessionExercise->weight, 1, '.', ''), '0'), '.') }}</span>
                                                <span class="cd-stat-chip__unit">kg</span>
                                            </dd>
                                        </div>
                                    @endif
                                </dl>

                                @if (filled($sessionExercise->eequipment))
                                    <p class="cd-exercise-equipment">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 8h16M6 8v8m12-8v8M4 16h16"/>
                                        </svg>
                                        <span>{{ $sessionExercise->eequipment }}</span>
                                    </p>
                                @endif

                                @if (filled($sessionExercise->notes))
                                    <p class="cd-exercise-notes">{{ $sessionExercise->notes }}</p>
                                @endif

                                @if ($hasAttachments)
                                    <div class="cd-exercise-attachments">
                                        <p class="cd-exercise-attachments__label">Attachments</p>
                                        <ul class="cd-exercise-attachments__list">
                                            @if ($videoUrl !== null)
                                                <li>
                                                    <a
                                                        href="{{ $videoUrl }}"
                                                        target="_blank" rel="noopener noreferrer"
                                                        class="cd-attachment-link cd-attachment-link--video"
                                                    >
                                                        <svg class="cd-attachment-link__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                            <circle cx="12" cy="12" r="9"/>
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="m10 8 6 4-6 4V8Z"/>
                                                        </svg>
                                                        Watch video
                                                    </a>
                                                </li>
                                            @endif

                                            @foreach ($documents as $document)
                                                @php
                                                    $isImage = $document->isImage();
                                                    $label = filled($document->file_name)
                                                        ? (string) $document->file_name
                                                        : ($isImage ? 'Image' : 'Document');
                                                @endphp
                                                <li wire:key="session-exercise-doc-{{ $session->id }}-{{ $document->id }}">
                                                    <button
                                                        type="button"
                                                        class="cd-attachment-link {{ $isImage ? 'cd-attachment-link--image' : 'cd-attachment-link--file' }}"
                                                        x-on:click="openSignedDocument({{ (int) $document->id }}, {{ $isImage ? 'false' : 'true' }})"
                                                    >
                                                        @if ($isImage)
                                                            <svg class="cd-attachment-link__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                                <rect x="3" y="4" width="18" height="16" rx="2"/>
                                                                <circle cx="9" cy="10" r="2"/>
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 18 5-5 3 3 2-2 4 4"/>
                                                            </svg>
                                                        @else
                                                            <svg class="cd-attachment-link__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 3h8l4 4v14H6V3Z"/>
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5M9 13h6M9 17h6"/>
                                                            </svg>
                                                        @endif
                                                        {{ $label }}
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </article>
                        @empty
                            <x-ui.empty-state
                                title="No exercises yet"
                                description="No exercises recorded for this session."
                                icon="heart"
                                size="compact"
                            />
                        @endforelse
                    </div>
                @endif
            </div>

            <div class="tm-footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-on:click="closeExercisesModal()"
                >
                    Close
                </button>
            </div>
        </x-form-modal>
        </div>

        {{-- Chart.js loads async on first visible pain-chart build. --}}
        @script
        <script>
        (function () {
            var cdChartInstance = null;

            function destroyCdPainChart() {
                if (cdChartInstance) {
                    cdChartInstance.destroy();
                    cdChartInstance = null;
                }
            }

            function ensureChartJs(callback) {
                if (typeof Chart !== 'undefined') {
                    callback();

                    return;
                }

                var script = document.querySelector('script[src*="chart.umd.js"]');

                if (! script) {
                    var csp = window.__theralinkCsp || {};
                    var chartJs = csp.chartJs || {};

                    script = document.createElement('script');
                    script.src = chartJs.url || @js(asset(config('vendor-assets.chart_js')));
                    script.setAttribute('data-navigate-once', '');
                    script.async = true;

                    if (csp.nonce) {
                        script.nonce = csp.nonce;
                    }

                    document.head.appendChild(script);
                }

                script.addEventListener('load', callback, { once: true });
            }

            function scheduleBuild() {
                setTimeout(function () {
                    ensureChartJs(buildCdPainChart);
                }, 30);
            }

            function parseCdPayload() {
                var el = document.getElementById('cd-pain-chart-payload');
                if (!el) { return null; }
                try {
                    return JSON.parse(el.textContent || el.innerText || '{}');
                } catch (e) {
                    return null;
                }
            }

            function readCdChartTheme() {
                var root = document.querySelector('.cd-pain-chart-card');
                var styles = root ? getComputedStyle(root) : getComputedStyle(document.documentElement);
                function v(prop, fallback) {
                    var val = styles.getPropertyValue(prop).trim();
                    return val !== '' ? val : fallback;
                }
                return {
                    before:       v('--cd-chart-before-color',   '#d4846a'),
                    after:        v('--cd-chart-after-color',    '#4cae93'),
                    beforeSoft:   v('--cd-chart-before-soft',    'rgba(212,132,106,0.10)'),
                    afterSoft:    v('--cd-chart-after-soft',     'rgba(76,174,147,0.10)'),
                    grid:         v('--cd-chart-grid',           'rgba(0,0,0,0.05)'),
                    tick:         v('--cd-chart-tick',           '#64748b'),
                    tickSoft:     v('--cd-chart-tick-soft',      '#94a3b8'),
                    textMuted:    v('--cd-chart-text-muted',     '#6b7280'),
                    tooltipBg:    v('--cd-chart-tooltip-bg',     '#ffffff'),
                    tooltipText:  v('--cd-chart-tooltip-text',   '#0f172a'),
                    tooltipBorder:v('--cd-chart-tooltip-border', '#e5e7eb'),
                };
            }

            function buildCdPainChart() {
                if (typeof Chart === 'undefined') { return; }
                destroyCdPainChart();

                var payload = parseCdPayload();
                var canvas  = document.getElementById('cd-pain-chart-canvas');

                if (!payload || !payload.hasChart || !canvas) { return; }

                var theme  = readCdChartTheme();
                var points = payload.points || [];

                var labels     = points.map(function (p) { return p.ordinal ? ('#' + p.ordinal) : p.label; });
                var beforeData = points.map(function (p) { return p.before === null ? null : Number(p.before); });
                var afterData  = points.map(function (p) { return p.after  === null ? null : Number(p.after);  });

                cdChartInstance = new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [
                            {
                                label: 'Pain before',
                                data: beforeData,
                                borderColor: theme.before,
                                backgroundColor: theme.beforeSoft,
                                pointBackgroundColor: theme.before,
                                pointBorderColor: theme.before,
                                pointHoverBackgroundColor: theme.before,
                                pointHoverBorderColor: theme.before,
                                pointRadius: 2.5,
                                pointHoverRadius: 5,
                                pointHitRadius: 12,
                                tension: 0.3,
                                spanGaps: false,
                                borderWidth: 2,
                            },
                            {
                                label: 'Pain after',
                                data: afterData,
                                borderColor: theme.after,
                                backgroundColor: theme.afterSoft,
                                pointBackgroundColor: theme.after,
                                pointBorderColor: theme.after,
                                pointHoverBackgroundColor: theme.after,
                                pointHoverBorderColor: theme.after,
                                pointRadius: 2.5,
                                pointHoverRadius: 5,
                                pointHitRadius: 12,
                                tension: 0.3,
                                spanGaps: false,
                                borderWidth: 2,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        scales: {
                            y: {
                                beginAtZero: true,
                                max: 10,
                                ticks: {
                                    stepSize: 1,
                                    padding: 8,
                                    color: theme.tickSoft,
                                    font: { size: 11, weight: '500' },
                                },
                                grid: { color: theme.grid, lineWidth: 1, drawTicks: false },
                                border: { display: false },
                            },
                            x: {
                                grid: { display: false },
                                border: { display: false },
                                ticks: {
                                    maxRotation: 0,
                                    autoSkip: true,
                                    maxTicksLimit: 8,
                                    color: theme.tick,
                                    font: { size: 11, weight: '600' },
                                    padding: 6,
                                },
                            },
                        },
                        plugins: {
                            legend: {
                                display: true,
                                position: 'bottom',
                                align: 'start',
                                labels: {
                                    boxWidth: 8,
                                    boxHeight: 8,
                                    padding: 18,
                                    usePointStyle: true,
                                    pointStyle: 'circle',
                                    color: theme.textMuted,
                                    font: { size: 12, weight: '500' },
                                },
                            },
                            tooltip: {
                                enabled: true,
                                position: 'nearest',
                                caretPadding: 8,
                                padding: { top: 10, right: 12, bottom: 10, left: 12 },
                                cornerRadius: 8,
                                displayColors: true,
                                usePointStyle: true,
                                boxWidth: 8,
                                boxHeight: 8,
                                boxPadding: 4,
                                backgroundColor: theme.tooltipBg,
                                titleColor: theme.tooltipText,
                                bodyColor: theme.textMuted,
                                borderColor: theme.tooltipBorder,
                                borderWidth: 1,
                                titleFont: { size: 12, weight: '600' },
                                bodyFont: { size: 12, weight: '500' },
                                callbacks: {
                                    title: function (items) {
                                        if (!items || !items.length) { return ''; }
                                        var pt = points[items[0].dataIndex];
                                        return pt ? (pt.label || items[0].label) : (items[0].label || '');
                                    },
                                    afterBody: function (items) {
                                        if (!items || !items.length) { return; }
                                        var pt = points[items[0].dataIndex];
                                        if (pt && pt.progression) { return 'Progression: ' + pt.progression; }
                                    },
                                },
                            },
                        },
                    },
                });
            }

            function observeCdPainChart() {
                var canvas = document.getElementById('cd-pain-chart-canvas');
                if (! canvas) {
                    return;
                }

                if (! ('IntersectionObserver' in window)) {
                    scheduleBuild();

                    return;
                }

                var observer = new IntersectionObserver(function (entries) {
                    if (! entries.some(function (entry) { return entry.isIntersecting; })) {
                        return;
                    }

                    observer.disconnect();
                    scheduleBuild();
                }, { rootMargin: '120px 0px' });

                observer.observe(canvas);
            }

            observeCdPainChart();
        })();
        </script>
        @endscript

    </div>
</x-filament::page>
