@php
    $patient = $this->patient;
@endphp
<x-filament::page>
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
    $ageYrs = $patient->user?->date_of_birth && $patient->age > 0 ? $patient->age.' yrs' : null;

    $cases = $this->cases;
    $nextAppointment = $patient->appointments()
        ->where('status', '!=', \App\Domains\Appointments\Enums\AppointmentStatus::Cancelled->value)
        ->whereDate('date', '>=', now()->toDateString())
        ->orderBy('date')
        ->orderBy('time')
        ->first();
    $activeCasesCount = $cases->where('status', 'active')->count();
    $totalCasesCount = $cases->count();
    $nextApptTime = $nextAppointment?->time ? \Illuminate\Support\Carbon::parse($nextAppointment->time)->format('g:i A') : null;
    $patientProfileUrl = \App\Filament\Physio\Patients\Pages\PatientProfile::getUrl(
        ['patient_id' => $this->encryptedPatientId],
        panel: 'physio',
    );
    $overviewDraftFields = [];

    foreach ([
        'first_name' => 'profileForm_first_name',
        'last_name' => 'profileForm_last_name',
        'middle_name' => 'profileForm_middle_name',
        'nationality' => 'profileForm_nationality',
        'gender' => 'profileForm_gender',
        'blood_type' => 'form_blood_type',
        'date_of_birth' => 'profileForm_date_of_birth',
        'email' => 'profileForm_email',
        'phone' => 'profileForm_phone',
        'address' => 'profileForm_address',
    ] as $identityField => $property) {
        if ($this->canTherapistEditIdentityField($identityField)) {
            $overviewDraftFields[] = $property;
        }
    }

    $overviewDraftFields = array_merge($overviewDraftFields, [
        'profileForm_emergency_contact_name',
        'profileForm_emergency_contact_relation',
        'profileForm_family_tel',
        'profileForm_insurance_provider',
        'profileForm_insurance_holder_name',
        'profileForm_insurance_phone',
    ]);
    $clinicalDraftFields = [
        'profileForm_profession',
        'profileForm_educational_level',
        'profileForm_marital_status',
        'profileForm_nb_children',
        'profileForm_mother_name',
        'profileForm_father_name',
        'profileForm_first_visit_date',
        'profileForm_workplace',
        'profileForm_work_phone',
        'profileForm_clinical_note',
    ];
    $insuranceDraftFields = [
        'profileForm_family_history',
        'profileForm_diagnosis',
    ];
    $subjectivePatientId = (int) $patient->id;
    $bookingFields = [
        'bookingDate',
        'bookingTimeHour',
        'bookingTimeMinute',
        'bookingTimePeriod',
        'bookingDuration',
        'bookingType',
        'bookingLocationType',
        'bookingNotes',
    ];
@endphp
@script
<script>
(() => {
    const patientId = @js($subjectivePatientId);
    const bookingFields = @js($bookingFields);

    window.physioSubjectiveInfoPage = () => ({
        activeTab: null,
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
            this.activeTab = this.activeTab === tab ? null : tab;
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
    });
})();
</script>
@endscript
<div class="si-page patients-page page-container pp-page"
     x-data="window.physioSubjectiveInfoPage ? physioSubjectiveInfoPage() : {
         activeTab: null,
         infoOpen: true,
         bookingModalOpen: false,
         bookingSubmitting: false,
         guardianHandoffModalOpen: @entangle('showGuardianHandoffConfirmModal'),
         guardianHandoffSubmitting: false,
     }"
     x-on:close-booking-modal.window="bookingModalOpen = false; bookingSubmitting = false; typeof bookingDraftHandleSaved === 'function' && bookingDraftHandleSaved($wire)"
     x-effect="document.body.style.overflow = (guardianHandoffModalOpen || bookingModalOpen) ? 'hidden' : ''">

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />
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
                <button type="button" role="tab" class="pp-tab" :class="{ 'pp-tab--active': activeTab === 'clinical' }" :aria-selected="activeTab === 'clinical'" x-on:click="goToTab('clinical')">Clinical Intake</button>
                <button type="button" role="tab" class="pp-tab" :class="{ 'pp-tab--active': activeTab === 'insurance' }" :aria-selected="activeTab === 'insurance'" x-on:click="goToTab('insurance')">Insurance &amp; Referral</button>
            </nav>

            <div x-show="activeTab === null" x-cloak class="pp-tab-panel si-tab-empty">
                <div class="si-tab-empty__inner">
                    <div class="si-tab-empty__icon" aria-hidden="true">
                        <x-physio.icon name="file-text" class="pp-icon pp-icon--empty" />
                    </div>
                    <p class="si-tab-empty__title">Select a section</p>
                    <p class="si-tab-empty__sub">Choose Overview, Clinical Intake, or Insurance &amp; Referral above to view and edit details.</p>
                </div>
            </div>

            {{-- ═══ OVERVIEW TAB ═══ --}}
            <div x-show="activeTab === 'overview'" x-cloak class="pp-tab-panel">

            {{-- ═══ A. Identity & Contact (single always-editable form) ═══ --}}
            <div
                id="section-patient-info"
                class="pp-card si-overview-card"
                x-data="theralinkSubjectiveDraftForm({
                    key: @js('subjective-overview:'.$patient->id),
                    fields: @js($overviewDraftFields),
                    submitMethod: 'saveOverviewDetails',
                })"
                x-on:overview-form-saved.window="handleSaved()"
            >
                @php
                    $portalActivation = $this->portalActivationContext;
                    $portalBadge = $this->portalAccessBadge;
                @endphp

                <div class="pp-card-head">
                    <div>
                        <p class="pp-section-label">Identity &amp; Contact</p>
                        @if ($this->portalIdentitySectionLockNotice)
                            <p class="pp-section-sub">{{ $this->portalIdentitySectionLockNotice }}</p>
                        @else
                            <p class="pp-section-sub">Edit fields directly — save when something changes</p>
                        @endif
                    </div>
                    <div class="pp-portal-head-badges">
                        @if ($portalBadge === \App\Domains\PatientPortal\Enums\PortalAccessBadge::Active)
                            <span class="pp-portal-badge pp-portal-badge--active" title="Patient has logged into the portal">
                                <span class="pp-portal-badge__dot"></span>
                                Portal active
                            </span>
                        @elseif ($portalBadge === \App\Domains\PatientPortal\Enums\PortalAccessBadge::AwaitingFirstLogin)
                            <span class="pp-portal-badge pp-portal-badge--pending" title="Password set — awaiting first login">
                                <span class="pp-portal-badge__dot"></span>
                                Awaiting first login
                            </span>
                        @elseif ($portalBadge === \App\Domains\PatientPortal\Enums\PortalAccessBadge::ActivationPending)
                            <span class="pp-portal-badge pp-portal-badge--pending" title="Activation message sent, awaiting first login">
                                <span class="pp-portal-badge__dot"></span>
                                Activation pending
                            </span>
                        @else
                            <span class="pp-portal-badge pp-portal-badge--inactive" title="Portal access not yet enabled">
                                Portal not activated
                            </span>
                        @endif

                        @php
                            $reportsAccess = $patient->reports_access_status;
                            $reportsBadgeClass = match ($reportsAccess) {
                                \App\Domains\Patients\Enums\PatientReportsAccessStatus::Approved => 'pp-portal-badge--active',
                                \App\Domains\Patients\Enums\PatientReportsAccessStatus::Pending => 'pp-portal-badge--pending',
                                \App\Domains\Patients\Enums\PatientReportsAccessStatus::Declined => 'pp-reports-access-badge--declined',
                                default => 'pp-portal-badge--inactive',
                            };
                        @endphp
                        <span
                            class="pp-portal-badge {{ $reportsBadgeClass }}"
                            title="Whether this patient has approved sharing reports with you in the portal"
                        >
                            <span class="pp-portal-badge__dot"></span>
                            Files access: {{ $this->reportsAccessStatusLabel }}
                        </span>

                        @if ($this->canResendReportsAccess)
                            <button
                                type="button"
                                class="pp-reports-access-resend"
                                wire:click="resendReportsAccessRequest"
                                wire:loading.attr="disabled"
                                wire:target="resendReportsAccessRequest"
                            >
                                <x-physio.icon name="send" class="pp-icon pp-icon--sm" aria-hidden="true" />
                                Resend access request
                            </button>
                        @endif
                    </div>
                </div>

                <form
                    class="si-overview-form"
                    x-on:submit.prevent="saveForm()"
                    x-on:input="markDirty()"
                    x-on:change="markDirty()"
                >
                    <fieldset class="si-overview-form__body" x-bind:disabled="submitting">
                        @include('filament.physio.patients._portal-identity-fields', [
                            'patient' => $patient,
                            'portalContact' => $portalContact,
                            'natDisplay' => $natDisplay,
                            'genderFull' => $genderFull,
                            'ageYrs' => $ageYrs,
                        ])

                        @include('filament.shared.patient-guardian-details-section', [
                            'guardianLinks' => $this->guardianLinks,
                            'wrapperClass' => 'pp-guardian-details',
                            'patientPhone' => trim((string) (($patient->user?->phone ?? '') ?: ($patient->phone ?? ''))),
                        ])
                    </fieldset>

                    <div class="pp-form-actions si-overview-form__actions" x-bind:class="{ 'is-active': dirty }">
                        <p class="si-overview-form__hint" x-show="!dirty" x-cloak>No unsaved changes</p>
                        <p class="si-overview-form__hint si-overview-form__hint--dirty" x-show="dirty" x-cloak>Unsaved changes</p>
                        <p class="si-overview-form__hint" x-show="restored" x-cloak>Restored unsaved changes</p>
                        <button
                            type="button"
                            class="pp-btn-cancel"
                            x-show="dirty"
                            x-cloak
                            x-bind:disabled="submitting"
                            x-on:click="discardChanges()"
                        >
                            Discard
                        </button>
                        <button
                            type="submit"
                            class="pp-btn-primary"
                            x-bind:disabled="!dirty || submitting"
                        >
                            <x-loading.busy-button alpine-busy="submitting" idle-label="Save changes" busy-label="Saving…" />
                        </button>
                    </div>
                </form>
            </div>

            </div>{{-- /overview tab --}}

            {{-- ═══ CLINICAL INTAKE TAB ═══ --}}
            <div x-show="activeTab === 'clinical'" x-cloak class="pp-tab-panel">

            <div
                id="section-social"
                class="pp-card si-clinical-card"
                x-data="theralinkSubjectiveDraftForm({
                    key: @js('subjective-clinical-intake:'.$patient->id),
                    fields: @js($clinicalDraftFields),
                    submitMethod: 'saveClinicalIntakeDetails',
                })"
                x-on:clinical-intake-form-saved.window="handleSaved()"
            >
                <div class="pp-card-head">
                    <div>
                        <p class="pp-section-label">Clinical Intake</p>
                        <p class="pp-section-sub">Edit fields directly — save when something changes</p>
                    </div>
                </div>

                <form
                    class="si-clinical-form"
                    x-on:submit.prevent="saveForm()"
                    x-on:input="markDirty()"
                    x-on:change="markDirty()"
                >
                    <fieldset class="si-overview-form__body" x-bind:disabled="submitting">
                        <div class="si-clinical-block" id="section-social-fields">
                            <div class="si-clinical-block__head">
                                <p class="si-clinical-block__title">Social &amp; Background</p>
                                <p class="si-clinical-block__desc">Fill when clinically relevant</p>
                            </div>

                            <div class="si-overview-grid">
                                <div>
                                    <label class="pp-inp-label" for="so-prof">Profession</label>
                                    <input id="so-prof" type="text" class="pp-inp" wire:model="profileForm_profession" placeholder="e.g. Engineer">
                                    @error('profileForm.profession')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="pp-inp-label" for="so-edu">Education level</label>
                                    <select id="so-edu" class="pp-inp" wire:model="profileForm_educational_level">
                                        <option value="">— Select —</option>
                                        <option value="Primary">Primary</option>
                                        <option value="Secondary">Secondary</option>
                                        <option value="University">University</option>
                                        <option value="Postgraduate">Postgraduate</option>
                                    </select>
                                    @error('profileForm.educational_level')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="pp-inp-label" for="so-marital">Social status</label>
                                    <select id="so-marital" class="pp-inp" wire:model="profileForm_marital_status">
                                        <option value="">— Select —</option>
                                        <option value="single">Single</option>
                                        <option value="married">Married</option>
                                        <option value="divorced">Divorced</option>
                                        <option value="widowed">Widowed</option>
                                    </select>
                                    @error('profileForm.marital_status')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="pp-inp-label" for="so-children">No. of children</label>
                                    <input id="so-children" type="number" min="0" class="pp-inp" wire:model="profileForm_nb_children" placeholder="0">
                                    @error('profileForm.nb_children')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="pp-inp-label" for="so-mother">Mother name</label>
                                    <input id="so-mother" type="text" class="pp-inp" wire:model="profileForm_mother_name" placeholder="Mother's full name">
                                    @error('profileForm.mother_name')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="pp-inp-label" for="so-father">Father name</label>
                                    <input id="so-father" type="text" class="pp-inp" wire:model="profileForm_father_name" placeholder="Father's full name">
                                    @error('profileForm.father_name')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="pp-inp-label" for="so-first-visit">Date of 1st visit</label>
                                    <input id="so-first-visit" type="date" class="pp-inp" wire:model="profileForm_first_visit_date" max="{{ now()->toDateString() }}">
                                    @error('profileForm.first_visit_date')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="pp-inp-label" for="so-workplace">Workplace / Employer</label>
                                    <input id="so-workplace" type="text" class="pp-inp" wire:model="profileForm_workplace" placeholder="Company or employer name">
                                    @error('profileForm.workplace')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="pp-inp-label" for="so-work-phone">Work phone</label>
                                    <x-phone-country-input id="so-work-phone" model="profileForm_work_phone" :value="$profileForm_work_phone ?? ''" class="pp-inp" />
                                    @error('profileForm.work_phone')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </div>

                        <div class="si-clinical-block" id="section-clinical-note">
                            <div class="si-clinical-block__head">
                                <p class="si-clinical-block__title">Note</p>
                            </div>
                            <div class="si-overview-grid">
                                <div class="si-overview-grid__full">
                                    <label class="pp-inp-label" for="clinical-note">Clinical note</label>
                                    <textarea
                                        id="clinical-note"
                                        rows="5"
                                        class="pp-inp"
                                        wire:model="profileForm_clinical_note"
                                        placeholder="General clinical observations, reminders, or context for this patient…"
                                    ></textarea>
                                    @error('profileForm.clinical_note')
                                        <p class="si-field-error">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </fieldset>

                    <div class="pp-form-actions si-overview-form__actions" x-bind:class="{ 'is-active': dirty }">
                        <p class="si-overview-form__hint" x-show="!dirty" x-cloak>No unsaved changes</p>
                        <p class="si-overview-form__hint si-overview-form__hint--dirty" x-show="dirty" x-cloak>Unsaved changes</p>
                        <p class="si-overview-form__hint" x-show="restored" x-cloak>Restored unsaved changes</p>
                        <button
                            type="button"
                            class="pp-btn-cancel"
                            x-show="dirty"
                            x-cloak
                            x-bind:disabled="submitting"
                            x-on:click="discardChanges()"
                        >
                            Discard
                        </button>
                        <button
                            type="submit"
                            class="pp-btn-primary"
                            x-bind:disabled="!dirty || submitting"
                        >
                            <x-loading.busy-button alpine-busy="submitting" idle-label="Save changes" busy-label="Saving…" />
                        </button>
                    </div>
                </form>
            </div>

            </div>{{-- /clinical tab --}}

            {{-- ═══ INSURANCE & REFERRAL TAB ═══ --}}
            <div x-show="activeTab === 'insurance'" x-cloak class="pp-tab-panel">

            <div
                class="pp-card si-insurance-card"
                x-data="theralinkSubjectiveDraftForm({
                    key: @js('subjective-insurance-referral:'.$patient->id),
                    fields: @js($insuranceDraftFields),
                    submitMethod: 'saveInsuranceReferralDetails',
                })"
                x-on:insurance-referral-form-saved.window="handleSaved()"
            >
                <div class="pp-card-head">
                    <div>
                        <p class="pp-section-label">Insurance &amp; Referral</p>
                        <p class="pp-section-sub">Edit fields directly — save when something changes</p>
                    </div>
                </div>

                <form
                    class="si-insurance-form"
                    x-on:submit.prevent="saveForm()"
                    x-on:input="markDirty()"
                    x-on:change="markDirty()"
                >
                    <fieldset class="si-overview-form__body" x-bind:disabled="submitting">
                        <div class="si-clinical-block" id="section-referral-diagnosis">
                            <div class="si-clinical-block__head">
                                <p class="si-clinical-block__title">Patient-level referral fields</p>
                                <p class="si-clinical-block__desc">These remain shared across all cases for this patient</p>
                            </div>
                            <div class="si-overview-grid si-overview-grid--two">
                                <div>
                                    <label class="pp-inp-label" for="rf-fh">FH — Family history</label>
                                    <textarea id="rf-fh" rows="2" class="pp-inp" wire:model="profileForm_family_history" placeholder="Relevant family medical history…"></textarea>
                                    @error('profileForm.family_history')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="si-overview-grid__full">
                                    <label class="pp-inp-label" for="rf-dx">Referral Diagnosis</label>
                                    <textarea id="rf-dx" rows="3" class="pp-inp" wire:model="profileForm_diagnosis" placeholder="Clinical diagnosis…"></textarea>
                                    @error('profileForm.diagnosis')<p class="si-field-error">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </div>
                    </fieldset>

                    <div class="pp-form-actions si-overview-form__actions" x-bind:class="{ 'is-active': dirty }">
                        <p class="si-overview-form__hint" x-show="!dirty" x-cloak>No unsaved changes</p>
                        <p class="si-overview-form__hint si-overview-form__hint--dirty" x-show="dirty" x-cloak>Unsaved changes</p>
                        <p class="si-overview-form__hint" x-show="restored" x-cloak>Restored unsaved changes</p>
                        <button
                            type="button"
                            class="pp-btn-cancel"
                            x-show="dirty"
                            x-cloak
                            x-bind:disabled="submitting"
                            x-on:click="discardChanges()"
                        >
                            Discard
                        </button>
                        <button
                            type="submit"
                            class="pp-btn-primary"
                            x-bind:disabled="!dirty || submitting"
                        >
                            <x-loading.busy-button alpine-busy="submitting" idle-label="Save changes" busy-label="Saving…" />
                        </button>
                    </div>
                </form>
            </div>

            </div>{{-- /insurance tab --}}

  @include('filament.physio.patients.partials.guardian-handoff-confirm-modal')
  @include('filament.physio.patients.partials.booking-appointment-form-modal')
</div>
@endif
</x-filament::page>
