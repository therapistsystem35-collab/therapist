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
                            <x-heroicon-o-calendar-days class="size-4" />
                        </span>
                    </div>
                    <p class="physio-dashboard__stat-value">{{ number_format($this->todayAppointmentCount) }}</p>
                    <p class="physio-dashboard__stat-meta">All statuses</p>
                </article>

                <article class="physio-dashboard__stat">
                    <div class="physio-dashboard__stat-head">
                        <p class="physio-dashboard__stat-label">Upcoming sessions</p>
                        <span class="physio-dashboard__stat-icon physio-dashboard__stat-icon--success" aria-hidden="true">
                            <x-heroicon-o-clock class="size-4" />
                        </span>
                    </div>
                    <p class="physio-dashboard__stat-value">{{ number_format($this->remainingWeekCount) }}</p>
                    <p class="physio-dashboard__stat-meta">This week</p>
                </article>

                <article class="physio-dashboard__stat">
                    <div class="physio-dashboard__stat-head">
                        <p class="physio-dashboard__stat-label">Active patients</p>
                        <span class="physio-dashboard__stat-icon" aria-hidden="true">
                            <x-heroicon-o-users class="size-4" />
                        </span>
                    </div>
                    <p class="physio-dashboard__stat-value">{{ number_format($this->activePatientCount) }}</p>
                    <p class="physio-dashboard__stat-meta">Under your care</p>
                </article>
            </div>
        </section>

        <section class="physio-section-card" aria-labelledby="physio-dashboard-quick-heading">
            <div class="physio-section-card__head">
                <h2 id="physio-dashboard-quick-heading" class="physio-section-card__title">Quick actions</h2>
                <p class="physio-section-card__subtitle">Jump to common tasks.</p>
            </div>
            <div class="physio-dashboard__quick-grid">
                <a
                    href="{{ \App\Filament\Physio\Pages\PatientsList::getUrl(panel: 'physio') }}"
                    class="physio-dashboard__quick-link physio-dashboard__quick-link--primary"
                >
                    <span class="physio-dashboard__quick-icon" aria-hidden="true">
                        <x-heroicon-o-user-plus class="size-4" />
                    </span>
                    Add patient
                    <span class="physio-dashboard__quick-chevron" aria-hidden="true">
                        <x-heroicon-o-chevron-right class="size-4" />
                    </span>
                </a>
                <a
                    href="{{ \App\Filament\Physio\Pages\Appointments::getUrl(panel: 'physio') }}"
                    class="physio-dashboard__quick-link physio-dashboard__quick-link--secondary"
                >
                    <span class="physio-dashboard__quick-icon" aria-hidden="true">
                        <x-heroicon-o-calendar class="size-4" />
                    </span>
                    Schedule appointment
                    <span class="physio-dashboard__quick-chevron" aria-hidden="true">
                        <x-heroicon-o-chevron-right class="size-4" />
                    </span>
                </a>
                <a
                    href="{{ \App\Filament\Physio\Pages\Notifications::getUrl(panel: 'physio') }}"
                    class="physio-dashboard__quick-link physio-dashboard__quick-link--success"
                >
                    <span class="physio-dashboard__quick-icon physio-dashboard__quick-icon--success" aria-hidden="true">
                        <x-heroicon-o-bell class="size-4" />
                    </span>
                    Notifications
                    <span class="physio-dashboard__quick-chevron" aria-hidden="true">
                        <x-heroicon-o-chevron-right class="size-4" />
                    </span>
                </a>
            </div>
        </section>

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
                            <x-heroicon-o-calendar-days class="size-8" />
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
                            <x-heroicon-o-chevron-right class="physio-dashboard__view-all-icon" />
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
                            <x-heroicon-o-users class="size-8" />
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
                            <x-heroicon-o-chevron-right class="physio-dashboard__view-all-icon" />
                        </a>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-filament::page>
