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
        $showCaseReport = ! $isActive && $injury->hasReport();
        $sessionPaymentPaidByDate = $this->sessionPaymentPaidByDate;
    @endphp

    <div
        class="cd-page"
        x-data="{
            exercisesModalOpen: false,
            viewingSessionId: null,
            openExercisesModal(sessionId) {
                this.viewingSessionId = Number(sessionId);
                this.exercisesModalOpen = true;
            },
            closeExercisesModal() {
                this.exercisesModalOpen = false;
                this.viewingSessionId = null;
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
                <span class="pt-treatment-summary__value">{{ $sessions->count() }}</span>
                <span class="pt-treatment-summary__label">{{ \Illuminate\Support\Str::plural('Session', $sessions->count()) }} recorded</span>
            </div>
            <div>
                <span class="pt-treatment-summary__value pt-treatment-summary__value--date">{{ $latestSession?->session_date?->format('M j, Y') ?? 'No sessions yet' }}</span>
                <span class="pt-treatment-summary__label">Latest session</span>
            </div>
        </section>

        @if ($showCaseReport)
            <div class="cd-report-banner">
                <div class="cd-report-banner-text">
                    <p class="cd-report-banner-title">Case report available</p>
                    <p class="cd-report-banner-sub">Full summary of this episode for doctor referral</p>
                </div>
                <div class="cd-report-banner-actions">
                    <a
                        href="{{ route('filament.patient.report.case.view', \App\Core\Support\EncryptedId::encode((int) $injury->id)) }}"
                        target="_blank" rel="noopener noreferrer"
                        class="tm-btn tm-btn--ghost"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                        </svg>
                        View report
                    </a>
                    <a
                        href="{{ route('filament.patient.exports.case', \App\Core\Support\EncryptedId::encode((int) $injury->id)) }}"
                        class="tm-btn tm-btn--primary"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/>
                        </svg>
                        Download PDF
                    </a>
                </div>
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
                <span class="pt-section-hint">Newest first</span>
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
                                @endphp
                                <tr wire:key="session-row-{{ $session->id }}">
                                    <td><span class="cd-session-number">Session {{ $sessions->count() - $loop->index }}</span>{{ $session->session_date?->format('M d, Y') ?? '—' }}</td>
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
                        @endphp
                        <article class="cd-session-card" wire:key="session-card-{{ $session->id }}">
                            <div class="cd-session-card__head">
                                <div>
                                    <span class="cd-session-card__label">Session {{ $sessions->count() - $loop->index }}{{ $loop->first ? ' · Latest' : '' }}</span>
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
                <p class="cd-sessions-empty">No sessions recorded yet.</p>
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
                @forelse ($sessions as $session)
                    <div
                        wire:key="session-exercises-panel-{{ $session->id }}"
                        x-show="viewingSessionId === {{ (int) $session->id }}"
                        x-cloak
                        class="cd-session-exercises-panel"
                    >
                        <p class="cd-session-exercises-date">
                            {{ $session->session_date?->format('M d, Y') ?? 'Session' }}
                        </p>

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
                            <p class="cd-session-exercises-empty">No exercises recorded for this session.</p>
                        @endforelse
                    </div>
                @empty
                    <p class="cd-session-exercises-empty">No sessions recorded yet.</p>
                @endforelse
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

    </div>
</x-filament::page>
