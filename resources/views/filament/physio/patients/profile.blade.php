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
            guardianHandoffModalOpen: @entangle('showGuardianHandoffConfirmModal'),
            guardianHandoffSubmitting: false,
            unlinkBlockedModalOpen: @entangle('showUnlinkBlockedModal'),
            deletePatientSubmitting: false,
            deletePatientConfirmText: '',
            exportModalOpen: false,
            bookingModalOpen: false,
            bookingSubmitting: false,
            activeTab: 'overview',
            infoOpen: true,
            goToTab(tab, sectionId = null) {
                this.activeTab = tab;
                if (sectionId) {
                    this.$nextTick(() => {
                        document.getElementById(sectionId)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    });
                }
            },
            scrollToCases() {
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
                $wire.resetExportForm();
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
            closeGuardianHandoffModal() {
                if (this.guardianHandoffSubmitting) return;
                this.guardianHandoffModalOpen = false;
                $wire.cancelGuardianHandoffSave();
            },
            async confirmGuardianHandoff() {
                if (this.guardianHandoffSubmitting) return;
                this.guardianHandoffSubmitting = true;
                try {
                    await $wire.confirmGuardianHandoffSave();
                } finally {
                    this.guardianHandoffSubmitting = false;
                }
            },
        }"
        x-on:close-create-case-modal.window="createCaseModalOpen = false; createCaseSubmitting = false"
        x-on:close-edit-case-modal.window="editCaseModalOpen = false; editCaseSubmitting = false"
        x-on:close-export-modal.window="exportModalOpen = false"
        x-on:close-booking-modal.window="bookingModalOpen = false; bookingSubmitting = false"
        x-init="if (window.location.hash === '#section-cases') { scrollToCases(); }"
        x-effect="document.body.style.overflow = (createCaseModalOpen || editCaseModalOpen || deletePatientModalOpen || guardianHandoffModalOpen || unlinkBlockedModalOpen || exportModalOpen || bookingModalOpen) ? 'hidden' : ''"
    >
        @if ($patient)
            @php
                $cases = $this->cases;
                $injuryIds = $cases->pluck('id')->filter()->values();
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
                $ageDisplay = $patient->user?->date_of_birth === null || $patient->age <= 0 ? null : (string) $patient->age;

                $lastSession = $injuryIds->isEmpty()
                    ? null
                    : \App\Domains\Sessions\Models\WorkoutSession::query()
                        ->whereIn('injury_id', $injuryIds)
                        ->orderByDesc('session_date')
                        ->orderByDesc('id')
                        ->first();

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
                $ageYrs = $patient->user?->date_of_birth && $patient->age > 0 ? $patient->age.' yrs' : null;

                $medicalHistoryUrl = \App\Filament\Physio\Patients\Pages\PatientMedicalHistory::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $surgicalHistoryUrl = \App\Filament\Physio\Patients\Pages\PatientSurgicalHistory::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $rehabilitationUrl = \App\Filament\Physio\Patients\Pages\PatientRehabilitation::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $patientFilesUrl = \App\Filament\Physio\Patients\Pages\PatientFiles::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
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

            {{-- patient information — collapsible summary --}}
            <section
                class="pp-card pp-patient-info-card"
                aria-labelledby="pp-patient-info-heading"
            >
                <div class="pp-info-header">
                    <button
                        type="button"
                        class="pp-info-toggle"
                        x-on:click="infoOpen = !infoOpen"
                        :aria-expanded="infoOpen.toString()"
                        aria-controls="pp-patient-info-body"
                    >
                        <div class="pp-info-toggle__titles">
                            <h2 id="pp-patient-info-heading" class="pp-section-label">Patient information</h2>
                            <p class="pp-section-sub" x-text="infoOpen ? 'Demographics, contact, and care snapshot' : 'Tap to expand details'"></p>
                        </div>
                        <div class="pp-info-toggle__meta">
                            @if ($patient->is_active)
                                <span class="pp-badge-active">
                                    <span class="pp-badge-active__dot" aria-hidden="true"></span>
                                    Active
                                </span>
                            @else
                                <span class="pp-badge-inactive">
                                    <span class="pp-badge-inactive__dot" aria-hidden="true"></span>
                                    Inactive
                                </span>
                            @endif
                            <span class="pp-info-chevron pp-info-chevron--open" :class="{ 'pp-info-chevron--open': infoOpen }" aria-hidden="true">
                                <x-physio.icon name="chevron-down" class="pp-icon pp-icon--sm" />
                            </span>
                        </div>
                    </button>

                    <div class="pp-info-peek">
                        <span class="pp-info-chip">
                            <span class="pp-info-chip__k">File</span>
                            <span class="pp-info-chip__v">{{ $patient->file_no }}</span>
                        </span>
                        <span class="pp-info-chip">
                            <span class="pp-info-chip__k">Profile</span>
                            <span class="pp-info-chip__v">
                                {{ collect([$ageYrs, $genderFull])->filter()->implode(' · ') ?: '—' }}
                            </span>
                        </span>
                        <button
                            type="button"
                            class="pp-info-chip pp-info-chip--action"
                            x-on:click="scrollToCases()"
                        >
                            <span class="pp-info-chip__k">Cases</span>
                            <span class="pp-info-chip__v">
                                @if ($totalCasesCount > 0)
                                    {{ $activeCasesCount }} active
                                    @if ($totalCasesCount !== $activeCasesCount)
                                        <span class="pp-info-chip__muted">/ {{ $totalCasesCount }}</span>
                                    @endif
                                @else
                                    None yet
                                @endif
                            </span>
                        </button>
                        @if ($nextAppointment)
                            <span class="pp-info-chip">
                                <span class="pp-info-chip__k">Next visit</span>
                                <span class="pp-info-chip__v">
                                    {{ $nextAppointment->date->format('M d') }}{{ $nextApptTime ? ' · '.$nextApptTime : '' }}
                                </span>
                            </span>
                        @else
                            <button type="button" class="pp-info-chip pp-info-chip--action" x-on:click="openBookingModal()">
                                <span class="pp-info-chip__k">Next visit</span>
                                <span class="pp-info-chip__v">Book now</span>
                            </button>
                        @endif
                    </div>
                </div>

                <div
                    id="pp-patient-info-body"
                    class="pp-info-collapse pp-info-collapse--open"
                    :class="{ 'pp-info-collapse--open': infoOpen }"
                    x-bind:inert="!infoOpen"
                >
                    <div class="pp-info-collapse__inner">
                        <div class="pp-info-groups">
                            <div class="pp-info-group">
                                <p class="pp-info-group__title">Identity</p>
                                <dl class="pp-info-dl">
                                    <div class="pp-info-dl__row">
                                        <dt>File number</dt>
                                        <dd>{{ $patient->file_no }}</dd>
                                    </div>
                                    <div class="pp-info-dl__row">
                                        <dt>Age</dt>
                                        <dd class="{{ $ageYrs ? '' : 'is-empty' }}">{{ $ageYrs ?? '—' }}</dd>
                                    </div>
                                    <div class="pp-info-dl__row">
                                        <dt>Gender</dt>
                                        <dd class="{{ $genderFull ? '' : 'is-empty' }}">{{ $genderFull ?? '—' }}</dd>
                                    </div>
                                    <div class="pp-info-dl__row">
                                        <dt>Date of birth</dt>
                                        <dd class="{{ $patient->user?->date_of_birth ? '' : 'is-empty' }}">
                                            {{ $patient->user?->date_of_birth?->format('M d, Y') ?? '—' }}
                                        </dd>
                                    </div>
                                    <div class="pp-info-dl__row">
                                        <dt>Nationality</dt>
                                        <dd class="{{ ($natDisplay ?? '') !== '' ? '' : 'is-empty' }}">{{ ($natDisplay ?? '') !== '' ? $natDisplay : '—' }}</dd>
                                    </div>
                                    <div class="pp-info-dl__row">
                                        <dt>Blood type</dt>
                                        <dd class="{{ ($portalContact['blood_type'] ?? '') !== '' ? '' : 'is-empty' }}">{{ $portalContact['blood_type'] ?: '—' }}</dd>
                                    </div>
                                </dl>
                            </div>

                            <div class="pp-info-group">
                                <p class="pp-info-group__title">Contact</p>
                                <dl class="pp-info-dl">
                                    <div class="pp-info-dl__row">
                                        <dt>Phone</dt>
                                        <dd class="{{ $patient->phone ? '' : 'is-empty' }}">{{ $patient->phone ?: '—' }}</dd>
                                    </div>
                                    <div class="pp-info-dl__row">
                                        <dt>Email</dt>
                                        <dd class="{{ $patient->user?->email ? '' : 'is-empty' }}">{{ $patient->user?->email ?: '—' }}</dd>
                                    </div>
                                </dl>
                            </div>

                            <div class="pp-info-group pp-info-group--care">
                                <p class="pp-info-group__title">Care snapshot</p>
                                <dl class="pp-info-dl">
                                    <div class="pp-info-dl__row">
                                        <dt>Last session</dt>
                                        <dd>
                                            @if ($lastSession)
                                                <button type="button" class="pp-field-action" x-on:click="scrollToCases()">
                                                    {{ $lastSession->session_date->format('M d, Y') }}
                                                </button>
                                            @else
                                                <span class="is-empty">No sessions yet</span>
                                            @endif
                                        </dd>
                                    </div>
                                    <div class="pp-info-dl__row">
                                        <dt>Next appointment</dt>
                                        <dd>
                                            @if ($nextAppointment)
                                                {{ $nextAppointment->date->format('M d, Y') }}
                                                @if ($nextApptTime)
                                                    <span class="pp-field-meta">&nbsp;· {{ $nextApptTime }}</span>
                                                @endif
                                            @else
                                                <span class="is-empty">Not scheduled</span>
                                                <button type="button" class="pp-field-cta" x-on:click="openBookingModal()">
                                                    <x-physio.icon name="calendar-plus" class="pp-icon pp-icon--xs" aria-hidden="true" /> Book now
                                                </button>
                                            @endif
                                        </dd>
                                    </div>
                                    <div class="pp-info-dl__row">
                                        <dt>Active cases</dt>
                                        <dd>
                                            @if ($totalCasesCount > 0)
                                                <button type="button" class="pp-field-action" x-on:click="scrollToCases()">
                                                    {{ $activeCasesCount }}
                                                    @if ($totalCasesCount !== $activeCasesCount)
                                                        <span class="pp-field-meta">&nbsp;/ {{ $totalCasesCount }} total</span>
                                                    @endif
                                                </button>
                                            @else
                                                <span class="is-empty">No cases yet</span>
                                            @endif
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Patient records (always visible, above tabs) --}}
            <div id="section-patient-records" class="pp-card pp-card--records">
                <div class="pp-card-head pp-card-head--records">
                    <div>
                        <p class="pp-section-label">Patient records</p>
                        <p class="pp-section-sub">Open a folder to view and manage records.</p>
                    </div>
                </div>

                @php
                    $recordFolders = [
                        [
                            'href' => $medicalHistoryUrl,
                            'variant' => 'medical',
                            'icon' => 'heart-monitor',
                            'title' => 'Medical History',
                            'count' => $medicalCount > 0
                                ? $medicalCount.' '.($medicalCount === 1 ? 'record' : 'records')
                                : 'Not filled',
                            'filled' => $medicalCount > 0,
                            'desc' => 'Chronic diseases, allergies',
                        ],
                        [
                            'href' => $surgicalHistoryUrl,
                            'variant' => 'surgical',
                            'icon' => 'scissors',
                            'title' => 'Surgical History',
                            'count' => $surgicalCount > 0
                                ? $surgicalCount.' '.($surgicalCount === 1 ? 'record' : 'records')
                                : 'Not filled',
                            'filled' => $surgicalCount > 0,
                            'desc' => 'Past surgeries & dates',
                        ],
                        [
                            'href' => $rehabilitationUrl,
                            'variant' => 'rehab',
                            'icon' => 'activity',
                            'title' => 'Rehabilitation',
                            'count' => $rehabCount > 0
                                ? $rehabCount.' '.($rehabCount === 1 ? 'record' : 'records')
                                : 'Not filled',
                            'filled' => $rehabCount > 0,
                            'desc' => 'Previous rehab records',
                        ],
                        [
                            'href' => $patientFilesUrl,
                            'variant' => 'documents',
                            'icon' => 'files',
                            'title' => 'Documents',
                            'count' => $documentsCount.' '.($documentsCount === 1 ? 'file' : 'files'),
                            'filled' => $documentsCount > 0,
                            'desc' => 'Scans, reports, uploads',
                        ],
                    ];
                @endphp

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

            {{-- Cases (inlined from former patients/cases page) --}}
            <div id="section-cases" class="pp-card" style="margin-bottom:16px;">
                <div class="pp-card-head">
                    <div>
                        <p class="pp-section-label">Cases</p>
                        <p class="pp-section-sub">Injury and rehabilitation episodes for this patient.</p>
                    </div>
                    <button type="button" class="pp-btn-primary" x-on:click="createCaseModalOpen = true; createCaseSubmitting = false; $wire.resetCreateCaseForm()">
                        <x-physio.icon name="plus" class="pp-icon pp-icon--sm" aria-hidden="true" /> New case
                    </button>
                </div>
                <div class="cl-card" style="border:none;box-shadow:none;padding:0;">
                    @include('filament.physio.patients.partials.cases-list-section')
                </div>
            </div>

            {{-- Tab navigation --}}
            <nav class="pp-tabs" role="tablist" aria-label="Patient profile sections">
                <button type="button" role="tab" class="pp-tab" :class="{ 'pp-tab--active': activeTab === 'overview' }" :aria-selected="activeTab === 'overview'" x-on:click="goToTab('overview')">Overview</button>
                <button type="button" role="tab" class="pp-tab" :class="{ 'pp-tab--active': activeTab === 'clinical' }" :aria-selected="activeTab === 'clinical'" x-on:click="goToTab('clinical')">Clinical Intake</button>
                <button type="button" role="tab" class="pp-tab" :class="{ 'pp-tab--active': activeTab === 'insurance' }" :aria-selected="activeTab === 'insurance'" x-on:click="goToTab('insurance')">Insurance &amp; Referral</button>
            </nav>

            {{-- ═══ OVERVIEW TAB ═══ --}}
            <div x-show="activeTab === 'overview'" x-cloak class="pp-tab-panel">

            {{-- ═══ A. Identity & Contact ═══ --}}
            <div id="section-patient-info" class="pp-card">
                @php
                    $portalUser = $patient->user;
                    $portalActivation = $this->portalActivationContext;
                    $portalActivated = $this->portalActivationComplete;
                    $awaitingFirstLogin = $portalUser?->wasProvisionedWithAdminPassword() ?? false;
                    $portalEnabled = ! $portalActivated && ! $awaitingFirstLogin && (
                        $portalUser?->hasPendingActivationToken() === true
                        || ($portalActivation?->lastSentAtIso !== null)
                    );
                @endphp

                <div class="pp-card-head">
                    <div>
                        <p class="pp-section-label">Identity &amp; Contact</p>
                        <p class="pp-section-sub">Portal profile and emergency contact</p>
                    </div>
                    <div class="pp-portal-head-badges">
                        @if ($portalActivated)
                            <span class="pp-portal-badge pp-portal-badge--active" title="Patient has logged into the portal">
                                <span class="pp-portal-badge__dot"></span>
                                Portal active
                            </span>
                        @elseif ($awaitingFirstLogin)
                            <span class="pp-portal-badge pp-portal-badge--pending" title="Admin set password — awaiting first login">
                                <span class="pp-portal-badge__dot"></span>
                                Awaiting first login
                            </span>
                        @elseif ($portalEnabled)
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

                {{-- ── A1. Portal identity (`users` fields) ── --}}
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

                <hr class="pp-divider" style="margin:22px 0 18px;">

                {{-- ── A2. Emergency contact (always therapist-editable) ── --}}
                <div id="section-patient-contact"
                     x-data="{ editing: false }"
                     x-on:contact-details-edit-close.window="editing = false">

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;">
                        <p class="pp-section-label" style="margin:0;">Emergency contact</p>
                        <button type="button" class="pp-btn-edit" x-show="!editing" x-on:click="editing = true">
                            <x-physio.icon name="pencil" class="pp-icon pp-icon--sm" aria-hidden="true" /> Edit
                        </button>
                    </div>

                    {{-- VIEW --}}
                    <div x-show="!editing">
                        @if (! $patient->emergency_contact_name && ! $patient->emergency_contact_relation && ! $patient->family_tel)
                            <div class="pp-section-empty">
                                <x-physio.icon name="phone-off" class="pp-icon pp-icon--empty" aria-hidden="true" />
                                <p class="pp-section-empty-title">No emergency contact recorded</p>
                                <p class="pp-section-empty-sub">Add a contact name, relationship, and phone number.</p>
                            </div>
                        @else
                        <div class="pp-grid-3">
                            <div>
                                <p class="pp-field-label">Contact name</p>
                                <p class="{{ $patient->emergency_contact_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->emergency_contact_name ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="pp-field-label">Relationship</p>
                                <p class="{{ $patient->emergency_contact_relation ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->emergency_contact_relation ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="pp-field-label">Family tel.</p>
                                <p class="{{ $patient->family_tel ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->family_tel ?: '—' }}</p>
                            </div>
                        </div>
                        @endif
                    </div>

                    {{-- EDIT --}}
                    <div x-show="editing" x-cloak>
                        <div class="pp-grid-3">
                            <div>
                                <label class="pp-inp-label" for="pi-emer-name">Contact name</label>
                                <input id="pi-emer-name" type="text" class="pp-inp" wire:model="profileForm_emergency_contact_name" placeholder="Full name">
                                @error('profileForm.emergency_contact_name')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="pp-inp-label" for="pi-emer-relation">Relationship</label>
                                <input id="pi-emer-relation" type="text" class="pp-inp" wire:model="profileForm_emergency_contact_relation" placeholder="e.g. Father, Sibling">
                                @error('profileForm.emergency_contact_relation')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="pp-inp-label" for="pi-fam-tel">Family tel.</label>
                                <input id="pi-fam-tel" type="tel" class="pp-inp" data-lebanon-phone data-wire-model="profileForm_family_tel" placeholder="+961 81 234 567">
                                @error('profileForm.family_tel')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        <div class="pp-form-actions">
                            <button type="button" class="pp-btn-cancel" x-on:click="editing = false; $wire.cancelPatientInfo()">Cancel</button>
                            <button type="button" class="pp-btn-primary" wire:click="savePatientContact" wire:loading.attr="disabled" wire:target="savePatientContact">
                                <x-loading.busy-button wire-target="savePatientContact" idle-label="Save changes" busy-label="Saving…" />
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            </div>{{-- /overview tab --}}

            {{-- ═══ CLINICAL INTAKE TAB ═══ --}}
            <div x-show="activeTab === 'clinical'" x-cloak class="pp-tab-panel">

            {{-- ═══ B. Social & Background ═══ --}}
            <div class="pp-card" id="section-social"
                 x-data="{ editing: false }"
                 x-on:patient-info-edit-close.window="editing = false">

                <div class="pp-card-head">
                    <div>
                        <p class="pp-section-label">Social &amp; Background</p>
                        <p class="pp-section-sub">Fill when clinically relevant</p>
                    </div>
                    <button type="button" class="pp-btn-edit" x-show="!editing" x-on:click="editing = true">
                        <x-physio.icon name="pencil" class="pp-icon pp-icon--sm" aria-hidden="true" /> Edit
                    </button>
                </div>

                {{-- ── VIEW MODE ── --}}
                <div x-show="!editing">
                    <div class="pp-grid-2">
                        <div>
                            <p class="pp-field-label">Profession</p>
                            <p class="{{ $patient->profession ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->profession ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Social status</p>
                            <p class="{{ $patient->marital_status ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->marital_status ? ucfirst((string) $patient->marital_status) : '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Education level</p>
                            <p class="{{ $patient->educational_level ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->educational_level ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">No. of children</p>
                            <p class="{{ $patient->nb_children !== null ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->nb_children !== null ? $patient->nb_children : '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Mother name</p>
                            <p class="{{ $patient->mother_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->mother_name ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Father name</p>
                            <p class="{{ $patient->father_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->father_name ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Date of 1st visit</p>
                            <p class="{{ $patient->first_visit_date ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->first_visit_date?->format('M d, Y') ?? '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Workplace / Employer</p>
                            <p class="{{ $patient->workplace ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->workplace ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Work phone</p>
                            <p class="{{ $patient->work_phone ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->work_phone ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Patient email</p>
                            @if ($patient->user?->email)
                                <p class="pp-field-value">{{ $patient->user->email }}</p>
                            @else
                                <p class="pp-field-empty">—</p>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- ── EDIT MODE ── --}}
                <div x-show="editing" x-cloak>
                    <div class="pp-grid-2">
                        <div>
                            <label class="pp-inp-label" for="so-prof">Profession</label>
                            <input id="so-prof" type="text" class="pp-inp" wire:model="profileForm_profession" placeholder="e.g. Engineer">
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
                        </div>
                        <div>
                            <label class="pp-inp-label" for="so-children">No. of children</label>
                            <input id="so-children" type="number" min="0" class="pp-inp" wire:model="profileForm_nb_children" placeholder="0">
                        </div>
                        <div>
                            <label class="pp-inp-label" for="so-mother">Mother name</label>
                            <input id="so-mother" type="text" class="pp-inp" wire:model="profileForm_mother_name" placeholder="Mother's full name">
                        </div>
                        <div>
                            <label class="pp-inp-label" for="so-father">Father name</label>
                            <input id="so-father" type="text" class="pp-inp" wire:model="profileForm_father_name" placeholder="Father's full name">
                        </div>
                        <div>
                            <label class="pp-inp-label" for="so-first-visit">Date of 1st visit</label>
                            <input id="so-first-visit" type="date" class="pp-inp" wire:model="profileForm_first_visit_date">
                        </div>
                        <div>
                            <label class="pp-inp-label" for="so-workplace">Workplace / Employer</label>
                            <input id="so-workplace" type="text" class="pp-inp" wire:model="profileForm_workplace" placeholder="Company or employer name">
                            @error('profileForm.workplace')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="pp-inp-label" for="so-work-phone">Work phone</label>
                            <input id="so-work-phone" type="tel" class="pp-inp" data-lebanon-phone data-wire-model="profileForm_work_phone" placeholder="+961 81 234 567">
                            @error('profileForm.work_phone')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        @if ($patient->user?->email)
                            <div>
                                <label class="pp-inp-label">Patient email</label>
                                <p class="pp-field-value" style="padding:9px 0 2px;">{{ $patient->user->email }}</p>
                                <p class="pp-notice">Email can only be changed by the patient or admin.</p>
                            </div>
                        @else
                            <div>
                                <label class="pp-inp-label">Patient email</label>
                                <p class="pp-field-empty" style="padding:9px 0 2px;">—</p>
                                <p class="pp-notice">Set email in Portal identity above, or by the patient or admin.</p>
                            </div>
                        @endif
                    </div>

                    <div class="pp-form-actions">
                        <button type="button" class="pp-btn-cancel" x-on:click="editing = false; $wire.cancelPatientInfo()">Cancel</button>
                        <button type="button" class="pp-btn-primary" wire:click="savePatientInfo" wire:loading.attr="disabled" wire:target="savePatientInfo">
                            <x-loading.busy-button wire-target="savePatientInfo" idle-label="Save changes" busy-label="Saving…" />
                        </button>
                    </div>
                </div>
            </div>

            </div>{{-- /clinical tab --}}

            {{-- ═══ INSURANCE & REFERRAL TAB ═══ --}}
            <div x-show="activeTab === 'insurance'" x-cloak class="pp-tab-panel">

            {{-- ═══ C. Insurance ═══ --}}
            <div class="pp-card"
                 x-data="{ editing: false }"
                 x-on:insurance-edit-close.window="editing = false">

                <div class="pp-card-head">
                    <p class="pp-section-label">Insurance</p>
                    <button type="button" class="pp-btn-edit" x-show="!editing" x-on:click="editing = true">
                        <x-physio.icon name="pencil" class="pp-icon pp-icon--sm" aria-hidden="true" /> Edit
                    </button>
                </div>

                {{-- VIEW --}}
                <div x-show="!editing">
                    @if (! $patient->insurance_provider && ! $patient->insurance_holder_name && ! $patient->insurance_phone)
                        <div class="pp-section-empty">
                            <x-physio.icon name="shield-off" class="pp-icon pp-icon--empty" aria-hidden="true" />
                            <p class="pp-section-empty-title">No insurance on file</p>
                            <p class="pp-section-empty-sub">Add provider and policy details when available.</p>
                        </div>
                    @else
                    <div class="pp-grid-3">
                        <div>
                            <p class="pp-field-label">Insurance provider</p>
                            <p class="{{ $patient->insurance_provider ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->insurance_provider ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Holder name</p>
                            <p class="{{ $patient->insurance_holder_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->insurance_holder_name ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Insurance tel.</p>
                            <p class="{{ $patient->insurance_phone ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->insurance_phone ?: '—' }}</p>
                        </div>
                    </div>
                    @endif
                </div>

                {{-- EDIT --}}
                <div x-show="editing" x-cloak>
                    <div class="pp-grid-3">
                        <div>
                            <label class="pp-inp-label" for="ins-provider">Insurance provider</label>
                            <input id="ins-provider" type="text" class="pp-inp" wire:model="profileForm_insurance_provider" placeholder="e.g. NSSF, Allianz, AXA">
                            @error('profileForm.insurance_provider')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="pp-inp-label" for="ins-holder">Holder name</label>
                            <input id="ins-holder" type="text" class="pp-inp" wire:model="profileForm_insurance_holder_name" placeholder="Full name on policy">
                            @error('profileForm.insurance_holder_name')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="pp-inp-label" for="ins-phone">Insurance tel.</label>
                            <input id="ins-phone" type="tel" class="pp-inp" data-lebanon-phone data-wire-model="profileForm_insurance_phone" placeholder="+961 81 234 567">
                            @error('profileForm.insurance_phone')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="pp-form-actions">
                        <button type="button" class="pp-btn-cancel" x-on:click="editing = false">Cancel</button>
                        <button type="button" class="pp-btn-primary" wire:click="saveInsurance" wire:loading.attr="disabled" wire:target="saveInsurance">
                            <x-loading.busy-button wire-target="saveInsurance" idle-label="Save changes" busy-label="Saving…" />
                        </button>
                    </div>
                </div>
            </div>

            {{-- ═══ D. Referral & Clinical Intake ═══ --}}
            <div class="pp-card">
                <div class="pp-card-head">
                    <p class="pp-section-label">Referral &amp; Clinical Intake</p>
                    @if (! $this->editingReferral)
                        <button type="button" class="pp-btn-edit" wire:click="editReferral">
                            <x-physio.icon name="pencil" class="pp-icon pp-icon--sm" aria-hidden="true" /> Edit
                        </button>
                    @endif
                </div>

                @if (! $this->editingReferral)
                    {{-- ── VIEW ── --}}
                    <div class="pp-grid-2" style="margin-bottom:16px;">
                        <div>
                            <p class="pp-field-label">Referred by Dr.</p>
                            <p class="{{ $patient->reffered_by ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->reffered_by ?? '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Date of referral</p>
                            <p class="{{ $patient->referred_date ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->referred_date?->format('M d, Y') ?? '—' }}</p>
                        </div>
                    </div>

                    <hr class="pp-divider">
                    <p class="pp-section-label" style="margin-bottom:14px;">Reason for referral</p>

                    <div style="margin-bottom:14px;">
                        <p class="pp-field-label">CC — Chief complaint (current condition)</p>
                        <p class="{{ $patient->note ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.6;">{{ $patient->note ?: '—' }}</p>
                    </div>

                    <div style="margin-bottom:14px;">
                        <p class="pp-field-label">PMH — Past medical history</p>
                        <p class="{{ $patient->pmh ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.6;">{{ $patient->pmh ?: '—' }}</p>
                    </div>

                    <div style="margin-bottom:14px;">
                        <p class="pp-field-label">FH — Family history</p>
                        <p class="{{ $patient->family_history ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.6;">{{ $patient->family_history ?: '—' }}</p>
                    </div>

                    <div style="margin-bottom:16px;">
                        <p class="pp-field-label">GHS — General health status</p>
                        <p class="{{ $patient->general_health_status ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.6;">{{ $patient->general_health_status ?: '—' }}</p>
                    </div>

                    <hr class="pp-divider">
                    <div>
                        <p class="pp-field-label">Diagnosis</p>
                        <p class="{{ $patient->diagnosis ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.6;">{{ $patient->diagnosis ?? '—' }}</p>
                    </div>

                @else
                    {{-- ── EDIT ── --}}
                    <div class="pp-grid-2" style="margin-bottom:16px;">
                        <div>
                            <label class="pp-inp-label" for="rf-referred">Referred by Dr.</label>
                            <input id="rf-referred" type="text" class="pp-inp" wire:model="profileForm_reffered_by" placeholder="Dr. name">
                            @error('profileForm.reffered_by')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="pp-inp-label" for="rf-date">Date of referral</label>
                            <input id="rf-date" type="date" class="pp-inp" wire:model="profileForm_referred_date">
                            @error('profileForm.referred_date')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <p class="pp-section-label" style="margin-bottom:14px;">Reason for referral</p>

                    <div style="margin-bottom:14px;">
                        <label class="pp-inp-label" for="rf-cc">CC — Chief complaint (current condition)</label>
                        <textarea id="rf-cc" rows="3" class="pp-inp" wire:model="profileForm_note" placeholder="Describe the patient's main complaint…"></textarea>
                        @error('profileForm.note')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    </div>

                    <div style="margin-bottom:14px;">
                        <label class="pp-inp-label" for="rf-pmh">PMH — Past medical history</label>
                        <textarea id="rf-pmh" rows="3" class="pp-inp" wire:model="profileForm_pmh" placeholder="Previous conditions, illnesses, hospitalizations…"></textarea>
                        @error('profileForm.pmh')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    </div>

                    <div style="margin-bottom:14px;">
                        <label class="pp-inp-label" for="rf-fh">FH — Family history</label>
                        <textarea id="rf-fh" rows="2" class="pp-inp" wire:model="profileForm_family_history" placeholder="Relevant family medical history…"></textarea>
                        @error('profileForm.family_history')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    </div>

                    <div style="margin-bottom:16px;">
                        <label class="pp-inp-label" for="rf-ghs">GHS — General health status</label>
                        <textarea id="rf-ghs" rows="2" class="pp-inp" wire:model="profileForm_general_health_status" placeholder="Smoking, alcohol use, chronic conditions summary…"></textarea>
                        @error('profileForm.general_health_status')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    </div>

                    <hr class="pp-divider">

                    <div style="margin-bottom:14px;">
                        <label class="pp-inp-label" for="rf-dx">Diagnosis</label>
                        <textarea id="rf-dx" rows="3" class="pp-inp" wire:model="profileForm_diagnosis" placeholder="Clinical diagnosis…"></textarea>
                        @error('profileForm.diagnosis')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    </div>

                    <div class="pp-form-actions">
                        <button type="button" class="pp-btn-cancel" wire:click="cancelReferral">Cancel</button>
                        <button type="button" class="pp-btn-primary" wire:click="saveReferral" wire:loading.attr="disabled" wire:target="saveReferral">
                            <x-loading.busy-button wire-target="saveReferral" idle-label="Save changes" busy-label="Saving…" />
                        </button>
                    </div>
                @endif
            </div>

            </div>{{-- /insurance tab --}}

            {{-- ═══ CLINICAL INTAKE TAB (continued) ═══ --}}
            <div x-show="activeTab === 'clinical'" x-cloak class="pp-tab-panel">

            {{-- ═══ D2. Activities ═══ --}}
            <div class="pp-card"
                 x-data="{ editing: false }"
                 x-on:activities-edit-close.window="editing = false">
                <div class="pp-card-head">
                    <p class="pp-section-label">Activities</p>
                    <button type="button" class="pp-btn-edit" x-show="!editing" x-on:click="editing = true">
                        <x-physio.icon name="pencil" class="pp-icon pp-icon--sm" aria-hidden="true" /> Edit
                    </button>
                </div>

                {{-- VIEW --}}
                <div x-show="!editing">
                    <div class="pp-grid-3">
                        <div>
                            <p class="pp-field-label">Personal activities</p>
                            <p class="{{ $patient->activities_personal ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.55;">{{ $patient->activities_personal ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Occupational / Work activities</p>
                            <p class="{{ $patient->activities_work ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.55;">{{ $patient->activities_work ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Assistive / Adaptive devices</p>
                            <p class="{{ $patient->activities_devices ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.55;">{{ $patient->activities_devices ?: '—' }}</p>
                        </div>
                    </div>
                </div>

                {{-- EDIT --}}
                <div x-show="editing" x-cloak>
                    <div class="pp-grid-3">
                        <div>
                            <label class="pp-inp-label" for="act-personal">Personal activities</label>
                            <textarea id="act-personal" rows="3" class="pp-inp" wire:model="profileForm_activities_personal" placeholder="Daily living activities, hobbies, sports…"></textarea>
                            @error('profileForm.activities_personal')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="pp-inp-label" for="act-work">Occupational / Work activities</label>
                            <textarea id="act-work" rows="3" class="pp-inp" wire:model="profileForm_activities_work" placeholder="Job tasks, physical demands, posture…"></textarea>
                            @error('profileForm.activities_work')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="pp-inp-label" for="act-devices">Assistive / Adaptive devices</label>
                            <textarea id="act-devices" rows="3" class="pp-inp" wire:model="profileForm_activities_devices" placeholder="Cane, wheelchair, orthotics, hearing aid…"></textarea>
                            @error('profileForm.activities_devices')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="pp-form-actions">
                        <button type="button" class="pp-btn-cancel" x-on:click="editing = false">Cancel</button>
                        <button type="button" class="pp-btn-primary" wire:click="saveActivities" wire:loading.attr="disabled" wire:target="saveActivities">
                            <x-loading.busy-button wire-target="saveActivities" idle-label="Save changes" busy-label="Saving…" />
                        </button>
                    </div>
                </div>
            </div>

            {{-- ═══ E. Medication / Antecedents ═══ --}}
            <div class="pp-card">
                <div class="pp-card-head">
                    <p class="pp-section-label">Medication / Antecedents</p>
                    @if (! $this->showAddMedication)
                        <button type="button" class="pp-btn-edit" wire:click="showAddMedicationForm">
                            <x-physio.icon name="plus" class="pp-icon pp-icon--sm" aria-hidden="true" /> Add
                        </button>
                    @endif
                </div>

                <div class="overflow-x-auto -mx-4 md:mx-0">
                <table class="pp-table">
                    <thead>
                        <tr>
                            <th style="width:28px;padding-left:0;">#</th>
                            <th>Medicine</th>
                            <th>Start date</th>
                            <th>End date</th>
                            <th>Dose / freq.</th>
                            <th>Comments</th>
                            <th style="width:100px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->medications as $index => $medication)
                            @if ($this->editingMedicationId === $medication->id)
                                <tr style="border-bottom:1px solid #f3f4f6; background:#f9fafb;">
                                    <td style="padding:8px 8px 8px 0; font-size:12px; color:#9ca3af;">{{ $index + 1 }}</td>
                                    <td style="padding:8px;">
                                        <input type="text" wire:model="medEditForm_name" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                        @error('medEditForm_name')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                    </td>
                                    <td style="padding:8px;">
                                        <input type="date" wire:model="medEditForm_start_date" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                        @error('medEditForm_start_date')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                    </td>
                                    <td style="padding:8px;">
                                        <input type="date" wire:model="medEditForm_end_date" placeholder="End date (optional)" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                        @error('medEditForm_end_date')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                    </td>
                                    <td style="padding:8px;">
                                        <input type="text" wire:model="medEditForm_dosage" placeholder="e.g. 500mg twice daily" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                        @error('medEditForm_dosage')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                    </td>
                                    <td class="hidden md:table-cell" style="padding:8px;">
                                        <input type="text" wire:model="medEditForm_frequency" placeholder="Allergic to..." style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                        @error('medEditForm_frequency')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                    </td>
                                    <td style="padding:8px;">
                                        <div style="display:flex; gap:6px;">
                                            <button type="button"
                                                    wire:click="updateMedication"
                                                    wire:loading.attr="disabled"
                                                    wire:target="updateMedication"
                                                    style="font-size:11px; color:#ffffff; background:#207FBF; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">
                                                <x-loading.busy-button wire-target="updateMedication" idle-label="Save" busy-label="Saving…" />
                                            </button>
                                            <button type="button" wire:click="cancelEditMedication" wire:loading.attr="disabled" wire:target="updateMedication" style="font-size:11px; color:#6b7280; background:none; border:none; cursor:pointer;">Cancel</button>
                                        </div>
                                    </td>
                                </tr>
                            @elseif ($this->deletingMedicationId === $medication->id)
                                <tr style="border-bottom:1px solid #f3f4f6; background:#fef2f2;">
                                    <td colspan="6" style="padding:12px 8px;">
                                        <p style="font-size:13px; color:#dc2626;">
                                            Are you sure you want to delete
                                            <strong>{{ $medication->medicationm_name }}</strong>?
                                            This cannot be undone.
                                        </p>
                                    </td>
                                    <td style="padding:8px;">
                                        <div style="display:flex; gap:6px;">
                                            <button type="button"
                                                    wire:click="deleteMedication"
                                                    wire:loading.attr="disabled"
                                                    wire:target="deleteMedication"
                                                    style="font-size:11px; color:#ffffff; background:#dc2626; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">
                                                <x-loading.busy-button wire-target="deleteMedication" idle-label="Delete" busy-label="Deleting…" />
                                            </button>
                                            <button type="button" wire:click="cancelDeleteMedication" wire:loading.attr="disabled" wire:target="deleteMedication" style="font-size:11px; color:#6b7280; background:none; border:none; cursor:pointer;">Cancel</button>
                                        </div>
                                    </td>
                                </tr>
                            @else
                                <tr style="border-bottom:1px solid #f3f4f6;">
                                    <td style="padding:10px 8px 10px 0; font-size:12px; color:#9ca3af;">{{ $index + 1 }}</td>
                                    <td style="padding:10px 8px; font-size:13px; font-weight:500; color:#111827;">{{ $medication->medicationm_name }}</td>
                                    <td style="padding:10px 8px; font-size:13px; color:#374151;">{{ $medication->start_date?->format('M d, Y') ?? '—' }}</td>
                                    <td style="padding:10px 8px; font-size:13px; color:{{ $medication->end_date ? '#374151' : '#9ca3af' }};">
                                        @if ($medication->end_date)
                                            {{ $medication->end_date->format('M d, Y') }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td style="padding:10px 8px; font-size:13px; color:#374151;">
                                        {{ $medication->dosage ?? '—' }}
                                        @if ($medication->frequency)
                                            · {{ $medication->frequency }}
                                        @endif
                                    </td>
                                    <td class="hidden md:table-cell" style="padding:10px 8px; font-size:13px; color:#374151;">—</td>
                                    <td style="padding:10px 8px;">
                                        <div style="display:flex; gap:8px;">
                                            <button type="button" wire:click="editMedication({{ (int) $medication->id }})" style="font-size:11px; color:#207FBF; background:none; border:none; cursor:pointer;">Edit</button>
                                            <button type="button" wire:click="confirmDeleteMedication({{ (int) $medication->id }})" style="font-size:11px; color:#dc2626; background:none; border:none; cursor:pointer;">Delete</button>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            @if (! $this->showAddMedication)
                                <tr>
                                    <td colspan="7" style="padding:20px 0; text-align:center; font-size:12px; color:#9ca3af;">No medication records yet.</td>
                                </tr>
                            @endif
                        @endforelse

                        @if ($this->showAddMedication)
                            <tr style="border-bottom:1px solid #f3f4f6; background:#f0f9ff;">
                                <td style="padding:8px 8px 8px 0; font-size:12px; color:#9ca3af;">{{ $this->medications->count() + 1 }}</td>
                                <td style="padding:8px;">
                                    <input type="text" wire:model="medForm_name" placeholder="Medicine name *" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                    @error('medForm_name')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                </td>
                                <td style="padding:8px;">
                                    <input type="date" wire:model="medForm_start_date" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                    @error('medForm_start_date')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                </td>
                                <td style="padding:8px;">
                                    <input type="date" wire:model="medForm_end_date" placeholder="End date (optional)" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                    @error('medForm_end_date')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                </td>
                                <td style="padding:8px;">
                                    <input type="text" wire:model="medForm_dosage" placeholder="e.g. 500mg twice daily" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                    @error('medForm_dosage')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                </td>
                                <td class="hidden md:table-cell" style="padding:8px;">
                                    <input type="text" wire:model="medForm_frequency" placeholder="Allergic to..." style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                    @error('medForm_frequency')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                </td>
                                <td style="padding:8px;">
                                    <div style="display:flex; gap:6px;">
                                        <button type="button"
                                                wire:click="saveMedication"
                                                wire:loading.attr="disabled"
                                                wire:target="saveMedication"
                                                style="font-size:11px; color:#ffffff; background:#207FBF; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">
                                            <x-loading.busy-button wire-target="saveMedication" idle-label="Save" busy-label="Saving…" />
                                        </button>
                                        <button type="button" wire:click="cancelAddMedication" wire:loading.attr="disabled" wire:target="saveMedication" style="font-size:11px; color:#6b7280; background:none; border:none; cursor:pointer;">Cancel</button>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
                </div>
            </div>

            {{-- ═══ E2. Clinical note ═══ --}}
            <div class="pp-card">
                <div class="pp-card-head">
                    <p class="pp-section-label">Note</p>
                    @if (! $this->editingNote)
                        <button type="button" class="pp-btn-edit" wire:click="editNote">
                            <x-physio.icon name="pencil" class="pp-icon pp-icon--sm" aria-hidden="true" /> Edit
                        </button>
                    @endif
                </div>

                @if (! $this->editingNote)
                    <p class="{{ $patient->clinical_note ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.6;margin:0;">
                        {{ $patient->clinical_note ?: 'No clinical note yet.' }}
                    </p>
                @else
                    <div>
                        <label class="pp-inp-label" for="clinical-note">Clinical note</label>
                        <textarea
                            id="clinical-note"
                            rows="5"
                            class="pp-inp"
                            wire:model="profileForm_clinical_note"
                            placeholder="General clinical observations, reminders, or context for this patient…"
                        ></textarea>
                        @error('profileForm.clinical_note')
                            <p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="pp-form-actions">
                        <button type="button" class="pp-btn-cancel" wire:click="cancelNote">Cancel</button>
                        <button type="button" class="pp-btn-primary" wire:click="saveNote" wire:loading.attr="disabled" wire:target="saveNote">
                            <x-loading.busy-button wire-target="saveNote" idle-label="Save changes" busy-label="Saving…" />
                        </button>
                    </div>
                @endif
            </div>

            </div>{{-- /clinical tab --}}

        @endif

        @include('filament.physio.patients.partials.create-case-modal')
        @include('filament.physio.patients.partials.edit-case-modal')
        @include('filament.physio.patients.partials.delete-patient-confirm-modal')
        @include('filament.physio.patients.partials.guardian-handoff-confirm-modal')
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
