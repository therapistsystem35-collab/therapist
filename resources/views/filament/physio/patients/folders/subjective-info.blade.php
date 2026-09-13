@php
    $patient = $this->patient;
@endphp
<x-filament::page>
@include('filament.physio.partials.modal-draft-js')
@include('filament.physio.patients._responsive-utils')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientDetails.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientDetails.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/patients.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientSubjectiveInfo.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientSubjectiveInfo.css')) }}">
@endpush

@script
<script>
(() => {
    if (window.theralinkSubjectiveDraftForm) {
        return;
    }

    window.theralinkSubjectiveDraftForm = (config) => ({
        dirty: false,
        restored: false,
        submitting: false,
        saveTimer: null,
        init() {
            const draft = Alpine.store('formDrafts')?.get(config.key);

            if (!draft) {
                return;
            }

            this.$nextTick(() => {
                for (const field of config.fields) {
                    if (!Object.prototype.hasOwnProperty.call(draft, field)) {
                        continue;
                    }

                    if (typeof this.$wire?.set === 'function') {
                        this.$wire.set(field, draft[field], false);
                        continue;
                    }

                    this.$wire[field] = draft[field];
                }

                this.dirty = true;
                this.restored = true;
            });
        },
        markDirty() {
            this.dirty = true;
            this.queueDraftSave();
        },
        queueDraftSave() {
            window.clearTimeout(this.saveTimer);
            this.saveTimer = window.setTimeout(() => this.persistDraft(), 400);
        },
        persistDraft() {
            Alpine.store('formDrafts')?.save(
                config.key,
                Object.fromEntries(config.fields.map((field) => {
                    const value = typeof this.$wire?.get === 'function'
                        ? this.$wire.get(field)
                        : this.$wire[field];

                    return [field, value ?? null];
                })),
            );
        },
        clearDraft() {
            window.clearTimeout(this.saveTimer);
            Alpine.store('formDrafts')?.clear(config.key);
        },
        resetDirty() {
            this.dirty = false;
            this.restored = false;
        },
        discardChanges() {
            if (this.submitting) {
                return;
            }

            this.clearDraft();
            this.$wire.cancelPatientInfo();
            this.resetDirty();
        },
        saveForm() {
            if (this.submitting || !this.dirty) {
                return;
            }

            this.submitting = true;
            this.persistDraft();
            this.$wire[config.submitMethod]().finally(() => {
                this.submitting = false;
            });
        },
        handleSaved() {
            this.clearDraft();
            this.resetDirty();
        },
    });
})();
</script>
@endscript

@if ($patient)
@php
    $portalContact = [
        'nationality' => $patient->user?->nationality,
        'blood_type' => $patient->user?->blood_type,
        'address' => $patient->user?->address,
    ];
    $natDisplay = \App\Domains\Patients\Enums\NationalityPreset::displayFor($portalContact['nationality']);
    $genderFull = match ($patient->user?->gender) {
        'male' => 'Male',
        'female' => 'Female',
        default => null,
    };
    $patientAge = $patient?->age ?? 0;
    $ageYrs = $patient->user?->date_of_birth && $patientAge > 0 ? $patientAge.' yrs' : null;

    $cases = $this->cases;
    $nextAppointment = $patient->appointments()
        ->where('status', '!=', \App\Domains\Appointments\Enums\AppointmentStatus::Cancelled->value)
        ->whereDate('date', '>=', now()->toDateString())
        ->orderBy('date')
        ->orderBy('time')
        ->first();
    $activeCasesCount = $cases->where('status', 'active')->count();
    $totalCasesCount = $cases->count();
    $nextApptTime = $nextAppointment?->time
        ? \App\Domains\Appointments\Support\TherapistTimezone::formatTime($nextAppointment)
        : null;
    $patientProfileUrl = \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(
        ['patient_id' => $this->encryptedPatientId],
        panel: 'physio',
    );
    $appointmentsChainUrl = \App\Filament\Physio\Patients\Pages\PatientAppointmentsChain::getUrl(
        ['patient_id' => $this->encryptedPatientId],
        panel: 'physio',
    );
    $subjectivePatientId = (int) $patient->id;
    $bookingFields = [
        'bookingDate',
        'bookingTimeHour',
        'bookingTimeMinute',
        'bookingTimePeriod',
        'bookingDuration',
        'bookingType',
        'bookingLocationType',
        'bookingTherapistLocationId',
        'bookingNotes',
    ];
@endphp
@script
<script>
(() => {
    const patientId = @js($subjectivePatientId);
    const bookingFields = @js($bookingFields);

    window.physioSubjectiveInfoPage = () => ({
        activeTab: 'overview',
        infoOpen: true,
        bookingModalOpen: false,
        bookingSubmitting: false,
        guardianHandoffModalOpen: @entangle('showGuardianHandoffConfirmModal'),
        guardianHandoffSubmitting: false,
        init() {
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'booking',
                key: `modal-booking:${patientId}`,
                fields: bookingFields,
                alpineShow: 'bookingModalOpen',
                wireResetMethod: 'resetBookingForm',
                isSubmitting: (c) => c.bookingSubmitting,
            }));
        },
        goToTab(tab, sectionId = null) {
            if (sectionId != null) {
                this.activeTab = tab;
                this.$nextTick(() => {
                    document.getElementById(sectionId)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
                return;
            }
            this.activeTab = tab;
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
        confirmGuardianHandoffSave() {
            if (this.guardianHandoffSubmitting) return;
            this.guardianHandoffSubmitting = true;
            $wire.confirmGuardianHandoffSave().finally(() => { this.guardianHandoffSubmitting = false; });
        },
        cancelGuardianHandoffSave() {
            if (this.guardianHandoffSubmitting) return;
            this.guardianHandoffModalOpen = false;
            $wire.cancelGuardianHandoffSave();
        },
        confirmGuardianHandoff() { this.confirmGuardianHandoffSave(); },
        closeGuardianHandoffModal() { this.cancelGuardianHandoffSave(); },
    });
})();
</script>
@endscript
<div class="si-page patients-page page-container pp-page"
     x-data="window.physioSubjectiveInfoPage ? physioSubjectiveInfoPage() : {
         activeTab: 'overview',
         infoOpen: true,
         bookingModalOpen: false,
         bookingSubmitting: false,
         guardianHandoffModalOpen: @entangle('showGuardianHandoffConfirmModal'),
         guardianHandoffSubmitting: false,
         confirmGuardianHandoff() { $wire.confirmGuardianHandoffSave(); },
         closeGuardianHandoffModal() { $wire.cancelGuardianHandoffSave(); },
     }"
     x-on:close-booking-modal.window="bookingModalOpen = false; bookingSubmitting = false; typeof bookingDraftHandleSaved === 'function' && bookingDraftHandleSaved($wire)"
     x-effect="window.theralinkBodyScrollLock?.syncOwner('subjective-info', (guardianHandoffModalOpen || bookingModalOpen))">

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />
    @include('filament.physio.patients.partials.mobile-record-nav')
  <p class="si-title">Subjective Info</p>

  @include('filament.physio.patients.partials.patient-info-summary', [
      'patient' => $patient,
      'ageYrs' => $ageYrs,
      'genderFull' => $genderFull,
      'nextAppointment' => $nextAppointment,
      'nextApptTime' => $nextApptTime,
      'activeCasesCount' => $activeCasesCount,
      'totalCasesCount' => $totalCasesCount,
      'infoActionsMode' => 'profile-links',
      'patientProfileUrl' => $patientProfileUrl,
      'appointmentsChainUrl' => $appointmentsChainUrl,
      'showExtendedDetails' => true,
      'natDisplay' => $natDisplay,
      'bloodType' => $portalContact['blood_type'],
      'address' => $portalContact['address'],
      'emergencyContactName' => $patient->emergency_contact_name,
      'emergencyContactRelation' => $patient->emergency_contact_relation,
      'familyTel' => $patient->family_tel,
  ])

            {{-- Tab navigation --}}
            <nav class="pp-tabs" role="tablist" aria-label="Subjective info sections">
                <button type="button" role="tab" class="pp-tab" :class="{ 'pp-tab--active': activeTab === 'overview' }" :aria-selected="activeTab === 'overview'" x-on:click="goToTab('overview')">Overview</button>
                <button type="button" role="tab" class="pp-tab" :class="{ 'pp-tab--active': activeTab === 'clinical' }" :aria-selected="activeTab === 'clinical'" x-on:click="goToTab('clinical')">Dymographic</button>
            </nav>

            <div x-show="activeTab === null" x-cloak class="pp-tab-panel">
                <x-ui.empty-state
                    title="Select a section"
                    description="Choose Overview or Dymographic above to view and edit details."
                    size="compact"
                >
                    <x-slot:icon>
                        <x-physio.icon name="file-text" class="tl-empty-state__icon" />
                    </x-slot:icon>
                </x-ui.empty-state>
            </div>

            {{-- ═══ OVERVIEW TAB ═══ --}}
            <div x-show="activeTab === 'overview'" x-cloak class="pp-tab-panel">
            @if(app()->runningUnitTests())
                @include('filament.physio.patients.partials.subjective.overview-body', ['patient' => $patient])
            @else
                @livewire(\App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection::class, [
                    'encryptedPatientId' => $this->encryptedPatientId,
                ], key('subjective-overview-'.$this->encryptedPatientId))
            @endif
            </div>{{-- /overview tab --}}

            {{-- ═══ CLINICAL INTAKE TAB ═══ --}}
            <div x-show="activeTab === 'clinical'" x-cloak class="pp-tab-panel">
            @if(app()->runningUnitTests())
                @include('filament.physio.patients.partials.subjective.clinical-body', ['patient' => $patient])
            @else
                @livewire(\App\Filament\Physio\Patients\Livewire\SubjectiveClinicalIntakeSection::class, [
                    'encryptedPatientId' => $this->encryptedPatientId,
                ], key('subjective-clinical-'.$this->encryptedPatientId))
            @endif
            </div>{{-- /clinical tab --}}

  @include('filament.physio.patients.partials.guardian-handoff-confirm-modal')
  @include('filament.physio.patients.partials.booking-appointment-form-modal')
</div>
@endif
</x-filament::page>
