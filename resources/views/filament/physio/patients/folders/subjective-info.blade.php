@php
    $patient = $this->patient;
@endphp
<x-filament::page>
@include('filament.physio.partials.modal-draft-js')
@include('filament.physio.partials.appointment-booking-host-alpine')
@include('filament.physio.patients._responsive-utils')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientDetails.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientDetails.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/patients.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/patients.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/modal-overlay.css') }}?v={{ filemtime(public_path('css/filament/modal-overlay.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientSubjectiveInfo.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientSubjectiveInfo.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Pages/appointments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/appointments.css')) }}">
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
        initialSnapshot: null,
        /**
         * Prefer the nearest nested Livewire island (overview / clinical), not the
         * parent PatientSubjectiveInfo page — draft fields live on the child.
         */
        resolveWire() {
            const root = this.$el?.closest?.('[wire\\:id]');
            const id = root?.getAttribute?.('wire:id');
            if (id && window.Livewire && typeof window.Livewire.find === 'function') {
                const found = window.Livewire.find(id);
                if (found) {
                    return found;
                }
            }

            return this.$wire ?? null;
        },
        init() {
            // markDirty() runs from the <form>'s own listeners, where $el is the form; keep the card root.
            this._root = this.$el;
            Alpine.store('unsavedChanges')?.register(config.key, {
                save: () => this.saveForm(),
                discard: () => this.discardChanges(),
            });
            this.$nextTick(() => { this.initialSnapshot = this.formSnapshot(); });
            const draft = Alpine.store('formDrafts')?.get(config.key);

            if (!draft) {
                return;
            }

            this.$nextTick(() => {
                const wire = this.resolveWire();
                if (!wire) {
                    return;
                }

                for (const field of config.fields) {
                    if (!Object.prototype.hasOwnProperty.call(draft, field)) {
                        continue;
                    }

                    try {
                        if (typeof wire.set === 'function') {
                            wire.set(field, draft[field], false);
                        } else {
                            wire[field] = draft[field];
                        }
                    } catch (error) {
                        // Wrong wire scope or missing prop — leave server state authoritative.
                    }
                }

                this.dirty = true;
                this.restored = true;
            });
        },
        markDirty() {
            // Ignore init-time events (e.g. phone picker sync) fired before the baseline exists.
            if (this.initialSnapshot === null) {
                return;
            }

            this.$nextTick(() => {
                this.dirty = this.formSnapshot() !== this.initialSnapshot;
                this.dirty
                    ? Alpine.store('unsavedChanges')?.markDirty(config.key)
                    : Alpine.store('unsavedChanges')?.markClean(config.key);
            });
            this.queueDraftSave();
        },
        formSnapshot() {
            const form = (this._root ?? this.$el)?.querySelector('form');
            if (! form) return '';
            return JSON.stringify(Array.from(form.querySelectorAll('input:not([type="hidden"]):not([type="search"]), textarea, select')).map((field) => [field.name || field.id || field.getAttribute('wire:model') || '', ['checkbox', 'radio'].includes(field.type) ? field.checked : field.value]));
        },
        queueDraftSave() {
            window.clearTimeout(this.saveTimer);
            this.saveTimer = window.setTimeout(() => this.persistDraft(), 400);
        },
        persistDraft() {
            const wire = this.resolveWire();
            Alpine.store('formDrafts')?.save(
                config.key,
                Object.fromEntries(config.fields.map((field) => {
                    let value = null;
                    try {
                        value = typeof wire?.get === 'function'
                            ? wire.get(field)
                            : wire?.[field];
                    } catch (error) {
                        value = null;
                    }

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
            const wire = this.resolveWire();
            if (typeof wire?.cancelPatientInfo === 'function') {
                wire.cancelPatientInfo();
            }
            this.resetDirty();
            Alpine.store('unsavedChanges')?.markClean(config.key);
        },
        saveForm() {
            if (this.submitting || !this.dirty) {
                return;
            }

            const wire = this.resolveWire();
            const submit = wire?.[config.submitMethod];
            if (typeof submit !== 'function') {
                return;
            }

            this.submitting = true;
            this.persistDraft();
            Promise.resolve(submit.call(wire)).finally(() => {
                this.submitting = false;
            });
        },
        handleSaved() {
            this.clearDraft();
            this.resetDirty();
            this.$nextTick(() => { this.initialSnapshot = this.formSnapshot(); });
            Alpine.store('unsavedChanges')?.continueAfterSave(config.key);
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
    $bookingPatientName = trim(implode(' ', array_filter([
        $patient->user?->first_name,
        $patient->user?->last_name,
    ], static fn (?string $part): bool => filled($part))));
    $defaultTherapistLocationId = \App\Domains\Appointments\Support\AppointmentBookingComposer::defaultLocationId(
        app(\App\Domains\Therapists\Services\TherapistLocationService::class)
            ->locationsForTherapistUser(auth()->user())
            ->sortByDesc('is_default')
            ->values(),
    );
@endphp
@script
<script>
(() => {
    const patientId = @js($subjectivePatientId);
    const bookingPatientName = @js($bookingPatientName);
    const defaultTherapistLocationId = @js($defaultTherapistLocationId);

    window.physioSubjectiveInfoPage = () => {
        const bookingHost = typeof window.theralinkAppointmentBookingHost === 'function'
            ? window.theralinkAppointmentBookingHost()
            : {};

        return {
            ...bookingHost,
            activeTab: 'overview',
            infoOpen: true,
            bookingPatientId: patientId,
            bookingPatientName,
            defaultTherapistLocationId,
            init() {
                if (typeof this.initAppointmentBookingHost === 'function') {
                    this.initAppointmentBookingHost();
                }
            },
            goToTab(tab, sectionId = null) {
                if (sectionId == null && this.activeTab !== tab && Alpine.store('unsavedChanges')?.isDirty()) {
                    Alpine.store('unsavedChanges').requestAction(() => this.goToTab(tab));
                    return;
                }
                if (sectionId != null) {
                    this.activeTab = tab;
                    if (typeof $wire !== 'undefined' && typeof $wire.loadTab === 'function') {
                        $wire.loadTab(tab);
                    }
                    this.$nextTick(() => {
                        document.getElementById(sectionId)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    });
                    return;
                }
                this.activeTab = tab;
                if (typeof $wire !== 'undefined' && typeof $wire.loadTab === 'function') {
                    $wire.loadTab(tab);
                }
            },
            openBookingModal() {
                this.openSharedAppointmentBooking();
            },
        };
    };
})();
</script>
@endscript
<div class="si-page patients-page page-container pp-page"
     x-data="window.physioSubjectiveInfoPage ? physioSubjectiveInfoPage() : {
         activeTab: 'overview',
         infoOpen: true,
         appointmentModalOpen: false,
         openBookingModal() {},
     }"
     x-on:close-appointment-modal.window="typeof handleSharedAppointmentBookingClosed === 'function' && handleSharedAppointmentBookingClosed()"
     x-effect="window.theralinkBodyScrollLock?.syncOwner('subjective-info', appointmentModalOpen)">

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
                <button type="button" role="tab" class="pp-tab" :class="{ 'pp-tab--active': activeTab === 'clinical' }" :aria-selected="activeTab === 'clinical'" x-on:click="goToTab('clinical')">Demographic</button>
            </nav>

            <div x-show="activeTab === null" x-cloak class="pp-tab-panel">
                <x-ui.empty-state
                    title="Select a section"
                    description="Choose Overview or Demographic above to view and edit details."
                    size="compact"
                >
                    <x-slot:icon>
                        <x-physio.icon name="file-text" class="tl-empty-state__icon" />
                    </x-slot:icon>
                </x-ui.empty-state>
            </div>

            {{-- ═══ OVERVIEW TAB ═══ --}}
            <div x-show="activeTab === 'overview'" x-cloak class="pp-tab-panel">
                @if ($loadedTabs['overview'] ?? false)
                    @livewire(\App\Filament\Physio\Patients\Livewire\SubjectiveOverviewSection::class, [
                        'encryptedPatientId' => $this->encryptedPatientId,
                    ], key('subjective-overview-'.$this->encryptedPatientId))
                @endif
            </div>{{-- /overview tab --}}

            {{-- ═══ CLINICAL INTAKE TAB ═══ --}}
            <div x-show="activeTab === 'clinical'" x-cloak class="pp-tab-panel">
                @if ($loadedTabs['clinical'] ?? false)
                    @livewire(\App\Filament\Physio\Patients\Livewire\SubjectiveClinicalIntakeSection::class, [
                        'encryptedPatientId' => $this->encryptedPatientId,
                    ], key('subjective-clinical-'.$this->encryptedPatientId))
                @endif
            </div>{{-- /clinical tab --}}

  @livewire(\App\Filament\Physio\Livewire\AppointmentBookingModal::class, key('appointment-booking-modal-subjective'))
</div>
@endif
</x-filament::page>
