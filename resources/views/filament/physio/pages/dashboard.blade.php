<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/dashboard.css') }}" rel="stylesheet">
    <div class="dashboard-container">
        <div class="dashboard-header">
            <h1 class="dashboard-title">
                Welcome back, Dr.
            </h1>
            <p class="dashboard-subtitle">
                Ready to help your patients today?
            </p>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <p class="stat-title">Today's Appointments</p>
                <p class="stat-number">4</p>
                <p class="stat-sub">Scheduled sessions</p>
            </div>
            <div class="stat-card">
                <p class="stat-title">Upcoming Sessions</p>
                <p class="stat-number">4</p>
                <p class="stat-sub">This week</p>
            </div>
            <div class="stat-card">
                <p class="stat-title">Active Patients</p>
                <p class="stat-number">{{ $this->activePatientCount }}</p>
                <p class="stat-sub">Under your care</p>
            </div>
        </div>

        <div class="quick-actions">
            <h2 class="section-title">
                Quick Actions
            </h2>
            <div class="actions-grid">
                <a href="{{ \App\Filament\Physio\Pages\PatientsList::getUrl(panel: 'physio') }}" class="action-btn primary">
                    Add Patient
                </a>
                <a href="{{ \App\Filament\Physio\Pages\Notifications::getUrl(panel: 'physio') }}" class="action-btn success">
                    Notifications
                </a>
                <a href="{{ \App\Filament\Physio\Pages\Appointments::getUrl(panel: 'physio') }}" class="action-btn primary">
                    Schedule Appointment
                </a>
            </div>
        </div>

        <div class="dashboard-bottom">
            <div class="schedule-card">
                <h2 class="section-title">Today's Schedule</h2>
                <div class="schedule-item">
                    <span class="time">09:00</span>
                    <span class="patient">John Anderson</span>
                    <span class="status scheduled">Scheduled</span>
                </div>
                <div class="schedule-item">
                    <span class="time">11:30</span>
                    <span class="patient">Sarah Ahmed</span>
                    <span class="status scheduled">Scheduled</span>
                </div>
                <div class="schedule-item">
                    <span class="time">14:00</span>
                    <span class="patient">Michael Brown</span>
                    <span class="status scheduled">Scheduled</span>
                </div>
            </div>
            <div class="patients-card">
                <h2 class="section-title">Recent Patients</h2>
                @forelse ($this->recentPatients as $patient)
                    <div class="patient-item" wire:key="dashboard-recent-patient-{{ $patient->id }}">
                        <span class="avatar">{{ strtoupper($patient->initials()) }}</span>
                        <span class="name">{{ $patient->fullName() }}</span>
                        <a
                            href="{{ \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(['patient_id' => \App\Core\Support\EncryptedId::encode((int) $patient->id)], panel: 'physio') }}"
                            class="view-btn"
                        >View details</a>
                    </div>
                @empty
                    <p class="patients-card-empty">
                        No patients yet.
                        <a href="{{ \App\Filament\Physio\Pages\PatientsList::getUrl(panel: 'physio') }}">Add a patient</a>
                    </p>
                @endforelse
            </div>
        </div>
    </div>
</x-filament::page>
