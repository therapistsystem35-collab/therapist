<x-filament::page>
    <div class="physio-dashboard">
        <header class="physio-dashboard__header">
            <h1 class="physio-dashboard__title">{{ $this->greeting }}</h1>
            <p class="physio-dashboard__subtitle">Ready to help your patients today?</p>
        </header>

        <section aria-labelledby="physio-dashboard-stats-heading">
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

        <div class="physio-dashboard__mid">
            <section class="physio-section-card physio-dashboard__follow-ups" aria-labelledby="physio-dashboard-follow-ups-heading">
                <div class="physio-section-card__head">
                    <h2 id="physio-dashboard-follow-ups-heading" class="physio-section-card__title">Pending follow-ups</h2>
                    <p class="physio-section-card__subtitle">Open cases without a session in more than 30 days.</p>
                </div>

                @forelse ($this->pendingFollowUpsPreview as $followUp)
                    <div class="physio-dashboard__follow-up-item" wire:key="dashboard-follow-up-{{ $followUp->caseId }}">
                        <span class="physio-dashboard__patient-avatar">{{ strtoupper($followUp->patientInitials) }}</span>
                        <span class="physio-dashboard__follow-up-content">
                            <span class="physio-dashboard__follow-up-patient">{{ $followUp->patientName }}</span>
                            <span class="physio-dashboard__follow-up-case">
                                {{ $followUp->caseTitle !== '' ? $followUp->caseTitle : 'Untitled case' }}
                            </span>
                        </span>
                        <span class="physio-dashboard__follow-up-recency">
                            @if ($followUp->lastSessionDate === null)
                                <strong>Never</strong>
                                <span>No sessions recorded</span>
                            @else
                                <strong>{{ $followUp->daysSinceLastSession }} days ago</strong>
                                <span>Last session {{ $followUp->lastSessionDate->format('M j, Y') }}</span>
                            @endif
                        </span>
                        <a
                            href="{{ \App\Filament\Physio\Patients\Pages\PatientCaseDetail::getUrl([
                                'patient_id' => \App\Core\Support\EncryptedId::encode($followUp->patientId),
                                'case_id' => \App\Core\Support\EncryptedId::encode($followUp->caseId),
                            ], panel: 'physio') }}"
                            class="physio-dashboard__patient-link"
                        >View case</a>
                    </div>
                @empty
                    <div class="physio-dashboard__empty">
                        <span class="physio-dashboard__empty-icon" aria-hidden="true">
                            <x-ui.icon name="check-circle" class="size-8" />
                        </span>
                        <p class="physio-dashboard__empty-title">No pending follow-ups</p>
                        <p class="physio-dashboard__empty-copy">Every open case has a recent session.</p>
                    </div>
                @endforelse
            </section>

            <section class="physio-section-card physio-dashboard__actions" aria-labelledby="physio-dashboard-quick-heading">
                <div class="physio-section-card__head">
                    <h2 id="physio-dashboard-quick-heading" class="physio-section-card__title">Quick actions</h2>
                    <p class="physio-section-card__subtitle">Jump to common tasks.</p>
                </div>
                <div class="physio-dashboard__quick-grid">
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
                </div>
            </section>
        </div>

        <div class="physio-dashboard__lower">
            <section class="physio-section-card" aria-labelledby="physio-dashboard-schedule-heading">
                <div class="physio-section-card__head">
                    <h2 id="physio-dashboard-schedule-heading" class="physio-section-card__title">Today's schedule</h2>
                    <p class="physio-section-card__subtitle">Upcoming appointments for today.</p>
                </div>

                @forelse ($this->todaySchedulePreview as $appointment)
                    <div class="physio-dashboard__schedule-item" wire:key="dashboard-schedule-{{ $appointment->id }}">
                        <span class="physio-dashboard__schedule-time">{{ substr((string) $appointment->time, 0, 5) }}</span>
                        <span class="physio-dashboard__schedule-patient">{{ $appointment->patient?->fullName() ?? '—' }}</span>
                        <span class="physio-dashboard__badge physio-dashboard__badge--{{ $appointment->status->value }}">
                            {{ $appointment->type->label() }} · {{ $appointment->status->label() }}
                        </span>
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

                @if ($this->todayScheduleHasMore)
                    <div class="physio-dashboard__panel-footer">
                        <a
                            href="{{ \App\Filament\Physio\Pages\Appointments::getUrl(panel: 'physio') }}"
                            class="physio-dashboard__view-all"
                        >
                            <span>View all schedule</span>
                            <x-ui.icon name="chevron-right" class="physio-dashboard__view-all-icon" />
                        </a>
                    </div>
                @endif
            </section>

            <section class="physio-section-card" aria-labelledby="physio-dashboard-patients-heading">
                <div class="physio-section-card__head">
                    <h2 id="physio-dashboard-patients-heading" class="physio-section-card__title">Recent patients</h2>
                    <p class="physio-section-card__subtitle">Patients you've seen recently.</p>
                </div>

                @forelse ($this->recentPatients as $patient)
                    <div class="physio-dashboard__patient-item" wire:key="dashboard-recent-patient-{{ $patient->id }}">
                        <span class="physio-dashboard__patient-avatar">{{ strtoupper($patient->initials()) }}</span>
                        <span class="physio-dashboard__patient-name">{{ $patient->fullName() }}</span>
                        <a
                            href="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(['patient_id' => \App\Core\Support\EncryptedId::encode((int) $patient->id)], panel: 'physio') }}"
                            class="physio-dashboard__patient-link"
                        >View details</a>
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

                @if ($this->recentPatientsHasMore)
                    <div class="physio-dashboard__panel-footer">
                        <a
                            href="{{ \App\Filament\Physio\Pages\PatientsList::getUrl(panel: 'physio') }}"
                            class="physio-dashboard__view-all"
                        >
                            <span>View all patients</span>
                            <x-ui.icon name="chevron-right" class="physio-dashboard__view-all-icon" />
                        </a>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-filament::page>
