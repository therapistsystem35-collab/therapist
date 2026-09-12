<x-filament::page>
    <div class="physio-dashboard">
        <header class="physio-dashboard__hero">
            <div class="physio-dashboard__hero-copy">
                <h1 class="physio-dashboard__title">{{ $this->greeting }}</h1>
                <p class="physio-dashboard__subtitle">Ready to help your patients today?</p>
            </div>
        </header>

        <div class="physio-dashboard__workspace physio-dashboard__mid">
            <div class="physio-dashboard__main">
                <section class="physio-section-card physio-dashboard__panel physio-dashboard__schedule" aria-labelledby="physio-dashboard-schedule-heading">
                    <div class="physio-dashboard__panel-head">
                        <div class="physio-section-card__head">
                            <h2 id="physio-dashboard-schedule-heading" class="physio-section-card__title">Today's schedule</h2>
                            <p class="physio-section-card__subtitle">Appointments for today.</p>
                        </div>
                        @if ($this->todayScheduleHasMore)
                            <a
                                href="{{ \App\Filament\Physio\Pages\Appointments::getUrl(panel: 'physio') }}"
                                class="physio-dashboard__panel-link"
                            >
                                View all
                                <x-ui.icon name="chevron-right" class="physio-dashboard__panel-link-icon" />
                            </a>
                        @endif
                    </div>

                    <div class="physio-dashboard__panel-body">
                        @if ($nextAppointment = $this->nextTodayAppointment)
                            @php
                                $nextPatientName = \App\Domains\Patients\Presenters\PatientPresenter::fullName($nextAppointment->patient);
                                $nextDisplayName = $nextPatientName !== '' ? $nextPatientName : ($nextAppointment->guest_patient_name ?? 'Guest patient');
                            @endphp
                            <div class="physio-dashboard__next">
                                <span class="physio-dashboard__next-label">Next appointment today</span>
                                <strong>{{ \App\Domains\Appointments\Support\TherapistTimezone::formatClock24($nextAppointment) }} · {{ $nextDisplayName }}</strong>
                            </div>
                        @elseif ($this->todaySchedule->isNotEmpty())
                            <p class="physio-dashboard__next-note">No upcoming appointments left today.</p>
                        @endif

                        @forelse ($this->todaySchedulePreview as $appointment)
                            @php
                                $aptPatientName = \App\Domains\Patients\Presenters\PatientPresenter::fullName($appointment->patient);
                                $aptDisplayName = $aptPatientName !== '' ? $aptPatientName : '—';
                            @endphp
                            <div class="physio-dashboard__schedule-item" wire:key="dashboard-schedule-{{ $appointment->id }}">
                                <span class="physio-dashboard__schedule-time">{{ \App\Domains\Appointments\Support\TherapistTimezone::formatClock24($appointment) }}</span>
                                <div class="physio-dashboard__schedule-body">
                                    <span class="physio-dashboard__schedule-patient" title="{{ $aptDisplayName }}">
                                        {{ $aptDisplayName }}
                                    </span>
                                    <span class="physio-dashboard__badge physio-dashboard__badge--{{ $appointment->status->value }}">
                                        {{ $appointment->type->label() }} · {{ $appointment->status->label() }}
                                    </span>
                                </div>
                            </div>
                        @empty
                            <div class="physio-dashboard__empty">
                                <span class="physio-dashboard__empty-icon" aria-hidden="true">
                                    <x-ui.icon name="calendar-days" class="size-8" />
                                </span>
                                <p class="physio-dashboard__empty-title">No appointments today</p>
                                <p class="physio-dashboard__empty-copy">Your schedule is clear for today.</p>
                            </div>
                        @endforelse
                    </div>
                </section>

                <section class="physio-section-card physio-dashboard__panel physio-dashboard__follow-ups" aria-labelledby="physio-dashboard-follow-ups-heading">
                    <div class="physio-section-card__head">
                        <h2 id="physio-dashboard-follow-ups-heading" class="physio-section-card__title">Pending follow-ups</h2>
                        <p class="physio-section-card__subtitle">Open cases without a session in more than 30 days.</p>
                    </div>

                    <div class="physio-dashboard__panel-body">
                        @forelse ($this->pendingFollowUpsPreview as $followUp)
                            @php
                                $caseTitle = $followUp->caseTitle !== '' ? $followUp->caseTitle : 'Untitled case';
                            @endphp
                            <article class="physio-dashboard__follow-up-item" wire:key="dashboard-follow-up-{{ $followUp->caseId }}">
                                <div class="physio-dashboard__follow-up-main">
                                    <span class="physio-dashboard__patient-avatar" aria-hidden="true">{{ strtoupper($followUp->patientInitials) }}</span>
                                    <div class="physio-dashboard__follow-up-content">
                                        <span class="physio-dashboard__follow-up-patient" title="{{ $followUp->patientName }}">{{ $followUp->patientName }}</span>
                                        <span class="physio-dashboard__follow-up-case" title="{{ $caseTitle }}">{{ $caseTitle }}</span>
                                    </div>
                                </div>
                                <div class="physio-dashboard__follow-up-meta">
                                    @if ($followUp->lastSessionDate === null)
                                        <span class="physio-dashboard__follow-up-badge physio-dashboard__follow-up-badge--critical">
                                            <x-ui.icon name="exclamation-circle" class="size-3.5" />
                                            Never
                                        </span>
                                        <span class="physio-dashboard__follow-up-detail">No sessions recorded</span>
                                    @else
                                        <span class="physio-dashboard__follow-up-badge physio-dashboard__follow-up-badge--warning">
                                            <x-ui.icon name="clock" class="size-3.5" />
                                            {{ $followUp->daysSinceLastSession }} days ago
                                        </span>
                                        <span class="physio-dashboard__follow-up-detail">Last session {{ $followUp->lastSessionDate->format('M j, Y') }}</span>
                                    @endif
                                </div>
                                <a
                                    href="{{ \App\Filament\Physio\Patients\Pages\PatientCaseDetail::getUrl([
                                        'patient_id' => \App\Core\Support\EncryptedId::encode($followUp->patientId),
                                        'case_id' => \App\Core\Support\EncryptedId::encode($followUp->caseId),
                                    ], panel: 'physio') }}"
                                    class="physio-dashboard__patient-link"
                                >View case</a>
                            </article>
                        @empty
                            <div class="physio-dashboard__empty">
                                <span class="physio-dashboard__empty-icon" aria-hidden="true">
                                    <x-ui.icon name="check-circle" class="size-8" />
                                </span>
                                <p class="physio-dashboard__empty-title">No pending follow-ups</p>
                                <p class="physio-dashboard__empty-copy">Every open case has a recent session.</p>
                            </div>
                        @endforelse
                    </div>
                </section>
            </div>

            <section class="physio-dashboard__metrics" aria-labelledby="physio-dashboard-stats-heading">
                <h2 id="physio-dashboard-stats-heading" class="physio-dashboard__section-label">Key metrics</h2>
                <div class="physio-dashboard__stats">
                    <article class="physio-dashboard__stat">
                        <div class="physio-dashboard__stat-head">
                            <p class="physio-dashboard__stat-label">Today's appointments</p>
                            <span class="physio-dashboard__stat-icon" aria-hidden="true">
                                <x-ui.icon name="calendar-days" class="size-4" />
                            </span>
                        </div>
                        <p class="physio-dashboard__stat-value">{{ number_format($this->todayAppointmentCount) }}</p>
                        <p class="physio-dashboard__stat-meta">All statuses</p>
                    </article>

                    <article class="physio-dashboard__stat">
                        <div class="physio-dashboard__stat-head">
                            <p class="physio-dashboard__stat-label">Upcoming sessions</p>
                            <span class="physio-dashboard__stat-icon physio-dashboard__stat-icon--success" aria-hidden="true">
                                <x-ui.icon name="clock" class="size-4" />
                            </span>
                        </div>
                        <p class="physio-dashboard__stat-value">{{ number_format($this->remainingWeekCount) }}</p>
                        <p class="physio-dashboard__stat-meta">This week</p>
                    </article>

                    <article class="physio-dashboard__stat">
                        <div class="physio-dashboard__stat-head">
                            <p class="physio-dashboard__stat-label">Open cases</p>
                            <span class="physio-dashboard__stat-icon" aria-hidden="true">
                                <x-ui.icon name="users" class="size-4" />
                            </span>
                        </div>
                        <p class="physio-dashboard__stat-value">{{ number_format($this->openCaseCount) }}</p>
                        <p class="physio-dashboard__stat-meta">Under your care</p>
                    </article>
                </div>
            </section>


            <aside class="physio-dashboard__rail physio-dashboard__actions">
                <section class="physio-section-card physio-dashboard__panel physio-dashboard__quick-panel" aria-labelledby="physio-dashboard-quick-heading">
                    <div class="physio-section-card__head">
                        <h2 id="physio-dashboard-quick-heading" class="physio-section-card__title">Quick actions</h2>
                        <p class="physio-section-card__subtitle">Jump to common tasks.</p>
                    </div>

                    <nav class="physio-dashboard__quick-grid" aria-label="Quick actions">
                        <a
                            href="{{ \App\Filament\Physio\Pages\PatientsList::getUrl(panel: 'physio') }}"
                            class="physio-dashboard__quick-link physio-dashboard__quick-link--patient"
                        >
                            <span class="physio-dashboard__quick-icon" aria-hidden="true">
                                <x-ui.icon name="user-plus" />
                            </span>
                            <span class="physio-dashboard__quick-label">Add patient</span>
                            <span class="physio-dashboard__quick-chevron" aria-hidden="true">
                                <x-ui.icon name="chevron-right" />
                            </span>
                        </a>
                        <a
                            href="{{ \App\Filament\Physio\Pages\Appointments::getUrl(panel: 'physio') }}"
                            class="physio-dashboard__quick-link physio-dashboard__quick-link--schedule"
                        >
                            <span class="physio-dashboard__quick-icon" aria-hidden="true">
                                <x-ui.icon name="calendar" />
                            </span>
                            <span class="physio-dashboard__quick-label">Schedule appointment</span>
                            <span class="physio-dashboard__quick-chevron" aria-hidden="true">
                                <x-ui.icon name="chevron-right" />
                            </span>
                        </a>
                        <a
                            href="{{ \App\Filament\Physio\Pages\Notifications::getUrl(panel: 'physio') }}"
                            class="physio-dashboard__quick-link physio-dashboard__quick-link--notifications"
                        >
                            <span class="physio-dashboard__quick-icon" aria-hidden="true">
                                <x-ui.icon name="bell" />
                            </span>
                            <span class="physio-dashboard__quick-label">Notifications</span>
                            <span class="physio-dashboard__quick-chevron" aria-hidden="true">
                                <x-ui.icon name="chevron-right" />
                            </span>
                        </a>
                    </nav>
                </section>

                <section class="physio-section-card physio-dashboard__panel physio-dashboard__recent-panel" aria-labelledby="physio-dashboard-patients-heading">
                    <div class="physio-dashboard__panel-head">
                        <div class="physio-section-card__head">
                            <h2 id="physio-dashboard-patients-heading" class="physio-section-card__title">Recent patients</h2>
                            <p class="physio-section-card__subtitle">Patients you've seen recently.</p>
                        </div>
                        @if ($this->recentPatientsHasMore)
                            <a
                                href="{{ \App\Filament\Physio\Pages\PatientsList::getUrl(panel: 'physio') }}"
                                class="physio-dashboard__panel-link"
                            >
                                View all
                                <x-ui.icon name="chevron-right" class="physio-dashboard__panel-link-icon" />
                            </a>
                        @endif
                    </div>

                    <div class="physio-dashboard__panel-body">
                        @forelse ($this->recentPatients as $patient)
                            @php
                                $recentPatientName = \App\Domains\Patients\Presenters\PatientPresenter::fullName($patient);
                                $recentPatientInitials = \App\Domains\Patients\Presenters\PatientPresenter::initials($patient);
                            @endphp
                            <div class="physio-dashboard__patient-item" wire:key="dashboard-recent-patient-{{ $patient->id }}">
                                <span class="physio-dashboard__patient-avatar" aria-hidden="true">{{ $recentPatientInitials }}</span>
                                <span class="physio-dashboard__patient-name" title="{{ $recentPatientName }}">{{ $recentPatientName }}</span>
                                <a
                                    href="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(['patient_id' => \App\Core\Support\EncryptedId::encode((int) $patient->id)], panel: 'physio') }}"
                                    class="physio-dashboard__patient-link"
                                >View</a>
                            </div>
                        @empty
                            <div class="physio-dashboard__empty">
                                <span class="physio-dashboard__empty-icon" aria-hidden="true">
                                    <x-ui.icon name="users" class="size-8" />
                                </span>
                                <p class="physio-dashboard__empty-title">No patients yet</p>
                                <p class="physio-dashboard__empty-copy">
                                    <a href="{{ \App\Filament\Physio\Pages\PatientsList::getUrl(panel: 'physio') }}">Add your first patient</a>
                                    to get started.
                                </p>
                            </div>
                        @endforelse
                    </div>
                </section>
            </aside>
        </div>
    </div>
</x-filament::page>
