@php
    $patient = $this->patient;
@endphp
<x-filament::page>
    @include('filament.physio.patients._responsive-utils')
    @push('styles')
        <link
            href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/patients.css')) }}"
            rel="stylesheet"
        >
        <link
            href="{{ asset('css/filament/Physio/Patient/patientCase.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCase.css')) }}"
            rel="stylesheet"
        >
        <link
            href="{{ asset('css/filament/Physio/Patient/patientDetails.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientDetails.css')) }}"
            rel="stylesheet"
        >
        <link
            href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}"
            rel="stylesheet"
        >
    @endpush


    <div
        class="patients-page page-container pp-page p-4! md:px-8! md:py-6!"
        x-data="{
            createCaseModalOpen: false,
            createCaseSubmitting: false,
            editCaseModalOpen: false,
            editCaseSubmitting: false,
            deletePatientModalOpen: false,
            unlinkBlockedModalOpen: @entangle('showUnlinkBlockedModal'),
            deletePatientSubmitting: false,
            deletePatientConfirmText: '',
            exportModalOpen: false,
            bookingModalOpen: false,
            bookingSubmitting: false,
            infoOpen: true,
            recordsOpen: true,
            casesOpen: true,
            init() {
                const prefs = window.theralinkPhysioUiPrefs;
                if (! prefs) {
                    return;
                }

                this.infoOpen = prefs.getBool(prefs.KEYS.infoOpen, true);
                this.recordsOpen = prefs.getBool(prefs.KEYS.recordsOpen, true);
                this.casesOpen = prefs.getBool(prefs.KEYS.casesOpen, true);

                this.$watch('infoOpen', (value) => prefs.setBool(prefs.KEYS.infoOpen, value));
                this.$watch('recordsOpen', (value) => prefs.setBool(prefs.KEYS.recordsOpen, value));
                this.$watch('casesOpen', (value) => prefs.setBool(prefs.KEYS.casesOpen, value));
            },
            scrollToCases() {
                this.casesOpen = true;
                this.$nextTick(() => {
                    document.getElementById('section-cases')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            },
            openBookingModal() {
                if (this.bookingSubmitting) return;
                $wire.openBookingPanel().then(() => {
                    this.bookingModalOpen = true;
                });
            },
            openExportModal() {
                this.exportModalOpen = true;
                this.$dispatch('reset-export-modal');
            },
            closeExportModal() {
                this.exportModalOpen = false;
                this.$dispatch('close-export-modal');
            },
            openDeletePatientModal() {
                if (this.deletePatientSubmitting) return;
                this.deletePatientConfirmText = '';
                $wire.prepareDeletePatientModal().then(() => {
                    if ($wire.showUnlinkBlockedModal) {
                        this.unlinkBlockedModalOpen = true;
                        return;
                    }
                    this.deletePatientModalOpen = true;
                });
            },
            closeDeletePatientModal() {
                if (this.deletePatientSubmitting) return;
                this.deletePatientModalOpen = false;
                this.deletePatientConfirmText = '';
            },
            async confirmDeletePatient() {
                if (this.deletePatientSubmitting || this.deletePatientConfirmText !== 'DELETE') return;
                this.deletePatientSubmitting = true;
                try {
                    await $wire.deletePatient(this.deletePatientConfirmText);
                } finally {
                    this.deletePatientSubmitting = false;
                }
            },
        }"
        x-on:close-create-case-modal.window="createCaseModalOpen = false; createCaseSubmitting = false"
        x-on:close-edit-case-modal.window="editCaseModalOpen = false; editCaseSubmitting = false"
        x-on:close-export-modal.window="exportModalOpen = false"
        x-on:close-booking-modal.window="bookingModalOpen = false; bookingSubmitting = false"
        x-init="if (window.location.hash === '#section-cases') { scrollToCases(); }"
        x-effect="document.body.style.overflow = (createCaseModalOpen || editCaseModalOpen || deletePatientModalOpen || unlinkBlockedModalOpen || exportModalOpen || bookingModalOpen) ? 'hidden' : ''"
    >
        @if ($patient)
            @php
                $cases = $this->cases;
                $genderFull = match ($patient->user?->gender) {
                    'male' => 'Male',
                    'female' => 'Female',
                    default => null,
                };
                $ageDisplay = $patient->user?->date_of_birth === null || $patient->age <= 0 ? null : (string) $patient->age;

                $nextAppointment = $patient->appointments()
                    ->where('status', '!=', \App\Domains\Appointments\Enums\AppointmentStatus::Cancelled->value)
                    ->whereDate('date', '>=', now()->toDateString())
                    ->orderBy('date')
                    ->orderBy('time')
                    ->first();

                $medicalCount = $patient->medicalHistory()->count();
                $surgicalCount = $patient->surgicalHistory()->count();
                $rehabCount = $patient->previousRehabilation()->count();
                $documentsCount = $patient->documents()->count();
                $medicalFolderCount = $medicalCount + $rehabCount + $surgicalCount + $documentsCount;
                $ageYrs = $patient->user?->date_of_birth && $patient->age > 0 ? $patient->age.' yrs' : null;

                $medicalHistoryUrl = \App\Filament\Physio\Patients\Pages\PatientMedicalHistory::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $subjectiveInfoUrl = \App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $appointmentsUrl = \App\Filament\Physio\Pages\Appointments::getUrl(panel: 'physio');
                $activeCasesCount = $cases->where('status', 'active')->count();
                $totalCasesCount  = $cases->count();
                $nextApptTime = $nextAppointment?->time ? \Illuminate\Support\Carbon::parse($nextAppointment->time)->format('g:i A') : null;
            @endphp

            <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

            {{-- header row --}}
            <div class="pp-header">
                <div class="pp-header-identity">
                    <div class="pp-avatar" aria-hidden="true">{{ strtoupper($patient->initials()) }}</div>
                    <h1 class="pp-header-name">{{ $patient->fullName() }}</h1>
                </div>
                <div class="pp-header-actions">
                    <button type="button" class="pp-btn-secondary" x-on:click="openBookingModal()">
                        <x-physio.icon name="calendar-event" class="pp-icon pp-icon--sm" aria-hidden="true" /> Schedule
                    </button>
                    {{-- ⋯ overflow menu --}}
                    <div class="pp-overflow-menu" x-data="{ open: false }" x-on:keydown.escape.window="open = false">
                        <button
                            type="button"
                            class="pp-overflow-btn"
                            x-on:click="open = !open"
                            aria-label="More actions"
                            :aria-expanded="open"
                        >
                            <x-physio.icon name="dots-vertical" class="pp-icon pp-icon--md" aria-hidden="true" />
                        </button>
                        <div
                            class="pp-dropdown"
                            x-show="open"
                            x-cloak
                            x-on:click.outside="open = false"
                            x-transition:enter="transition ease-out duration-100"
                            x-transition:enter-start="opacity-0 scale-95"
                            x-transition:enter-end="opacity-100 scale-100"
                        >
                            <button type="button" class="pp-dropdown-item" x-on:click="open = false; openExportModal()">
                                <x-physio.icon name="download" class="pp-icon pp-icon--sm" aria-hidden="true" /> Export record
                            </button>
                            @if ($this->canResendPortalActivation)
                            <button type="button" class="pp-dropdown-item" x-on:click="open = false; $wire.resendActivationLinkFromMenu()">
                                <x-physio.icon name="send" class="pp-icon pp-icon--sm" aria-hidden="true" /> Resend activation link
                            </button>
                            @endif
                            <hr class="pp-dropdown-sep">
                            <button type="button" class="pp-dropdown-item pp-dropdown-item--danger" x-on:click="open = false; openDeletePatientModal()">
                                <x-physio.icon name="unlink" class="pp-icon pp-icon--sm" aria-hidden="true" /> Remove from list
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            @include('filament.physio.patients.partials.patient-info-summary', [
                'patient' => $patient,
                'ageYrs' => $ageYrs,
                'genderFull' => $genderFull,
                'nextAppointment' => $nextAppointment,
                'nextApptTime' => $nextApptTime,
                'activeCasesCount' => $activeCasesCount,
                'totalCasesCount' => $totalCasesCount,
                'infoActionsMode' => 'interactive',
            ])

            {{-- Patient records (collapsible) --}}
            <div id="section-patient-records" class="pp-card pp-card--records">
                <div class="pp-card-head pp-card-head--records">
                    <button
                        type="button"
                        class="pp-info-toggle"
                        x-on:click="recordsOpen = !recordsOpen"
                        :aria-expanded="recordsOpen.toString()"
                        aria-controls="pp-patient-records-body"
                    >
                        <div class="pp-info-toggle__titles">
                            <p class="pp-section-label" id="pp-patient-records-heading">Patient records</p>
                            <p class="pp-section-sub" x-text="recordsOpen ? 'Open a folder to view and manage records.' : 'Tap to expand folders'"></p>
                        </div>
                        <span class="pp-info-chevron pp-info-chevron--open" :class="{ 'pp-info-chevron--open': recordsOpen }" aria-hidden="true">
                            <x-physio.icon name="chevron-down" class="pp-icon pp-icon--sm" />
                        </span>
                    </button>
                </div>

                @php
                    $recordFolders = [
                        [
                            'href' => $medicalHistoryUrl,
                            'variant' => 'medical',
                            'icon' => 'heart-monitor',
                            'title' => 'Medical History',
                            'count' => $medicalFolderCount > 0
                                ? $medicalFolderCount.' '.($medicalFolderCount === 1 ? 'record' : 'records')
                                : 'Not filled',
                            'filled' => $medicalFolderCount > 0,
                            'desc' => 'Conditions, rehab, surgery, files',
                        ],
                        [
                            'href' => $subjectiveInfoUrl,
                            'variant' => 'subjective',
                            'icon' => 'file-text',
                            'title' => 'Subjective Info',
                            'count' => 'Intake forms',
                            'filled' => true,
                            'desc' => 'Overview, clinical, insurance',
                        ],
                    ];
                @endphp

                <div
                    id="pp-patient-records-body"
                    class="pp-info-collapse pp-info-collapse--open"
                    :class="{ 'pp-info-collapse--open': recordsOpen }"
                    x-bind:inert="!recordsOpen"
                    role="region"
                    aria-labelledby="pp-patient-records-heading"
                >
                    <div class="pp-info-collapse__inner">
                        <div class="pp-folder-grid" role="list">
                            @foreach ($recordFolders as $folder)
                                <a
                                    href="{{ $folder['href'] }}"
                                    class="pp-folder pp-folder--{{ $folder['variant'] }}"
                                    role="listitem"
                                    wire:key="patient-record-folder-{{ $folder['variant'] }}"
                                >
                                    <span class="pp-folder-visual" aria-hidden="true">
                                        <span class="pp-folder-visual__tab"></span>
                                        <span class="pp-folder-visual__body">
                                            <x-physio.icon
                                                :name="$folder['icon']"
                                                class="pp-folder-visual__glyph"
                                            />
                                        </span>
                                    </span>
                                    <span class="pp-folder-meta">
                                        <span class="pp-folder-title">{{ $folder['title'] }}</span>
                                        <span @class([
                                            'pp-folder-count',
                                            'pp-folder-count--filled' => $folder['filled'],
                                            'pp-folder-count--empty' => ! $folder['filled'],
                                        ])>{{ $folder['count'] }}</span>
                                        <span class="pp-folder-desc">{{ $folder['desc'] }}</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            {{-- Cases (collapsible) --}}
            <div id="section-cases" class="pp-card pp-card--cases" style="margin-bottom:16px;">
                <div class="pp-card-head pp-card-head--cases">
                    <button
                        type="button"
                        class="pp-info-toggle"
                        x-on:click="casesOpen = !casesOpen"
                        :aria-expanded="casesOpen.toString()"
                        aria-controls="pp-cases-body"
                    >
                        <div class="pp-info-toggle__titles">
                            <p class="pp-section-label" id="pp-cases-heading">Cases</p>
                            <p class="pp-section-sub" x-text="casesOpen ? 'Injury and rehabilitation episodes for this patient.' : 'Tap to expand cases'"></p>
                        </div>
                        <span class="pp-info-chevron pp-info-chevron--open" :class="{ 'pp-info-chevron--open': casesOpen }" aria-hidden="true">
                            <x-physio.icon name="chevron-down" class="pp-icon pp-icon--sm" />
                        </span>
                    </button>
                    <button type="button" class="pp-btn-primary" x-on:click="casesOpen = true; createCaseModalOpen = true; createCaseSubmitting = false; $wire.resetCreateCaseForm()">
                        <x-physio.icon name="plus" class="pp-icon pp-icon--sm" aria-hidden="true" /> New case
                    </button>
                </div>
                <div
                    id="pp-cases-body"
                    class="pp-info-collapse pp-info-collapse--open"
                    :class="{ 'pp-info-collapse--open': casesOpen }"
                    x-bind:inert="!casesOpen"
                    role="region"
                    aria-labelledby="pp-cases-heading"
                >
                    <div class="pp-info-collapse__inner">
                        <div class="cl-card" style="border:none;box-shadow:none;padding:0;">
                            @include('filament.physio.patients.partials.cases-list-section')
                        </div>
                    </div>
                </div>
            </div>


        @endif

        @include('filament.physio.patients.partials.create-case-modal')
        @include('filament.physio.patients.partials.edit-case-modal')
        @include('filament.physio.patients.partials.delete-patient-confirm-modal')
        @include('filament.physio.patients.partials.unlink-blocked-modal')

        @include('filament.physio.patients.partials.export-modal', [
            'modalTitle' => 'Export patient record',
            'modalSubtitle' => $patient ? $patient->fullName().' · File No '.$patient->file_no : null,
            'showScopeToggle' => true,
            'exportRoute' => 'filament.physio.exports.patient-record',
            'encryptedPatientId' => $encryptedPatientId,
            'encryptedCaseId' => null,
        ])

        @if ($patient)
            @include('filament.physio.patients.partials.booking-appointment-form-modal')
        @endif
    </div>
</x-filament::page>
