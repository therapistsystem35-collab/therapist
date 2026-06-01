@php
    $patient = $this->patient;
@endphp
<x-filament::page>
    @include('filament.physio.patients._responsive-utils')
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
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css"
    >

    <style>
        /* ── page shell ── */
        .pp-page { background: #f9fafb; min-height: 100vh; padding: 24px 32px; }
        /* ── top header ── */
        .pp-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 8px; }
        /* ── cards ── */
        .pp-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px 24px; margin-bottom: 12px; }
        .pp-card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 18px; flex-wrap: wrap; }
        /* ── section typography ── */
        .pp-section-label { font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #9CA3AF; margin: 0; }
        .pp-section-sub { font-size: 12px; color: #b0b7c3; margin: 3px 0 0; }
        /* ── field display ── */
        .pp-field-label { font-size: 10px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #b0b7c3; margin-bottom: 3px; }
        .pp-field-value { font-size: 14px; color: #111827; font-weight: 400; line-height: 1.45; }
        .pp-field-empty { font-size: 14px; color: #d1d5db; }
        /* ── badges ── */
        .pp-avatar { width: 44px; height: 44px; border-radius: 50%; background: #dbeafe; color: #1d4ed8; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; flex-shrink: 0; letter-spacing: .02em; }
        .pp-meta-tag { font-size: 12px; background: #f3f4f6; border: 1px solid #e5e7eb; border-radius: 99px; padding: 3px 11px; color: #374151; white-space: nowrap; }
        .pp-badge-active { font-size: 11px; font-weight: 600; background: #d1fae5; color: #065f46; border-radius: 99px; padding: 3px 10px; display: inline-flex; align-items: center; gap: 5px; }
        .pp-badge-inactive { font-size: 11px; font-weight: 600; background: #f3f4f6; color: #6b7280; border-radius: 99px; padding: 3px 10px; display: inline-flex; align-items: center; gap: 5px; }
        /* ── buttons ── */
        .pp-btn-primary { font-size: 13px; font-weight: 500; background: #1d4ed8; color: #fff; border: none; border-radius: 8px; padding: 8px 18px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: background .15s; }
        .pp-btn-primary:hover { background: #1e40af; }
        .pp-btn-secondary { font-size: 13px; color: #374151; background: #fff; border: 1px solid #d1d5db; border-radius: 8px; padding: 7px 14px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: background .15s; }
        .pp-btn-secondary:hover { background: #f9fafb; }
        .pp-btn-link { font-size: 13px; color: #6b7280; background: none; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; padding: 0; }
        .pp-btn-link:hover { color: #374151; }
        .pp-btn-edit { font-size: 12px; font-weight: 500; color: #4b5563; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 7px; padding: 5px 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; transition: background .12s; }
        .pp-btn-edit:hover { background: #f3f4f6; }
        .pp-btn-cancel { font-size: 13px; color: #6b7280; background: none; border: 1px solid #e5e7eb; border-radius: 8px; padding: 7px 14px; cursor: pointer; }
        .pp-btn-cancel:hover { background: #f9fafb; }
        /* ── grids ── */
        .pp-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px 32px; }
        .pp-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 14px 24px; }
        /* ── stat strip ── */
        .pp-stat-tile { background: #f9fafb; border-radius: 10px; padding: 14px 18px; border: 1px solid #f3f4f6; }
        .pp-stat-label { font-size: 10px; font-weight: 700; color: #b0b7c3; text-transform: uppercase; letter-spacing: .07em; margin: 0 0 6px; }
        .pp-stat-value { font-size: 15px; font-weight: 600; color: #111827; margin: 0; }
        /* ── misc ── */
        .pp-divider { border: none; border-top: 1px solid #f3f4f6; margin: 18px 0; }
        .pp-more-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
        /* ── folder cards ── */
        .pp-folder-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        .pp-folder { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 18px; cursor: pointer; transition: box-shadow .12s, background .1s; text-decoration: none; color: inherit; display: block; width: 100%; text-align: left; }
        .pp-folder:hover { background: #f9fafb; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .pp-folder-icon { width: 38px; height: 38px; border-radius: 9px; display: flex; align-items: center; justify-content: center; margin-bottom: 12px; font-size: 20px; }
        /* ── form inputs ── */
        .pp-inp { width: 100%; border: 1px solid #e5e7eb; border-radius: 8px; padding: 9px 12px; font-size: 13px; color: #111827; background: #fff; outline: none; box-sizing: border-box; transition: border-color .15s, box-shadow .15s; }
        .pp-inp:focus { border-color: #1d4ed8; box-shadow: 0 0 0 3px rgba(29,78,216,.1); }
        .pp-inp-label { display: block; font-size: 11px; font-weight: 500; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 5px; }
        /* ── table ── */
        .pp-table { width: 100%; border-collapse: collapse; }
        .pp-table th { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #b0b7c3; padding: 8px 12px; text-align: left; border-bottom: 1px solid #f3f4f6; background: #fafafa; }
        .pp-table td { font-size: 13px; padding: 11px 12px; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
        .pp-table tr:last-child td { border-bottom: none; }
        .pp-table tr:hover td { background: #f9fafb; }
        /* ── form action row ── */
        .pp-form-actions { display: flex; justify-content: flex-end; align-items: center; gap: 10px; margin-top: 20px; padding-top: 16px; border-top: 1px solid #f3f4f6; }
        /* ── notice banner ── */
        .pp-notice { font-size: 11px; color: #9ca3af; background: #f9fafb; border: 1px solid #f3f4f6; border-radius: 6px; padding: 6px 10px; margin-top: 6px; }
        /* ── responsive ── */
        @media (max-width: 768px) {
            .pp-page { padding: 14px 16px; }
            .pp-grid-2, .pp-grid-3 { grid-template-columns: 1fr; }
            .pp-folder-grid { grid-template-columns: 1fr 1fr; }
            .pp-header { flex-direction: column; align-items: stretch; gap: 12px; }
            .pp-stat-tile { padding: 12px 14px; }
        }
        @media (max-width: 480px) { .pp-folder-grid { grid-template-columns: 1fr; } }
    </style>

    <div
        class="patients-page page-container pp-page p-4! md:px-8! md:py-6!"
        x-data="{
            patientInfoToast: false,
            patientInfoToastMsg: '',
            createCaseModalOpen: false,
            createCaseSubmitting: false,
            deletePatientModalOpen: false,
            deletePatientSubmitting: false,
            deletePatientConfirmText: '',
            exportModalOpen: false,
            exportSubmitting: false,
            openExportModal() {
                if (this.exportSubmitting) return;
                this.exportModalOpen = true;
                $wire.resetExportForm();
            },
            openDeletePatientModal() {
                if (this.deletePatientSubmitting) return;
                this.deletePatientConfirmText = '';
                $wire.prepareDeletePatientModal().then(() => {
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
        @notify.window="patientInfoToastMsg = $event.detail.message || ''; patientInfoToast = true; clearTimeout(window.__piToastT); window.__piToastT = setTimeout(() => { patientInfoToast = false }, 3000)"
        x-on:close-create-case-modal.window="createCaseModalOpen = false; createCaseSubmitting = false"
        x-on:close-export-modal.window="exportModalOpen = false; exportSubmitting = false"
        x-effect="document.body.style.overflow = (createCaseModalOpen || deletePatientModalOpen || exportModalOpen) ? 'hidden' : ''"
    >
        @if ($patient)
            @php
                $cases = $this->cases;
                $injuryIds = $cases->pluck('id')->filter()->values();
                $natRead = $patient->nationality;
                $natDisplay = match ($natRead) {
                    'L' => 'L',
                    'Syr' => 'Syr.',
                    'Pal' => 'Pal.',
                    null, '' => null,
                    default => $natRead,
                };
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
                $clinicalNotesUrl = \Filament\Facades\Filament::getUrl().'/patients/assessments?patient_id='.rawurlencode($this->encryptedPatientId);
                $ageYrs = $patient->user?->date_of_birth && $patient->age > 0 ? $patient->age.' yrs' : null;

                $medicalHistoryUrl = \App\Filament\Physio\Patients\Pages\PatientMedicalHistory::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $surgicalHistoryUrl = \App\Filament\Physio\Patients\Pages\PatientSurgicalHistory::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $rehabilitationUrl = \App\Filament\Physio\Patients\Pages\PatientRehabilitation::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $patientFilesUrl = \App\Filament\Physio\Patients\Pages\PatientFiles::getUrl(['patient_id' => $this->encryptedPatientId], panel: 'physio');
                $appointmentsUrl = \App\Filament\Physio\Pages\Appointments::getUrl(panel: 'physio');
                $patientsListUrl = \App\Filament\Physio\Pages\PatientsList::getUrl(panel: 'physio');
            @endphp

            <div
                x-show="patientInfoToast"
                x-cloak
                style="position: fixed; top: 1rem; right: 1rem; z-index: 9999; background-color: #16a34a; color: #ffffff; border-radius: 0.5rem; padding: 0.75rem 1rem; font-size: 0.875rem; line-height: 1.25rem; box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1);"
                x-text="patientInfoToastMsg"
            ></div>

            {{-- breadcrumb --}}
            <nav style="font-size:12px;color:#9ca3af;margin-bottom:16px;">
                <a href="{{ $patientsListUrl }}" style="color:#9ca3af;text-decoration:none;" onmouseover="this.style.color='#374151'" onmouseout="this.style.color='#9ca3af'">Patients</a>
                <span style="margin:0 6px;color:#d1d5db;">›</span>
                <span style="color:#374151;">{{ $patient->fullName() }}</span>
            </nav>

            {{-- header row --}}
            <div class="pp-header" style="margin-bottom:6px;">
                <div style="display:flex;align-items:center;gap:14px;min-width:0;">
                    <div class="pp-avatar" aria-hidden="true">{{ strtoupper($patient->initials()) }}</div>
                    <div style="min-width:0;">
                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <span style="font-size:21px;font-weight:700;color:#111827;line-height:1.2;">{{ $patient->fullName() }}</span>
                            @if ($patient->is_active)
                                <span class="pp-badge-active">
                                    <span style="width:6px;height:6px;background:#059669;border-radius:50%;display:inline-block;"></span>
                                    Active
                                </span>
                            @else
                                <span class="pp-badge-inactive">
                                    <span style="width:6px;height:6px;background:#9ca3af;border-radius:50%;display:inline-block;"></span>
                                    Inactive
                                </span>
                            @endif
                        </div>
                        <div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap;align-items:center;">
                            <span class="pp-meta-tag" style="font-weight:600;">{{ $patient->file_no }}</span>
                            @if ($ageYrs)<span class="pp-meta-tag">{{ $ageYrs }}</span>@endif
                            @if ($genderFull)<span class="pp-meta-tag">{{ $genderFull }}</span>@endif
                            @if ($patient->phone)<span class="pp-meta-tag">{{ $patient->phone }}</span>@endif
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <button type="button" class="pp-btn-secondary" wire:click="openBookingPanel" wire:loading.attr="disabled" wire:target="openBookingPanel">
                        <i class="ti ti-calendar-event" style="font-size:14px;" aria-hidden="true"></i> Schedule
                    </button>
                    <button type="button" class="pp-btn-primary" x-on:click="createCaseModalOpen = true; createCaseSubmitting = false; $wire.resetCreateCaseForm()">
                        <i class="ti ti-plus" style="font-size:14px;" aria-hidden="true"></i> New case
                    </button>
                </div>
            </div>

            {{-- secondary actions --}}
            <div class="pp-more-actions">
                <button type="button" class="pp-btn-link" x-on:click="openExportModal()">
                    <i class="ti ti-download" style="font-size:14px;" aria-hidden="true"></i> Export record
                </button>
                <button type="button" class="pp-btn-link" style="color:#dc2626;" x-on:click="openDeletePatientModal()">
                    <i class="ti ti-trash" style="font-size:14px;" aria-hidden="true"></i> Delete patient
                </button>
            </div>

            {{-- stat strip --}}
            <div class="pp-grid-3" style="margin-bottom:16px;">
                <div class="pp-stat-tile">
                    <p class="pp-stat-label">Last session</p>
                    <p class="pp-stat-value">{{ $lastSession?->session_date?->format('M d, Y') ?? '—' }}</p>
                </div>
                <div class="pp-stat-tile">
                    <p class="pp-stat-label">Next appointment</p>
                    <p class="pp-stat-value">{{ $nextAppointment?->date?->format('M d, Y') ?? '—' }}</p>
                </div>
                <div class="pp-stat-tile">
                    <p class="pp-stat-label">Quick actions</p>
                    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:2px;">
                        <a href="{{ $clinicalNotesUrl }}" class="pp-btn-secondary" style="font-size:11px;padding:4px 10px;text-decoration:none;">
                            <i class="ti ti-notes" style="font-size:12px;" aria-hidden="true"></i> Add note
                        </a>
                        <a href="{{ $patientFilesUrl }}" class="pp-btn-secondary" style="font-size:11px;padding:4px 10px;text-decoration:none;">
                            <i class="ti ti-upload" style="font-size:12px;" aria-hidden="true"></i> Upload file
                        </a>
                        <button type="button" class="pp-btn-secondary" style="font-size:11px;padding:4px 10px;" wire:click="openBookingPanel">
                            <i class="ti ti-calendar-plus" style="font-size:12px;" aria-hidden="true"></i> Schedule
                        </button>
                    </div>
                </div>
            </div>

            {{-- ═══ A. Identity & Contact ═══ --}}
            <div id="section-patient-info" class="pp-card"
                 x-data="{ editing: false, emerName: '', emerRelation: '' }"
                 x-on:notify.window="if ($event.detail.message === 'Patient info saved successfully.') editing = false">

                <div class="pp-card-head">
                    <p class="pp-section-label">Identity &amp; Contact</p>
                    <button type="button" class="pp-btn-edit" x-show="!editing" x-on:click="editing = true">
                        <i class="ti ti-pencil" style="font-size:13px;" aria-hidden="true"></i> Edit
                    </button>
                </div>

                {{-- ── VIEW MODE ── --}}
                <div x-show="!editing">
                    <div class="pp-grid-2">
                        <div>
                            <p class="pp-field-label">First name</p>
                            <p class="{{ $patient->user?->first_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->user?->first_name ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Last name</p>
                            <p class="{{ $patient->user?->last_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->user?->last_name ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Middle name</p>
                            <p class="{{ $patient->user?->middle_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->user?->middle_name ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Nationality</p>
                            <p class="{{ ($natDisplay ?? '') !== '' ? 'pp-field-value' : 'pp-field-empty' }}">{{ ($natDisplay ?? '') !== '' ? $natDisplay : '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Gender</p>
                            <p class="{{ $genderFull ? 'pp-field-value' : 'pp-field-empty' }}">{{ $genderFull ?? '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Blood type</p>
                            <p class="{{ $patient->blood_type ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->blood_type ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Date of birth</p>
                            <p class="{{ $patient->user?->date_of_birth ? 'pp-field-value' : 'pp-field-empty' }}">
                                @if ($patient->user?->date_of_birth)
                                    {{ $patient->user->date_of_birth->format('M d, Y') }}@if($ageYrs) &middot; {{ $ageYrs }}@endif
                                @else
                                    —
                                @endif
                            </p>
                        </div>
                        <div>
                            <p class="pp-field-label">Tel.</p>
                            <p class="{{ $patient->phone ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->phone ?: '—' }}</p>
                        </div>
                        <div style="grid-column:1/-1;">
                            <p class="pp-field-label">Address <span style="font-size:10px;font-weight:400;color:#d1d5db;">(Town · District / Caza · Street · Building · Floor)</span></p>
                            <p class="{{ $patient->address ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.55;">{{ $patient->address ?: '—' }}</p>
                        </div>
                    </div>
                    <hr class="pp-divider" style="margin:18px 0 14px;">
                    <p class="pp-section-label" style="margin-bottom:12px;">Emergency contact</p>
                    <div class="pp-grid-3">
                        <div>
                            <p class="pp-field-label">Contact name</p>
                            <p class="pp-field-value" x-show="emerName" x-text="emerName" style="margin:0;"></p>
                            <p class="pp-field-empty" x-show="!emerName">—</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Relationship</p>
                            <p class="pp-field-value" x-show="emerRelation" x-text="emerRelation" style="margin:0;"></p>
                            <p class="pp-field-empty" x-show="!emerRelation">—</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Family tel.</p>
                            <p class="{{ $patient->family_tel ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->family_tel ?: '—' }}</p>
                        </div>
                    </div>
                </div>

                {{-- ── EDIT MODE ── --}}
                <div x-show="editing" x-cloak>
                    <div class="pp-grid-2">
                        <div>
                            <label class="pp-inp-label" for="pi-first">First name <span style="color:#dc2626;">*</span></label>
                            <input id="pi-first" type="text" class="pp-inp" wire:model="profileForm_first_name" placeholder="First name">
                            @error('profileForm.first_name')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="pp-inp-label" for="pi-last">Last name <span style="color:#dc2626;">*</span></label>
                            <input id="pi-last" type="text" class="pp-inp" wire:model="profileForm_last_name" placeholder="Last name">
                            @error('profileForm.last_name')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div style="grid-column:1/-1;">
                            <label class="pp-inp-label" for="pi-middle">Middle name</label>
                            <input id="pi-middle" type="text" class="pp-inp" wire:model="profileForm_middle_name" placeholder="Middle name (optional)">
                        </div>
                        <div>
                            <label class="pp-inp-label" for="pi-nationality">Nationality</label>
                            <select id="pi-nationality" class="pp-inp" wire:model.live="profileForm_nationality">
                                <option value="">— Select —</option>
                                <option value="L">L</option>
                                <option value="Syr">Syr.</option>
                                <option value="Pal">Pal.</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="pp-inp-label" for="pi-gender">Gender <span style="color:#dc2626;">*</span></label>
                            <select id="pi-gender" class="pp-inp" wire:model="profileForm_gender">
                                <option value="">— Select —</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                                <option value="other">Other</option>
                            </select>
                            @error('profileForm.gender')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="pp-inp-label" for="pi-blood-type">Blood type</label>
                            <select id="pi-blood-type" class="pp-inp" wire:model="form_blood_type">
                                <option value="">— Select —</option>
                                @foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown'] as $bt)
                                    <option value="{{ $bt }}">{{ $bt }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if ($this->profileForm_nationality === 'Other')
                            <div style="grid-column:1/-1;">
                                <label class="pp-inp-label" for="pi-nationality-other">Specify nationality</label>
                                <input id="pi-nationality-other" type="text" class="pp-inp" wire:model="profileForm_nationality_other" placeholder="e.g. French">
                            </div>
                        @endif
                        <div>
                            <label class="pp-inp-label" for="pi-dob">Date of birth <span style="color:#dc2626;">*</span></label>
                            <input id="pi-dob" type="date" class="pp-inp" wire:model="profileForm_date_of_birth">
                            @error('profileForm.date_of_birth')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="pp-inp-label" for="pi-phone">Tel. <span style="color:#dc2626;">*</span></label>
                            <input id="pi-phone" type="tel" class="pp-inp" wire:model="profileForm_phone" placeholder="+961…">
                            @error('profileForm.phone')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        </div>
                        <div style="grid-column:1/-1;">
                            <label class="pp-inp-label" for="pi-address">
                                Address
                                <span style="font-size:10px;font-weight:400;color:#9ca3af;text-transform:none;letter-spacing:0;">— Town, District / Caza, Street, Building, Floor</span>
                            </label>
                            <textarea id="pi-address" rows="3" class="pp-inp" wire:model="profileForm_address" placeholder="e.g. Tripoli, Mina District, Corniche St, Building Nour, Floor 2"></textarea>
                        </div>
                    </div>

                    {{-- Emergency contact sub-section --}}
                    <p class="pp-section-label" style="margin:20px 0 12px;">Emergency contact</p>
                    <div class="pp-grid-3">
                        <div>
                            <label class="pp-inp-label">Contact name</label>
                            <input type="text" class="pp-inp" x-model="emerName" placeholder="Full name">
                        </div>
                        <div>
                            <label class="pp-inp-label">Relationship</label>
                            <input type="text" class="pp-inp" x-model="emerRelation" placeholder="e.g. Father, Sibling">
                        </div>
                        <div>
                            <label class="pp-inp-label" for="pi-fam-tel">Family tel.</label>
                            <input id="pi-fam-tel" type="tel" class="pp-inp" wire:model="profileForm_family_tel" placeholder="+961…">
                        </div>
                    </div>

                    <div class="pp-form-actions">
                        <button type="button" class="pp-btn-cancel" x-on:click="editing = false; $wire.cancelPatientInfo()">Cancel</button>
                        <button type="button" class="pp-btn-primary" wire:click="savePatientInfo" wire:loading.attr="disabled" wire:target="savePatientInfo">
                            <x-loading.busy-button wire-target="savePatientInfo" idle-label="Save changes" busy-label="Saving…" />
                        </button>
                    </div>
                </div>
            </div>

            {{-- ═══ B. Social & Background ═══ --}}
            <div class="pp-card" id="section-social"
                 x-data="{ editing: false, workPhone: '', workplace: '' }"
                 x-on:notify.window="if ($event.detail.message === 'Patient info saved successfully.') editing = false">

                <div class="pp-card-head">
                    <div>
                        <p class="pp-section-label">Social &amp; Background</p>
                        <p class="pp-section-sub">Fill when clinically relevant</p>
                    </div>
                    <button type="button" class="pp-btn-edit" x-show="!editing" x-on:click="editing = true">
                        <i class="ti ti-pencil" style="font-size:13px;" aria-hidden="true"></i> Edit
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
                            <p class="pp-field-value" x-show="workplace" x-text="workplace" style="margin:0;"></p>
                            <p class="pp-field-empty" x-show="!workplace">—</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Work phone</p>
                            <p class="pp-field-value" x-show="workPhone" x-text="workPhone" style="margin:0;"></p>
                            <p class="pp-field-empty" x-show="!workPhone">—</p>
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
                            <input id="so-workplace" type="text" class="pp-inp" x-model="workplace" placeholder="Company or employer name">
                        </div>
                        <div>
                            <label class="pp-inp-label" for="so-work-phone">Work phone</label>
                            <input id="so-work-phone" type="tel" class="pp-inp" x-model="workPhone" placeholder="+961…">
                        </div>
                        @if ($this->canEditEmail)
                            <div>
                                <label class="pp-inp-label" for="so-email">Patient email</label>
                                <input id="so-email" type="email" class="pp-inp" wire:model="profileForm_email" placeholder="patient@example.com" autocomplete="off">
                                @error('profileForm.email')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                            </div>
                        @else
                            <div>
                                <label class="pp-inp-label">Patient email</label>
                                <p class="pp-field-value" style="padding:9px 0 2px;">{{ $patient->user->email }}</p>
                                <p class="pp-notice">Email can only be changed by the patient or admin.</p>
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

            {{-- ═══ C. Insurance ═══ --}}
            <div class="pp-card"
                 x-data="{ editing: false, provider: '', holderName: '', insPhone: '' }">

                <div class="pp-card-head">
                    <p class="pp-section-label">Insurance</p>
                    <button type="button" class="pp-btn-edit" x-show="!editing" x-on:click="editing = true">
                        <i class="ti ti-pencil" style="font-size:13px;" aria-hidden="true"></i> Edit
                    </button>
                </div>

                {{-- VIEW --}}
                <div x-show="!editing">
                    <div class="pp-grid-3">
                        <div>
                            <p class="pp-field-label">Insurance provider</p>
                            <p class="pp-field-value" x-show="provider" x-text="provider" style="margin:0;"></p>
                            <p class="pp-field-empty" x-show="!provider">—</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Holder name</p>
                            <p class="pp-field-value" x-show="holderName" x-text="holderName" style="margin:0;"></p>
                            <p class="pp-field-empty" x-show="!holderName">—</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Insurance tel.</p>
                            <p class="pp-field-value" x-show="insPhone" x-text="insPhone" style="margin:0;"></p>
                            <p class="pp-field-empty" x-show="!insPhone">—</p>
                        </div>
                    </div>
                </div>

                {{-- EDIT --}}
                <div x-show="editing" x-cloak>
                    <div class="pp-grid-3">
                        <div>
                            <label class="pp-inp-label" for="ins-provider">Insurance provider</label>
                            <input id="ins-provider" type="text" class="pp-inp" x-model="provider" placeholder="e.g. NSSF, Allianz, AXA">
                        </div>
                        <div>
                            <label class="pp-inp-label" for="ins-holder">Holder name</label>
                            <input id="ins-holder" type="text" class="pp-inp" x-model="holderName" placeholder="Full name on policy">
                        </div>
                        <div>
                            <label class="pp-inp-label" for="ins-phone">Insurance tel.</label>
                            <input id="ins-phone" type="tel" class="pp-inp" x-model="insPhone" placeholder="+961…">
                        </div>
                    </div>
                    <div class="pp-form-actions">
                        <button type="button" class="pp-btn-cancel" x-on:click="editing = false">Done</button>
                    </div>
                </div>
            </div>

            {{-- ═══ D. Referral & Clinical Intake ═══ --}}
            {{-- x-data persists Alpine state (PMH / FH / GHS) across Livewire re-renders --}}
            <div class="pp-card" x-data="{ pmh: '', fh: '', ghs: '' }">
                <div class="pp-card-head">
                    <p class="pp-section-label">Referral &amp; Clinical Intake</p>
                    @if (! $this->editingReferral)
                        <button type="button" class="pp-btn-edit" wire:click="editReferral">
                            <i class="ti ti-pencil" style="font-size:13px;" aria-hidden="true"></i> Edit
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
                        <p class="pp-field-value" x-show="pmh" x-text="pmh" style="white-space:pre-wrap;line-height:1.6;margin:0;"></p>
                        <p class="pp-field-empty" x-show="!pmh">—</p>
                    </div>

                    <div style="margin-bottom:14px;">
                        <p class="pp-field-label">FH — Family history</p>
                        <p class="pp-field-value" x-show="fh" x-text="fh" style="white-space:pre-wrap;line-height:1.6;margin:0;"></p>
                        <p class="pp-field-empty" x-show="!fh">—</p>
                    </div>

                    <div style="margin-bottom:16px;">
                        <p class="pp-field-label">GHS — General health status</p>
                        <p class="pp-field-value" x-show="ghs" x-text="ghs" style="white-space:pre-wrap;line-height:1.6;margin:0;"></p>
                        <p class="pp-field-empty" x-show="!ghs">—</p>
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
                        <textarea id="rf-pmh" rows="3" class="pp-inp" x-model="pmh" placeholder="Previous conditions, illnesses, hospitalizations…"></textarea>
                    </div>

                    <div style="margin-bottom:14px;">
                        <label class="pp-inp-label" for="rf-fh">FH — Family history</label>
                        <textarea id="rf-fh" rows="2" class="pp-inp" x-model="fh" placeholder="Relevant family medical history…"></textarea>
                    </div>

                    <div style="margin-bottom:16px;">
                        <label class="pp-inp-label" for="rf-ghs">GHS — General health status</label>
                        <textarea id="rf-ghs" rows="2" class="pp-inp" x-model="ghs" placeholder="Smoking, alcohol use, chronic conditions summary…"></textarea>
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

            {{-- ═══ D2. Activities ═══ --}}
            <div class="pp-card"
                 x-data="{ editing: false, actPersonal: '', actWork: '', actDevices: '' }">
                <div class="pp-card-head">
                    <p class="pp-section-label">Activities</p>
                    <button type="button" class="pp-btn-edit" x-show="!editing" x-on:click="editing = true">
                        <i class="ti ti-pencil" style="font-size:13px;" aria-hidden="true"></i> Edit
                    </button>
                </div>

                {{-- VIEW --}}
                <div x-show="!editing">
                    <div class="pp-grid-3">
                        <div>
                            <p class="pp-field-label">Personal activities</p>
                            <p class="pp-field-value" x-show="actPersonal" x-text="actPersonal" style="white-space:pre-wrap;line-height:1.55;margin:0;"></p>
                            <p class="pp-field-empty" x-show="!actPersonal">—</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Occupational / Work activities</p>
                            <p class="pp-field-value" x-show="actWork" x-text="actWork" style="white-space:pre-wrap;line-height:1.55;margin:0;"></p>
                            <p class="pp-field-empty" x-show="!actWork">—</p>
                        </div>
                        <div>
                            <p class="pp-field-label">Assistive / Adaptive devices</p>
                            <p class="pp-field-value" x-show="actDevices" x-text="actDevices" style="white-space:pre-wrap;line-height:1.55;margin:0;"></p>
                            <p class="pp-field-empty" x-show="!actDevices">—</p>
                        </div>
                    </div>
                </div>

                {{-- EDIT --}}
                <div x-show="editing" x-cloak>
                    <div class="pp-grid-3">
                        <div>
                            <label class="pp-inp-label" for="act-personal">Personal activities</label>
                            <textarea id="act-personal" rows="3" class="pp-inp" x-model="actPersonal" placeholder="Daily living activities, hobbies, sports…"></textarea>
                        </div>
                        <div>
                            <label class="pp-inp-label" for="act-work">Occupational / Work activities</label>
                            <textarea id="act-work" rows="3" class="pp-inp" x-model="actWork" placeholder="Job tasks, physical demands, posture…"></textarea>
                        </div>
                        <div>
                            <label class="pp-inp-label" for="act-devices">Assistive / Adaptive devices</label>
                            <textarea id="act-devices" rows="3" class="pp-inp" x-model="actDevices" placeholder="Cane, wheelchair, orthotics, hearing aid…"></textarea>
                        </div>
                    </div>
                    <div class="pp-form-actions">
                        <button type="button" class="pp-btn-cancel" x-on:click="editing = false">Done</button>
                    </div>
                </div>
            </div>

            {{-- ═══ E. Medication / Antecedents ═══ --}}
            <div class="pp-card">
                <div class="pp-card-head">
                    <p class="pp-section-label">Medication / Antecedents</p>
                    @if (! $this->showAddMedication)
                        <button type="button" class="pp-btn-edit" wire:click="showAddMedicationForm">
                            <i class="ti ti-plus" style="font-size:13px;" aria-hidden="true"></i> Add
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
                                                    style="font-size:11px; color:#ffffff; background:#185FA5; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">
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
                                            <button type="button" wire:click="editMedication({{ (int) $medication->id }})" style="font-size:11px; color:#185FA5; background:none; border:none; cursor:pointer;">Edit</button>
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
                                                style="font-size:11px; color:#ffffff; background:#185FA5; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">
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

            {{-- ═══ F. Patient Records / Folders ═══ --}}
            <div style="margin-top:4px;">
                <p class="pp-section-label" style="margin-bottom:4px;">Patient records</p>
                <p style="font-size:12px;color:#b0b7c3;margin:0 0 14px;">Click a folder to view and manage records.</p>

                <div class="pp-folder-grid">
                    <button type="button" class="pp-folder" onclick="window.location.href='{{ \Filament\Facades\Filament::getUrl() }}/patients/cases?patient_id={{ rawurlencode($this->encryptedPatientId) }}'">
                        <div class="pp-folder-icon" style="background:#dbeafe;"><i class="ti ti-folder" style="color:#2563eb;" aria-hidden="true"></i></div>
                        <p style="font-size:13px;font-weight:500;margin:0 0 3px;">Cases</p>
                        <p style="font-size:11px;font-weight:500;margin:0 0 4px;color:{{ $cases->count() > 0 ? '#2563eb' : '#9ca3af' }};">{{ $cases->count() > 0 ? $cases->count().' '.($cases->count() === 1 ? 'case' : 'cases') : 'Not filled' }}</p>
                        <p style="font-size:11px;color:#9ca3af;margin:0;">Injury &amp; rehab episodes</p>
                    </button>

                    <a href="{{ $medicalHistoryUrl }}" class="pp-folder">
                        <div class="pp-folder-icon" style="background:#fef3c7;"><i class="ti ti-heart-rate-monitor" style="color:#d97706;" aria-hidden="true"></i></div>
                        <p style="font-size:13px;font-weight:500;margin:0 0 3px;">Medical History</p>
                        <p style="font-size:11px;font-weight:500;margin:0 0 4px;color:{{ $medicalCount > 0 ? '#d97706' : '#9ca3af' }};">{{ $medicalCount > 0 ? $medicalCount.' '.($medicalCount === 1 ? 'record' : 'records') : 'Not filled' }}</p>
                        <p style="font-size:11px;color:#9ca3af;margin:0;">Chronic diseases, allergies</p>
                    </a>

                    <a href="{{ $surgicalHistoryUrl }}" class="pp-folder">
                        <div class="pp-folder-icon" style="background:#fce7f3;"><i class="ti ti-cut" style="color:#db2777;" aria-hidden="true"></i></div>
                        <p style="font-size:13px;font-weight:500;margin:0 0 3px;">Surgical History</p>
                        <p style="font-size:11px;font-weight:500;margin:0 0 4px;color:{{ $surgicalCount > 0 ? '#db2777' : '#9ca3af' }};">{{ $surgicalCount > 0 ? $surgicalCount.' '.($surgicalCount === 1 ? 'record' : 'records') : 'Not filled' }}</p>
                        <p style="font-size:11px;color:#9ca3af;margin:0;">Past surgeries &amp; dates</p>
                    </a>

                    <a href="{{ $rehabilitationUrl }}" class="pp-folder">
                        <div class="pp-folder-icon" style="background:#d1fae5;"><i class="ti ti-activity" style="color:#059669;" aria-hidden="true"></i></div>
                        <p style="font-size:13px;font-weight:500;margin:0 0 3px;">Rehabilitation</p>
                        <p style="font-size:11px;font-weight:500;margin:0 0 4px;color:{{ $rehabCount > 0 ? '#059669' : '#9ca3af' }};">{{ $rehabCount > 0 ? $rehabCount.' '.($rehabCount === 1 ? 'record' : 'records') : 'Not filled' }}</p>
                        <p style="font-size:11px;color:#9ca3af;margin:0;">Previous rehab records</p>
                    </a>

                    <button type="button" class="pp-folder" onclick="window.location.href='{{ $clinicalNotesUrl }}'">
                        <div class="pp-folder-icon" style="background:#f3f4f6;"><i class="ti ti-notes" style="color:#6b7280;" aria-hidden="true"></i></div>
                        <p style="font-size:13px;font-weight:500;margin:0 0 3px;">Clinical Notes</p>
                        <p style="font-size:11px;font-weight:500;margin:0 0 4px;color:#9ca3af;">0 notes</p>
                        <p style="font-size:11px;color:#9ca3af;margin:0;">Flagged &amp; general notes</p>
                    </button>

                    <a href="{{ $patientFilesUrl }}" class="pp-folder">
                        <div class="pp-folder-icon" style="background:#f3f4f6;"><i class="ti ti-files" style="color:#6b7280;" aria-hidden="true"></i></div>
                        <p style="font-size:13px;font-weight:500;margin:0 0 3px;">Documents</p>
                        <p style="font-size:11px;font-weight:500;margin:0 0 4px;color:{{ $documentsCount > 0 ? '#374151' : '#9ca3af' }};">{{ $documentsCount }} {{ $documentsCount === 1 ? 'file' : 'files' }}</p>
                        <p style="font-size:11px;color:#9ca3af;margin:0;">Scans, reports, uploads</p>
                    </a>
                </div>
            </div>

        @endif

        @include('filament.physio.patients.partials.create-case-modal')
        @include('filament.physio.patients.partials.delete-patient-confirm-modal')

        @include('filament.physio.patients.partials.export-modal', [
            'modalTitle' => 'Export patient record',
            'modalSubtitle' => $patient ? $patient->fullName().' · File No '.$patient->file_no : null,
            'showScopeToggle' => true,
            'exportAction' => 'exportRecord',
        ])
    </div>

{{-- ═══════════════════════════════════════════════════════
     BOOKING SLIDE-OVER — teleported to body
     Patient is pre-filled from profile context.
════════════════════════════════════════════════════════ --}}
<template x-teleport="body">
    <div x-show="$wire.showBookingPanel" x-cloak style="position:fixed;inset:0;z-index:9990;">

        {{-- Backdrop --}}
        <div
            style="position:fixed;inset:0;background:rgba(0,0,0,0.35);z-index:9990;"
            x-on:click="$wire.closeBookingPanel()"
        ></div>

        {{-- Panel --}}
        <div
            style="position:fixed;top:0;right:0;bottom:0;
                   width:100%;max-width:380px;
                   background:#ffffff;z-index:9991;
                   display:flex;flex-direction:column;
                   box-shadow:-4px 0 24px rgba(0,0,0,0.08);"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="transform translate-x-full"
            x-transition:enter-end="transform translate-x-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="transform translate-x-0"
            x-transition:leave-end="transform translate-x-full"
        >
            {{-- Header --}}
            <div style="padding:16px 18px;border-bottom:1px solid #f3f4f6;
                        display:flex;align-items:center;justify-content:space-between;
                        flex-shrink:0;">
                <span style="font-size:15px;font-weight:600;color:#111827;">
                    New Appointment
                </span>
                <button
                    x-on:click="$wire.closeBookingPanel()"
                    style="width:30px;height:30px;border-radius:6px;
                           border:1px solid #e5e7eb;background:#f9fafb;
                           display:flex;align-items:center;justify-content:center;
                           cursor:pointer;font-size:16px;color:#6b7280;"
                    aria-label="Close"
                >
                    <i class="ti ti-x" aria-hidden="true"></i>
                </button>
            </div>

            {{-- Body --}}
            <div style="flex:1;overflow-y:auto;padding:18px;
                        display:flex;flex-direction:column;gap:14px;">

                {{-- Patient — read only, pre-filled --}}
                <div style="display:flex;flex-direction:column;gap:4px;">
                    <div style="font-size:11px;font-weight:600;
                                color:#9ca3af;letter-spacing:.06em;">PATIENT</div>
                    <div style="padding:8px 10px;background:#f9fafb;
                                border:1px solid #e5e7eb;border-radius:8px;
                                font-size:13px;color:#374151;
                                display:flex;align-items:center;gap:8px;">
                        <div style="width:28px;height:28px;border-radius:50%;
                                    background:#dbeafe;color:#1e40af;
                                    display:flex;align-items:center;justify-content:center;
                                    font-size:11px;font-weight:600;flex-shrink:0;">
                            {{ strtoupper(substr($patient->user->first_name ?? '', 0, 1)) }}{{ strtoupper(substr($patient->user->last_name ?? '', 0, 1)) }}
                        </div>
                        <div>
                            <div style="font-weight:500;">
                                {{ $patient->user->first_name }} {{ $patient->user->last_name }}
                            </div>
                            <div style="font-size:11px;color:#9ca3af;">
                                {{ $patient->file_no }}
                            </div>
                        </div>
                    </div>
                    <div style="font-size:11px;color:#9ca3af;">
                        Patient is pre-filled from this profile.
                    </div>
                </div>

                {{-- Date + Time --}}
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                    <div style="display:flex;flex-direction:column;gap:4px;">
                        <label style="font-size:11px;font-weight:600;color:#9ca3af;letter-spacing:.06em;"
                               for="booking-date">DATE</label>
                        <input
                            id="booking-date"
                            type="date"
                            wire:model="bookingDate"
                            style="padding:8px 10px;border:1px solid #e5e7eb;
                                   border-radius:8px;font-size:13px;color:#111827;
                                   background:#ffffff;outline:none;width:100%;"
                        >
                        @error('bookingDate')
                            <span style="font-size:11px;color:#dc2626;">{{ $message }}</span>
                        @enderror
                    </div>
                    <div style="display:flex;flex-direction:column;gap:4px;">
                        <label style="font-size:11px;font-weight:600;color:#9ca3af;letter-spacing:.06em;"
                               for="booking-time">TIME</label>
                        <input
                            id="booking-time"
                            type="time"
                            wire:model="bookingTime"
                            step="900"
                            style="padding:8px 10px;border:1px solid #e5e7eb;
                                   border-radius:8px;font-size:13px;color:#111827;
                                   background:#ffffff;outline:none;width:100%;"
                        >
                        @error('bookingTime')
                            <span style="font-size:11px;color:#dc2626;">{{ $message }}</span>
                        @enderror
                    </div>
                </div>

                {{-- Duration --}}
                <div style="display:flex;flex-direction:column;gap:4px;">
                    <label style="font-size:11px;font-weight:600;color:#9ca3af;letter-spacing:.06em;"
                           for="booking-dur">DURATION</label>
                    <select
                        id="booking-dur"
                        wire:model="bookingDuration"
                        style="padding:8px 10px;border:1px solid #e5e7eb;
                               border-radius:8px;font-size:13px;color:#111827;
                               background:#ffffff;outline:none;width:100%;"
                    >
                        @foreach($this->getBookingDurations() as $val => $label)
                            <option value="{{ $val }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Type --}}
                <div style="display:flex;flex-direction:column;gap:6px;">
                    <div style="font-size:11px;font-weight:600;color:#9ca3af;letter-spacing:.06em;">
                        TYPE
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;"
                         role="radiogroup" aria-label="Appointment type"
                         x-data="{ selected: @entangle('bookingType') }">
                        @foreach(\App\Domains\Appointments\Enums\AppointmentType::cases() as $type)
                            <button
                                x-on:click="selected = '{{ $type->value }}'"
                                wire:click="$set('bookingType', '{{ $type->value }}')"
                                :style="selected === '{{ $type->value }}'
                                    ? 'border-color:#1a7abf;background:#eff8ff;color:#1a7abf;font-weight:500;'
                                    : 'border-color:#e5e7eb;background:#f9fafb;color:#6b7280;'"
                                style="padding:7px;font-size:12px;text-align:center;
                                       border-radius:8px;cursor:pointer;border:1px solid;"
                                type="button"
                                role="radio"
                                :aria-checked="selected === '{{ $type->value }}'"
                            >{{ $type->label() }}</button>
                        @endforeach
                    </div>
                    @error('bookingType')
                        <span style="font-size:11px;color:#dc2626;">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Notes --}}
                <div style="display:flex;flex-direction:column;gap:4px;">
                    <label style="font-size:11px;font-weight:600;color:#9ca3af;letter-spacing:.06em;"
                           for="booking-notes">NOTES</label>
                    <textarea
                        id="booking-notes"
                        wire:model="bookingNotes"
                        rows="2"
                        placeholder="Pre-session notes or reminders..."
                        style="padding:8px 10px;border:1px solid #e5e7eb;
                               border-radius:8px;font-size:13px;color:#111827;
                               background:#ffffff;outline:none;width:100%;resize:none;"
                    ></textarea>
                </div>

            </div>

            {{-- Footer --}}
            <div style="padding:14px 18px;border-top:1px solid #f3f4f6;
                        display:flex;gap:8px;flex-shrink:0;">
                <button
                    x-on:click="$wire.closeBookingPanel()"
                    style="flex:1;padding:9px;font-size:13px;
                           background:#f9fafb;border:1px solid #e5e7eb;
                           border-radius:8px;cursor:pointer;color:#374151;"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    wire:click="saveBooking"
                    wire:loading.attr="disabled"
                    wire:target="saveBooking"
                    style="flex:2;padding:9px;font-size:13px;
                           background:#1a7abf;border:none;
                           border-radius:8px;cursor:pointer;
                           color:#ffffff;font-weight:500;"
                >
                    <x-loading.busy-button wire-target="saveBooking" idle-label="Save appointment" busy-label="Saving…" />
                </button>
            </div>

        </div>
    </div>
</template>
</x-filament::page>
