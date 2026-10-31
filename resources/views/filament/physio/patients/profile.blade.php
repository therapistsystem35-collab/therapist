@php
    $patient = $this->patient;
@endphp
<x-filament::page>
    @include('filament.physio.partials.modal-draft-js')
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

    @if ($patient)
        @php
            $profilePatientId = (int) $patient->id;
        @endphp
        @script
        <script>
        (() => {
            const patientId = @js($profilePatientId);
            const caseCreateFields = @js([
                'caseForm.title',
                'caseForm.body_area',
                'caseForm.severity',
                'caseForm.injury_type',
                'caseForm.cause',
                'caseForm.injury_date',
                'caseForm.diagnose',
                'caseForm.notes',
            ]);
            const caseEditFields = @js([
                'caseForm.title',
                'caseForm.body_area',
                'caseForm.severity',
                'caseForm.injury_type',
                'caseForm.cause',
                'caseForm.injury_date',
                'caseForm.diagnose',
                'caseForm.notes',
                'caseForm.status',
                'caseForm.end_date',
                'caseForm.discharge_summary',
            ]);
            const bookingFields = @js([
                'bookingDate',
                'bookingTimeHour',
                'bookingTimeMinute',
                'bookingTimePeriod',
                'bookingDuration',
                'bookingType',
                'bookingLocationType',
                'bookingTherapistLocationId',
                'bookingNotes',
            ]);

            const syncCaseTypeaheads = (wire, dialogId) => {
                const anchor = document.getElementById(dialogId);
                const root = anchor?.closest('.tm-modal') ?? document;
                window.theralinkSyncCatalogTypeaheads(root, wire, [
                    'caseForm.title',
                    'caseForm.cause',
                    'caseForm.injury_type',
                ]);
            };

            window.physioPatientProfilePage = () => ({
                createCaseModalOpen: false,
                createCaseSubmitting: false,
                editCaseModalOpen: false,
                editCaseSubmitting: false,
                editCaseDraftTargetId: null,
                deletePatientModalOpen: false,
                unlinkBlockedModalOpen: @entangle('showUnlinkBlockedModal'),
                deletePatientSubmitting: false,
                deletePatientConfirmText: '',
                exportModalOpen: false,
                bookingModalOpen: false,
                bookingSubmitting: false,
                activationConfirmModalOpen: false,
                activationConfirmSubmitting: false,
                activationConfirmIsResend: false,
                infoOpen: !window.matchMedia('(max-width: 767px)').matches,
                casesOpen: true,
                init() {
                    Object.assign(this, window.theralinkModalDraftMixin({
                        prefix: 'newCase',
                        key: `modal-new-case:${patientId}`,
                        fields: caseCreateFields,
                        alpineShow: 'createCaseModalOpen',
                        wireResetMethod: 'resetCreateCaseForm',
                        isSubmitting: (c) => c.createCaseSubmitting,
                        onAfterRestore: (draft, component, wire) => syncCaseTypeaheads(wire, 'create-patient-case-title'),
                    }));
                    Object.assign(this, window.theralinkModalDraftMixin({
                        prefix: 'editCase',
                        key: (wire, component) => `modal-edit-case-list:${component.editCaseDraftTargetId ?? wire.editingCaseId ?? 0}`,
                        fields: caseEditFields,
                        alpineShow: 'editCaseModalOpen',
                        wireResetMethod: 'resetEditCaseForm',
                        isSubmitting: (c) => c.editCaseSubmitting,
                        onAfterRestore: (draft, component, wire) => syncCaseTypeaheads(wire, 'case-edit-title'),
                    }));
                    Object.assign(this, window.theralinkModalDraftMixin({
                        prefix: 'booking',
                        key: `modal-booking:${patientId}`,
                        fields: bookingFields,
                        alpineShow: 'bookingModalOpen',
                        wireResetMethod: 'resetBookingForm',
                        isSubmitting: (c) => c.bookingSubmitting,
                    }));

                    const prefs = window.theralinkPhysioUiPrefs;
                    if (! prefs) {
                        return;
                    }

                    this.infoOpen = prefs.getBool(prefs.KEYS.infoOpen, !window.matchMedia('(max-width: 767px)').matches);
                    this.casesOpen = prefs.getBool(prefs.KEYS.casesOpen, true);

                    this.$watch('infoOpen', (value) => prefs.setBool(prefs.KEYS.infoOpen, value));
                    this.$watch('casesOpen', (value) => prefs.setBool(prefs.KEYS.casesOpen, value));
                },
                scrollToCases() {
                    this.casesOpen = true;
                    this.$nextTick(() => {
                        document.getElementById('section-cases')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    });
                },
                openCreateCaseModal() {
                    this.createCaseSubmitting = false;
                    this.casesOpen = true;
                    this.createCaseModalOpen = true;
                    this.newCaseDraftPrepareOpen($wire, async (hasDraft) => {
                        if (! hasDraft) {
                            await $wire.resetCreateCaseForm();
                        }
                    }).then(() => {
                        this.$nextTick(() => this.$dispatch('case-severity-sync'));
                    });
                },
                openEditCaseModal(caseId) {
                    this.editCaseSubmitting = false;
                    this.editCaseDraftTargetId = Number(caseId);
                    const draftKey = `modal-edit-case-list:${caseId}`;
                    const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
                    $wire.openEditCase(caseId).then(() => {
                        this.editCaseModalOpen = true;
                        if (hasDraft) {
                            this.$nextTick(() => {
                                this.editCaseDraftRestore($wire);
                                syncCaseTypeaheads($wire, 'case-edit-title');
                                this.$dispatch('case-severity-sync');
                            });
                        } else {
                            this.$nextTick(() => this.$dispatch('case-severity-sync'));
                        }
                    });
                },
                openBookingModal() {
                    if (this.bookingSubmitting) {
                        return;
                    }

                    this.bookingModalOpen = true;
                    this.bookingDraftPrepareOpen($wire, async (hasDraft) => {
                        if (! hasDraft) {
                            await $wire.openBookingPanel();
                        }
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
                normalizedDeletePatientConfirmText() {
                    return String(this.deletePatientConfirmText ?? '').trim().toUpperCase();
                },
                async confirmDeletePatient() {
                    if (this.deletePatientSubmitting || this.normalizedDeletePatientConfirmText() !== 'DELETE') return;
                    this.deletePatientSubmitting = true;
                    try {
                        await $wire.deletePatient('DELETE');
                    } finally {
                        this.deletePatientSubmitting = false;
                    }
                },
                openActivationConfirmModal(isResend) {
                    if (this.activationConfirmSubmitting) return;
                    this.activationConfirmIsResend = isResend;
                    this.activationConfirmModalOpen = true;
                },
                closeActivationConfirmModal() {
                    if (this.activationConfirmSubmitting) return;
                    this.activationConfirmModalOpen = false;
                    this.activationConfirmIsResend = false;
                },
                async confirmSendActivationLink() {
                    if (this.activationConfirmSubmitting) return;
                    this.activationConfirmSubmitting = true;
                    try {
                        await $wire.sendActivationLink();
                    } finally {
                        this.activationConfirmSubmitting = false;
                        this.activationConfirmModalOpen = false;
                        this.activationConfirmIsResend = false;
                    }
                },
            });
        })();
        </script>
        @endscript
    @endif

    <div
        class="patients-page page-container pp-page pp-profile"
        x-data="window.physioPatientProfilePage ? physioPatientProfilePage() : {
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
            activationConfirmModalOpen: false,
            activationConfirmSubmitting: false,
            activationConfirmIsResend: false,
            infoOpen: !window.matchMedia('(max-width: 767px)').matches,
            casesOpen: true,
        }"
        x-on:close-create-case-modal.window="createCaseModalOpen = false; createCaseSubmitting = false; typeof newCaseDraftHandleSaved === 'function' && newCaseDraftHandleSaved($wire)"
        x-on:close-edit-case-modal.window="editCaseModalOpen = false; editCaseSubmitting = false; typeof editCaseDraftHandleSaved === 'function' && editCaseDraftHandleSaved($wire)"
        x-on:close-export-modal.window="exportModalOpen = false"
        x-on:close-booking-modal.window="bookingModalOpen = false; bookingSubmitting = false; typeof bookingDraftHandleSaved === 'function' && bookingDraftHandleSaved($wire)"
        x-init="if (window.location.hash === '#section-cases' && typeof scrollToCases === 'function') { scrollToCases(); }"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('patient-profile', (createCaseModalOpen || editCaseModalOpen || deletePatientModalOpen || unlinkBlockedModalOpen || exportModalOpen || bookingModalOpen || activationConfirmModalOpen))"
    >
        @if ($patient)
            @php
                $cases = $this->cases;
                $genderFull = match ($patient->user?->gender) {
                    'male' => 'Male',
                    'female' => 'Female',
                    default => null,
                };
                $patientAge = $patient?->age ?? 0;
                $ageDisplay = $patient->user?->date_of_birth === null || $patientAge <= 0 ? null : (string) $patientAge;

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
                $ageYrs = $patient->user?->date_of_birth && $patientAge > 0 ? $patientAge.' yrs' : null;

                $medicalHistoryUrl = \App\Filament\Physio\Patients\Pages\PatientMedicalHistory::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $subjectiveInfoUrl = \App\Filament\Physio\Patients\Pages\PatientSubjectiveInfo::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $appointmentsChainUrl = \App\Filament\Physio\Patients\Pages\PatientAppointmentsChain::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $activeCasesCount = $cases->where('status', 'active')->count();
                $totalCasesCount  = $cases->count();
                $nextApptTime = $nextAppointment?->time
                    ? \App\Domains\Appointments\Support\TherapistTimezone::formatTime($nextAppointment)
                    : null;
            @endphp

            <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />
    @include('filament.physio.patients.partials.mobile-record-nav')

            {{-- header row --}}
            <div class="pp-header">
                <div class="pp-header-identity">
                    <div class="pp-avatar" aria-hidden="true">{{ $patient?->user?->initials() ?? '' }}</div>
                    <div class="pp-header-titles">
                        <h1 class="pp-header-name">{{ $patient?->fullName() ?? '' }}</h1>
                        @unless ($this->remindersEnabled)
                            <span class="pp-reminders-badge">Reminders off</span>
                        @endunless
                        @if ($patient?->file_no)
                            {{-- Returning patients book online with this number (online booking spec 7.5). --}}
                            <p class="pp-file-no" x-data="{ copied: false }">
                                <span class="pp-file-no__label">File</span>
                                <span class="pp-file-no__value" dir="ltr" data-file-no>{{ $patient->file_no }}</span>
                                <button
                                    type="button"
                                    class="pp-file-no__copy"
                                    x-on:click="navigator.clipboard?.writeText(@js($patient->file_no)).then(() => { copied = true; setTimeout(() => copied = false, 1500) })"
                                    aria-label="Copy file number"
                                >
                                    <x-heroicon-o-clipboard-document class="pp-file-no__icon" aria-hidden="true" x-show="! copied" />
                                    <x-heroicon-o-check class="pp-file-no__icon" aria-hidden="true" x-show="copied" x-cloak />
                                    <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                                </button>
                            </p>
                        @endif
                    </div>
                </div>
                <div class="pp-header-actions">
                    <a href="#section-cases" x-on:click.prevent="scrollToCases()" class="patient-mobile-action pp-btn-secondary">Cases</a>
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
                            <a href="{{ $appointmentsChainUrl }}" wire:navigate class="pp-dropdown-item" x-on:click="open = false">
                                <x-physio.icon name="calendar-event" class="pp-icon pp-icon--sm" aria-hidden="true" /> Appointment chain
                            </a>
                            <button type="button" class="pp-dropdown-item pp-global-docs-only" x-on:click="open = false; $dispatch('open-global-documents')">
                                <x-physio.icon name="folder" class="pp-icon pp-icon--sm" aria-hidden="true" /> Global documents
                            </button>
                            <button type="button" class="pp-dropdown-item" x-on:click="open = false; openExportModal()">
                                <x-physio.icon name="download" class="pp-icon pp-icon--sm" aria-hidden="true" /> Export record
                            </button>
                            @if ($this->remindersEnabled)
                                <button type="button" class="pp-dropdown-item" x-on:click="open = false; $dispatch('open-reminders-confirm', { enabled: false })">
                                    <x-physio.icon name="bell-slash" class="pp-icon pp-icon--sm" aria-hidden="true" /> Turn off appointment reminders
                                </button>
                            @elseif ($this->remindersLockedBy !== null)
                                <div class="pp-dropdown-item pp-dropdown-item--disabled" aria-disabled="true">
                                    <x-physio.icon name="bell-slash" class="pp-icon pp-icon--sm" aria-hidden="true" /> Turned off by {{ $this->remindersLockedBy }}
                                </div>
                            @else
                                <button type="button" class="pp-dropdown-item" x-on:click="open = false; $dispatch('open-reminders-confirm', { enabled: true })">
                                    <x-physio.icon name="bell" class="pp-icon pp-icon--sm" aria-hidden="true" /> Turn on appointment reminders
                                </button>
                            @endif
                            @if ($this->canSendPortalActivation)
                            <button type="button" class="pp-dropdown-item" x-on:click="open = false; openActivationConfirmModal(false)">
                                <x-physio.icon name="send" class="pp-icon pp-icon--sm" aria-hidden="true" /> Send activation link
                            </button>
                            @elseif ($this->canResendPortalActivation)
                            <button type="button" class="pp-dropdown-item" x-on:click="open = false; openActivationConfirmModal(true)">
                                <x-physio.icon name="send" class="pp-icon pp-icon--sm" aria-hidden="true" /> Resend activation link
                            </button>
                            @endif
                            @if ($this->canRemoveFromList)
                                <hr class="pp-dropdown-sep">
                                <button type="button" class="pp-dropdown-item pp-dropdown-item--danger" x-on:click="open = false; openDeletePatientModal()">
                                    <x-physio.icon name="unlink" class="pp-icon pp-icon--sm" aria-hidden="true" /> Remove from list
                                </button>
                            @endif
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
                'appointmentsChainUrl' => $appointmentsChainUrl,
                'recordFolders' => [
                    [
                        'href' => $subjectiveInfoUrl,
                        'variant' => 'subjective',
                        'icon' => 'file-text',
                        'title' => 'Subjective Info',
                        'count' => 'Intake forms',
                        'filled' => true,
                        'desc' => 'Overview and dymographic',
                    ],
                    [
                        'href' => $medicalHistoryUrl,
                        'variant' => 'medical',
                        'icon' => 'heart-monitor',
                        'title' => 'Health Profile',
                        'count' => $medicalFolderCount > 0
                            ? $medicalFolderCount.' '.($medicalFolderCount === 1 ? 'record' : 'records')
                            : 'Not filled',
                        'filled' => $medicalFolderCount > 0,
                        'desc' => 'Conditions, rehab, surgery, files',
                    ],
                ],
            ])

            @if (config('booking.enabled'))
                @livewire(\App\Filament\Physio\Livewire\PatientBookingStrikes::class, ['patientId' => (int) $patient->id], key('patient-booking-strikes-'.$patient->id))
            @endif

            {{-- Cases --}}
            <div id="section-cases" class="pp-card pp-card--cases mb-4">
                <div class="cl-card border-0 shadow-none p-0">
                    @include('filament.physio.patients.partials.cases-list-section')
                </div>
            </div>


        @endif

        @include('filament.physio.patients.partials.create-case-modal')
        @include('filament.physio.patients.partials.edit-case-list-modal')
        @if ($this->canRemoveFromList)
            @include('filament.physio.patients.partials.delete-patient-confirm-modal')
        @endif
        @include('filament.physio.patients.partials.unlink-blocked-modal')
        @if ($patient && $this->remindersLockedBy === null)
            @include('filament.physio.patients.partials.appointment-reminders-confirm-modal', ['patient' => $patient])
        @endif
        @if ($patient && ($this->canSendPortalActivation || $this->canResendPortalActivation))
            @include('filament.physio.patients.partials.activation-link-confirm-modal', ['patient' => $patient])
        @endif

        @livewire(\App\Filament\Physio\Patients\Livewire\PatientGlobalDocumentsModal::class, [
            'encryptedPatientId' => $this->encryptedPatientId,
        ])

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
