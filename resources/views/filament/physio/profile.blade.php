@php
    $patient = $this->patient;
@endphp
<x-filament::page>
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
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css"
    >

    <div
        class="patients-page page-container"
        style="background-color: #f9fafb; min-height: 100vh; padding: 24px 32px;"
        x-data="{
            showCasesList: false,
            patientInfoToast: false,
            patientInfoToastMsg: '',
        }"
        @notify.window="patientInfoToastMsg = $event.detail.message || ''; patientInfoToast = true; clearTimeout(window.__piToastT); window.__piToastT = setTimeout(() => { patientInfoToast = false }, 3000)"
        @keydown.escape.window="showCasesList = false"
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
                $genderFull = match ($patient->gender) {
                    'male' => 'Male',
                    'female' => 'Female',
                    default => null,
                };
                $ageDisplay = $patient->dob === null || $patient->age <= 0 ? null : (string) $patient->age;

                $lastSession = $injuryIds->isEmpty()
                    ? null
                    : \App\Domains\Sessions\Models\WorkoutSession::query()
                        ->whereIn('injury_id', $injuryIds)
                        ->orderByDesc('session_date')
                        ->orderByDesc('id')
                        ->first();

                $nextAppointment = $patient->appointments()
                    ->whereNull('cancelled_at')
                    ->whereDate('date', '>=', now()->toDateString())
                    ->orderBy('date')
                    ->orderBy('start_time')
                    ->first();

                $medicalFilled = $patient->medicalHistory()->exists();
                $surgicalCount = $patient->surgicalHistory()->count();
                $rehabCount = $patient->previousRehabilation()->count();
                $documentsCount = $patient->documents()->count();
                $clinicalNotesCount = $injuryIds->isEmpty()
                    ? 0
                    : \App\Domains\Sessions\Models\WorkoutSession::query()
                        ->whereIn('injury_id', $injuryIds)
                        ->whereNotNull('notes')
                        ->where('notes', '!=', '')
                        ->count();

                $medicalHistoryUrl = \App\Filament\Physio\Patients\Pages\PatientMedicalHistory::getUrl(['patient_id' => $patientId], panel: 'physio');
                $patientNotesUrl = \App\Filament\Physio\Patients\Pages\PatientNotes::getUrl(['patient_id' => $patientId], panel: 'physio');
                $patientFilesUrl = \App\Filament\Physio\Patients\Pages\PatientFiles::getUrl(['patient_id' => $patientId], panel: 'physio');
                $patientCasesUrl = \App\Filament\Physio\Patients\Pages\PatientCases::getUrl(['patient_id' => $patientId], panel: 'physio');
                $appointmentsUrl = \App\Filament\Physio\Pages\Appointments::getUrl(panel: 'physio');
            @endphp

            <div
                x-show="patientInfoToast"
                x-cloak
                style="position: fixed; top: 1rem; right: 1rem; z-index: 9999; background-color: #16a34a; color: #ffffff; border-radius: 0.5rem; padding: 0.75rem 1rem; font-size: 0.875rem; line-height: 1.25rem; box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1);"
                x-text="patientInfoToastMsg"
            ></div>

            {{-- 1. Breadcrumb + page title --}}
            <p style="font-size: 12px; color: var(--color-text-tertiary);">
                Patients › {{ $patient->fullName() }}
            </p>
            <p style="font-size: 20px; font-weight: 500; color: var(--color-text-primary); margin-bottom: 16px;">
                {{ $patient->fullName() }}
            </p>

            {{-- 2. Header card --}}
            <div style="background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px 24px; margin-bottom: 12px;">
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
                    <p style="font-size: 10px; font-weight: 600; color: #185fa5; text-transform: uppercase; letter-spacing: 0.06em; margin: 0;">
                        Patient profile
                    </p>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end;">
                        <button
                            type="button"
                            wire:click="openCreateCaseModal"
                            style="background: #185fa5; color: #fff; border: none; border-radius: 0.5rem; padding: 0.375rem 1rem; font-size: 0.875rem; font-weight: 500; cursor: pointer;"
                        >
                            + New Case
                        </button>
                        <button
                            type="button"
                            wire:click="openPatientInfoSection"
                            style="border: 1px solid rgb(229 231 235); color: rgb(75 85 99); background: transparent; border-radius: 0.5rem; padding: 0.375rem 1rem; font-size: 0.875rem; font-weight: 500; cursor: pointer;"
                        >
                            Edit Patient
                        </button>
                        <button
                            type="button"
                            style="border: 1px solid rgb(254 202 202); color: rgb(220 38 38); background: transparent; border-radius: 0.5rem; padding: 0.375rem 1rem; font-size: 0.875rem; font-weight: 500; cursor: pointer;"
                        >
                            Delete Patient
                        </button>
                    </div>
                </div>

                <div style="display: flex; align-items: flex-start; gap: 14px; margin-bottom: 16px;">
                    <div
                        style="width: 48px; height: 48px; border-radius: 9999px; background: #e6f1fb; color: #185fa5; display: flex; align-items: center; justify-content: center; font-size: 15px; font-weight: 600; flex-shrink: 0;"
                        aria-hidden="true"
                    >
                        {{ strtoupper($patient->initials()) }}
                    </div>
                    <div style="min-width: 0;">
                        <p style="font-size: 18px; font-weight: 500; color: #111827; margin: 0 0 8px;">
                            {{ $patient->fullName() }}
                        </p>
                        <div class="physio-pp-header-pills-row">
                            <span style="font-size: 11px; padding: 3px 10px; border-radius: 20px; background-color: #f3f4f6; border: 1px solid #e5e7eb; color: #6b7280; display: inline-flex; align-items: center; gap: 4px; margin-right: 6px; margin-bottom: 4px;">
                                <span>File No</span>
                                <span style="font-weight: 600; color: #111827;">{{ $patient->file_no }}</span>
                            </span>
                            <span style="font-size: 11px; padding: 3px 10px; border-radius: 20px; background-color: #f3f4f6; border: 1px solid #e5e7eb; color: #6b7280; display: inline-flex; align-items: center; gap: 4px; margin-right: 6px; margin-bottom: 4px;">
                                <span>Phy Code</span>
                                <span style="font-weight: 600; color: {{ $patient->physio_code ? '#111827' : '#9ca3af' }};">{{ $patient->physio_code ?: '—' }}</span>
                            </span>
                            <span style="font-size: 11px; padding: 3px 10px; border-radius: 20px; background-color: #f3f4f6; border: 1px solid #e5e7eb; color: #6b7280; display: inline-flex; align-items: center; gap: 4px; margin-right: 6px; margin-bottom: 4px;">
                                <span>Age</span>
                                <span style="font-weight: 600; color: #111827;">{{ $ageDisplay ?? '—' }}</span>
                            </span>
                            <span style="font-size: 11px; padding: 3px 10px; border-radius: 20px; background-color: #f3f4f6; border: 1px solid #e5e7eb; color: #6b7280; display: inline-flex; align-items: center; gap: 4px; margin-right: 6px; margin-bottom: 4px;">
                                <span>Gender</span>
                                <span style="font-weight: 600; color: #111827;">{{ $genderFull ?? '—' }}</span>
                            </span>
                            <span style="font-size: 11px; padding: 3px 10px; border-radius: 20px; background-color: #f3f4f6; border: 1px solid #e5e7eb; color: #6b7280; display: inline-flex; align-items: center; gap: 4px; margin-right: 6px; margin-bottom: 4px;">
                                <span>Phone</span>
                                <span style="font-weight: 600; color: {{ $patient->phone ? '#111827' : '#9ca3af' }};">{{ $patient->phone ?: '—' }}</span>
                            </span>
                        </div>
                    </div>
                </div>

                <div style="border-top: 1px solid #e5e7eb; margin: 0 0 16px;"></div>

                <div class="physio-pp-stat-grid" style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; margin-top: 16px;">
                    <div style="background-color: #f9fafb; border-radius: 8px; padding: 12px 16px;">
                        <p class="physio-pp-stat-label">Last session</p>
                        <p class="physio-pp-stat-value">
                            @if ($lastSession?->session_date)
                                {{ $lastSession->session_date->format('M d, Y') }}
                            @else
                                <span class="physio-pp-mk-dash">No sessions yet</span>
                            @endif
                        </p>
                    </div>
                    <div style="background-color: #f9fafb; border-radius: 8px; padding: 12px 16px;">
                        <p class="physio-pp-stat-label">Next appointment</p>
                        <p class="physio-pp-stat-value">
                            @if ($nextAppointment?->date)
                                {{ $nextAppointment->date->format('M d, Y') }}
                            @else
                                <span class="physio-pp-mk-dash">Schedule from appointments</span>
                            @endif
                        </p>
                    </div>
                    <div style="background-color: #f9fafb; border-radius: 8px; padding: 12px 16px;">
                        <p class="physio-pp-stat-label">Quick actions</p>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                            <button
                                type="button"
                                wire:click="editNote"
                                style="font-size: 11px; padding: 4px 8px; border: 1px solid #e5e7eb; border-radius: 6px; background-color: #ffffff; color: #6b7280; cursor: pointer;"
                            >
                                Add note
                            </button>
                            <a
                                href="{{ $patientFilesUrl }}"
                                style="font-size: 11px; padding: 4px 8px; border: 1px solid #e5e7eb; border-radius: 6px; background-color: #ffffff; color: #6b7280; text-decoration: none; display: inline-block;"
                            >
                                Upload file
                            </a>
                            <a
                                href="{{ $appointmentsUrl }}"
                                style="font-size: 11px; padding: 4px 8px; border: 1px solid #e5e7eb; border-radius: 6px; background-color: #ffffff; color: #6b7280; text-decoration: none; display: inline-block;"
                            >
                                Schedule
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 3. Patient Info --}}
            @php
                $piInp = 'width: 100%; border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 12px; font-size: 13px; color: #111827; background: #ffffff; outline: none; box-sizing: border-box;';
                $piLbl = 'display: block; font-size: 11px; font-weight: 500; color: #6b7280; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px;';
                $piErr = 'font-size: 11px; color: #dc2626; margin-top: 3px;';
            @endphp
            <style>
                .physio-pi-inp:focus {
                    border-color: #185fa5 !important;
                    box-shadow: 0 0 0 2px #e6f1fb !important;
                }
            </style>
            <div id="section-patient-info" style="background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 20px 24px; margin-bottom: 12px;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px;">
                    <p style="font-size: 11px; font-weight: 600; color: var(--color-text-tertiary); text-transform: uppercase; letter-spacing: 0.05em; margin: 0;">
                        Patient info
                    </p>
                    @if (! $this->editingPatientInfo)
                        <button type="button" wire:click="editPatientInfo" class="physio-pp-edit-btn" style="border: none; background: transparent; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; color: var(--color-text-secondary); font-size: 13px;">
                            <svg class="physio-pp-icon-pencil" style="width: 16px; height: 16px;" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                            </svg>
                            Edit
                        </button>
                    @endif
                </div>

                @if ($this->editingPatientInfo)
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <div>
                            <label for="pi-first" style="{{ $piLbl }}">First name <span style="color: #dc2626;">*</span></label>
                            <input id="pi-first" type="text" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_first_name">
                            @error('profileForm.first_name')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-last" style="{{ $piLbl }}">Last name <span style="color: #dc2626;">*</span></label>
                            <input id="pi-last" type="text" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_last_name">
                            @error('profileForm.last_name')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div style="grid-column: 1 / -1;">
                            <label for="pi-middle" style="{{ $piLbl }}">Middle name</label>
                            <input id="pi-middle" type="text" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_middle_name">
                            @error('profileForm.middle_name')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-nationality" style="{{ $piLbl }}">Nationality</label>
                            <select id="pi-nationality" class="physio-pi-inp" style="{{ $piInp }}" wire:model.live="profileForm_nationality">
                                <option value="">— Select —</option>
                                <option value="L">L</option>
                                <option value="Syr">Syr.</option>
                                <option value="Pal">Pal.</option>
                                <option value="Other">Other</option>
                            </select>
                            @error('profileForm.nationality')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-gender" style="{{ $piLbl }}">Gender <span style="color: #dc2626;">*</span></label>
                            <select id="pi-gender" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_gender">
                                <option value="">— Select —</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                            </select>
                            @error('profileForm.gender')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        @if ($this->profileForm_nationality === 'Other')
                            <div style="grid-column: 1 / -1;">
                                <label for="pi-nationality-other" style="{{ $piLbl }}">Specify nationality</label>
                                <input id="pi-nationality-other" type="text" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_nationality_other">
                                @error('profileForm.nationality_other')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                            </div>
                        @endif
                        <div>
                            <label for="pi-dob" style="{{ $piLbl }}">DOB <span style="color: #dc2626;">*</span></label>
                            <input id="pi-dob" type="date" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_dob">
                            @error('profileForm.dob')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-phone" style="{{ $piLbl }}">Tel. <span style="color: #dc2626;">*</span></label>
                            <input id="pi-phone" type="tel" placeholder="+961…" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_phone">
                            @error('profileForm.phone')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-family-tel" style="{{ $piLbl }}">Family tel.</label>
                            <input id="pi-family-tel" type="tel" placeholder="+…" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_family_tel">
                            @error('profileForm.family_tel')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div></div>
                        <div style="grid-column: 1 / -1;">
                            <label for="pi-address" style="{{ $piLbl }}">Address</label>
                            <input id="pi-address" type="text" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_address">
                            @error('profileForm.address')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-prof" style="{{ $piLbl }}">Profession</label>
                            <input id="pi-prof" type="text" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_profession">
                            @error('profileForm.profession')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-edu" style="{{ $piLbl }}">Educational level</label>
                            <input id="pi-edu" type="text" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_educational_level">
                            @error('profileForm.educational_level')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-marital" style="{{ $piLbl }}">Social status</label>
                            <select id="pi-marital" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_marital_status">
                                <option value="">— Select —</option>
                                <option value="single">Single</option>
                                <option value="married">Married</option>
                                <option value="divorced">Divorced</option>
                                <option value="widowed">Widowed</option>
                            </select>
                            @error('profileForm.marital_status')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-children" style="{{ $piLbl }}">Nb of children</label>
                            <input id="pi-children" type="number" min="0" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_nb_children">
                            @error('profileForm.nb_children')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-mother" style="{{ $piLbl }}">Mother name</label>
                            <input id="pi-mother" type="text" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_mother_name">
                            @error('profileForm.mother_name')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-father" style="{{ $piLbl }}">Father name</label>
                            <input id="pi-father" type="text" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_father_name">
                            @error('profileForm.father_name')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-first-visit" style="{{ $piLbl }}">Date of 1st visit</label>
                            <input id="pi-first-visit" type="date" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_first_visit_date">
                            @error('profileForm.first_visit_date')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="pi-email" style="{{ $piLbl }}">Patient email</label>
                            <input id="pi-email" type="email" class="physio-pi-inp" style="{{ $piInp }}" wire:model.blur="profileForm_email">
                            @error('profileForm.email')<p style="{{ $piErr }}">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px;">
                        <button type="button" wire:click="cancelPatientInfo" wire:loading.attr="disabled" style="font-size: 13px; color: #6b7280; cursor: pointer; background: none; border: none; padding: 6px 12px;">
                            Cancel
                        </button>
                        <button type="button" wire:click="savePatientInfo" wire:loading.attr="disabled" style="font-size: 13px; font-weight: 500; color: #ffffff; background: #185fa5; border: none; border-radius: 8px; padding: 8px 20px; cursor: pointer;">
                            Save changes
                        </button>
                    </div>
                @else
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px 32px;">
                        <div>
                            <p class="physio-pp-mk-label">First name</p>
                            <p class="physio-pp-mk-value">{{ $patient->first_name ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Last name</p>
                            <p class="physio-pp-mk-value">{{ $patient->last_name ?: '—' }}</p>
                        </div>
                        <div style="grid-column: 1 / -1;">
                            <p class="physio-pp-mk-label">Middle name</p>
                            <p class="physio-pp-mk-value">{{ $patient->middle_name ? $patient->middle_name : '—' }}</p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Nationality</p>
                            <p class="physio-pp-mk-value">
                                @if ($natDisplay !== null && $natDisplay !== '')
                                    {{ $natDisplay }}
                                @else
                                    <span class="physio-pp-mk-dash">—</span>
                                @endif
                            </p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Gender</p>
                            <p class="physio-pp-mk-value">
                                @if ($genderFull)
                                    {{ $genderFull }}
                                @else
                                    <span class="physio-pp-mk-dash">—</span>
                                @endif
                            </p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">DOB</p>
                            <p class="physio-pp-mk-value">
                                @if ($patient->dob)
                                    {{ $patient->dob->format('M d, Y') }}
                                @else
                                    <span class="physio-pp-mk-dash">—</span>
                                @endif
                            </p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Tel.</p>
                            <p class="physio-pp-mk-value">
                                @if ($patient->phone)
                                    {{ $patient->phone }}
                                @else
                                    <span class="physio-pp-mk-dash">—</span>
                                @endif
                            </p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Family tel.</p>
                            <p class="physio-pp-mk-value">
                                @if ($patient->family_tel)
                                    {{ $patient->family_tel }}
                                @else
                                    <span class="physio-pp-mk-dash">—</span>
                                @endif
                            </p>
                        </div>
                        <div></div>
                        <div style="grid-column: 1 / -1;">
                            <p class="physio-pp-mk-label">Address</p>
                            <p class="physio-pp-mk-value">
                                @if ($patient->address)
                                    {{ $patient->address }}
                                @else
                                    <span class="physio-pp-mk-dash">—</span>
                                @endif
                            </p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Profession</p>
                            <p class="physio-pp-mk-value">
                                @if ($patient->profession)
                                    {{ $patient->profession }}
                                @else
                                    <span class="physio-pp-mk-dash">—</span>
                                @endif
                            </p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Educational level</p>
                            <p class="physio-pp-mk-value">{{ $patient->educational_level ? $patient->educational_level : '—' }}</p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Social status</p>
                            <p class="physio-pp-mk-value">{{ $patient->marital_status ? ucfirst((string) $patient->marital_status) : '—' }}</p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Nb of children</p>
                            <p class="physio-pp-mk-value">{{ $patient->nb_children !== null ? $patient->nb_children : '—' }}</p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Mother name</p>
                            <p class="physio-pp-mk-value">{{ $patient->mother_name ? $patient->mother_name : '—' }}</p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Father name</p>
                            <p class="physio-pp-mk-value">{{ $patient->father_name ? $patient->father_name : '—' }}</p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Date of 1st visit</p>
                            <p class="physio-pp-mk-value">
                                @if ($patient->first_visit_date)
                                    {{ $patient->first_visit_date->format('M d, Y') }}
                                @else
                                    <span class="physio-pp-mk-dash">—</span>
                                @endif
                            </p>
                        </div>
                        <div>
                            <p class="physio-pp-mk-label">Patient email (record)</p>
                            <p class="physio-pp-mk-value">
                                @if ($patient->email)
                                    {{ $patient->email }}
                                @else
                                    <span class="physio-pp-mk-dash">—</span>
                                @endif
                            </p>
                        </div>
                    </div>
                @endif
            </div>

            {{-- 4. Referral & Diagnosis --}}
            @if (! $this->editingReferral)
                <div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; margin-bottom:12px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                        <p style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.07em; margin:0;">
                            Referral &amp; diagnosis
                        </p>
                        <button type="button" wire:click="editReferral" style="font-size:12px; color:#9ca3af; background:none; border:none; cursor:pointer; display:flex; align-items:center; gap:4px;">
                            ✎ Edit
                        </button>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
                        <div>
                            <p style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:4px;">Referred by Dr.</p>
                            <p style="font-size:13px; font-weight:500; color:#111827;">
                                {{ $patient->reffered_by ?? '—' }}
                            </p>
                        </div>
                        <div>
                            <p style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:4px;">Date Ref.</p>
                            <p style="font-size:13px; font-weight:500; color:#111827;">
                                {{ $patient->referred_date?->format('M d, Y') ?? '—' }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <p style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:4px;">Diagnosis</p>
                        <p style="font-size:13px; font-weight:500; color:#111827; white-space:pre-wrap;">
                            {{ $patient->diagnosis ?? '—' }}
                        </p>
                    </div>
                </div>
            @else
                <div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; margin-bottom:12px;">
                    <p style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.07em; margin:0 0 16px 0;">
                        Referral &amp; diagnosis
                    </p>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px;">
                        <div>
                            <label for="rf-referred" style="display:block; font-size:11px; font-weight:500; color:#6b7280; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:4px;">
                                Referred by Dr.
                            </label>
                            <input id="rf-referred" type="text" wire:model="profileForm_reffered_by" placeholder="Dr. name" style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; color:#111827; background:#ffffff; outline:none; box-sizing:border-box;">
                            @error('profileForm_reffered_by')
                                <p style="font-size:11px; color:#dc2626; margin-top:3px;">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="rf-date" style="display:block; font-size:11px; font-weight:500; color:#6b7280; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:4px;">
                                Date Ref.
                            </label>
                            <input id="rf-date" type="date" wire:model="profileForm_referred_date" style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; color:#111827; background:#ffffff; outline:none; box-sizing:border-box;">
                            @error('profileForm_referred_date')
                                <p style="font-size:11px; color:#dc2626; margin-top:3px;">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div style="margin-bottom:16px;">
                        <label for="rf-dx" style="display:block; font-size:11px; font-weight:500; color:#6b7280; text-transform:uppercase; letter-spacing:0.05em; margin-bottom:4px;">
                            Diagnosis
                        </label>
                        <textarea id="rf-dx" wire:model="profileForm_diagnosis" rows="4" placeholder="Enter diagnosis details..." style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; color:#111827; background:#ffffff; outline:none; resize:vertical; box-sizing:border-box;"></textarea>
                        @error('profileForm_diagnosis')
                            <p style="font-size:11px; color:#dc2626; margin-top:3px;">{{ $message }}</p>
                        @enderror
                    </div>

                    <div style="display:flex; justify-content:flex-end; gap:10px;">
                        <button type="button" wire:click="cancelReferral" wire:loading.attr="disabled" style="font-size:13px; color:#6b7280; cursor:pointer; background:none; border:none; padding:6px 12px;">
                            Cancel
                        </button>
                        <button type="button" wire:click="saveReferral" wire:loading.attr="disabled" style="font-size:13px; font-weight:500; color:#ffffff; background:#185FA5; border:none; border-radius:8px; padding:8px 20px; cursor:pointer;">
                            Save changes
                        </button>
                    </div>
                </div>
            @endif

            {{-- 5. Medication / Antecedents --}}
            <div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; margin-bottom:12px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                    <p style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.07em; margin:0;">
                        Medication / Antecedents
                    </p>
                    @if (! $this->showAddMedication)
                        <button type="button" wire:click="showAddMedicationForm" style="font-size:11px; padding:4px 12px; color:#185FA5; border:1px solid #B5D4F4; border-radius:8px; background:transparent; cursor:pointer;">
                            + Add
                        </button>
                    @endif
                </div>

                <table style="width:100%; border-collapse:collapse;">
                    <thead>
                        <tr style="border-bottom:1px solid #f3f4f6;">
                            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:8px 8px 8px 0; text-align:left; width:28px;">#</th>
                            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:8px; text-align:left;">Medicine</th>
                            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:8px; text-align:left;">Start date</th>
                            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:8px; text-align:left;">Dose / Freq.</th>
                            <th style="font-size:11px; color:#9ca3af; text-transform:uppercase; letter-spacing:0.05em; padding:8px; text-align:left;">Comments</th>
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
                                        <input type="date" wire:model="medEditForm_start_date" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none; margin-bottom:6px;">
                                        <input type="date" wire:model="medEditForm_end_date" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                        @error('medEditForm_start_date')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                        @error('medEditForm_end_date')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                    </td>
                                    <td style="padding:8px;">
                                        <input type="text" wire:model="medEditForm_dosage" placeholder="e.g. 500mg twice daily" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                        @error('medEditForm_dosage')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                    </td>
                                    <td style="padding:8px;">
                                        <input type="text" wire:model="medEditForm_frequency" placeholder="Allergic to..." style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                        @error('medEditForm_frequency')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                    </td>
                                    <td style="padding:8px;">
                                        <div style="display:flex; gap:6px;">
                                            <button type="button" wire:click="updateMedication" wire:loading.attr="disabled" style="font-size:11px; color:#ffffff; background:#185FA5; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">Save</button>
                                            <button type="button" wire:click="cancelEditMedication" wire:loading.attr="disabled" style="font-size:11px; color:#6b7280; background:none; border:none; cursor:pointer;">Cancel</button>
                                        </div>
                                    </td>
                                </tr>
                            @elseif ($this->deletingMedicationId === $medication->id)
                                <tr style="border-bottom:1px solid #f3f4f6; background:#fef2f2;">
                                    <td colspan="5" style="padding:12px 8px;">
                                        <p style="font-size:13px; color:#dc2626;">
                                            Are you sure you want to delete
                                            <strong>{{ $medication->medicationm_name }}</strong>?
                                            This cannot be undone.
                                        </p>
                                    </td>
                                    <td style="padding:8px;">
                                        <div style="display:flex; gap:6px;">
                                            <button type="button" wire:click="deleteMedication" wire:loading.attr="disabled" style="font-size:11px; color:#ffffff; background:#dc2626; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">Delete</button>
                                            <button type="button" wire:click="cancelDeleteMedication" wire:loading.attr="disabled" style="font-size:11px; color:#6b7280; background:none; border:none; cursor:pointer;">Cancel</button>
                                        </div>
                                    </td>
                                </tr>
                            @else
                                <tr style="border-bottom:1px solid #f3f4f6;">
                                    <td style="padding:10px 8px 10px 0; font-size:12px; color:#9ca3af;">{{ $index + 1 }}</td>
                                    <td style="padding:10px 8px; font-size:13px; font-weight:500; color:#111827;">{{ $medication->medicationm_name }}</td>
                                    <td style="padding:10px 8px; font-size:13px; color:#374151;">{{ $medication->start_date?->format('M d, Y') ?? '—' }}</td>
                                    <td style="padding:10px 8px; font-size:13px; color:#374151;">
                                        {{ $medication->dosage ?? '—' }}
                                        @if ($medication->frequency)
                                            · {{ $medication->frequency }}
                                        @endif
                                    </td>
                                    <td style="padding:10px 8px; font-size:13px; color:#374151;">—</td>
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
                                    <td colspan="6" style="padding:20px 0; text-align:center; font-size:12px; color:#9ca3af;">No medication records yet.</td>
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
                                    <input type="date" wire:model="medForm_start_date" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none; margin-bottom:6px;">
                                    <input type="date" wire:model="medForm_end_date" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                    @error('medForm_start_date')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                    @error('medForm_end_date')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                </td>
                                <td style="padding:8px;">
                                    <input type="text" wire:model="medForm_dosage" placeholder="e.g. 500mg twice daily" style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                    @error('medForm_dosage')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                </td>
                                <td style="padding:8px;">
                                    <input type="text" wire:model="medForm_frequency" placeholder="Allergic to..." style="width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:6px 8px; font-size:12px; outline:none;">
                                    @error('medForm_frequency')<p style="font-size:10px; color:#dc2626;">{{ $message }}</p>@enderror
                                </td>
                                <td style="padding:8px;">
                                    <div style="display:flex; gap:6px;">
                                        <button type="button" wire:click="saveMedication" wire:loading.attr="disabled" style="font-size:11px; color:#ffffff; background:#185FA5; border:none; border-radius:6px; padding:4px 10px; cursor:pointer;">Save</button>
                                        <button type="button" wire:click="cancelAddMedication" wire:loading.attr="disabled" style="font-size:11px; color:#6b7280; background:none; border:none; cursor:pointer;">Cancel</button>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            {{-- 6. Note --}}
            <div id="section-note">
            @if (! $this->editingNote)
                <div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; margin-bottom:12px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <p style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.07em; margin:0;">Note</p>
                        <button type="button" wire:click="editNote" style="font-size:12px; color:#9ca3af; background:none; border:none; cursor:pointer; display:flex; align-items:center; gap:4px;">
                            ✎ Edit
                        </button>
                    </div>

                    @if ($patient->note)
                        <p style="font-size:13px; color:#111827; white-space:pre-wrap;">{{ $patient->note }}</p>
                    @else
                        <p style="font-size:13px; color:#9ca3af; font-style:italic;">No general notes added yet.</p>
                    @endif
                </div>
            @else
                <div style="background:#ffffff; border:1px solid #e5e7eb; border-radius:12px; padding:20px 24px; margin-bottom:12px;">
                    <p style="font-size:11px; font-weight:500; color:#9ca3af; text-transform:uppercase; letter-spacing:0.07em; margin:0 0 16px 0;">
                        Note
                    </p>

                    <textarea wire:model="profileForm_note" rows="5" placeholder="Add a general note about this patient..." style="width:100%; border:1px solid #e5e7eb; border-radius:8px; padding:8px 12px; font-size:13px; color:#111827; background:#ffffff; outline:none; resize:vertical; margin-bottom:16px; box-sizing:border-box;"></textarea>
                    @error('profileForm_note')
                        <p style="font-size:11px; color:#dc2626; margin-top:3px;">{{ $message }}</p>
                    @enderror

                    <div style="display:flex; justify-content:flex-end; gap:10px;">
                        <button type="button" wire:click="cancelNote" wire:loading.attr="disabled" style="font-size:13px; color:#6b7280; cursor:pointer; background:none; border:none; padding:6px 12px;">
                            Cancel
                        </button>
                        <button type="button" wire:click="saveNote" wire:loading.attr="disabled" style="font-size:13px; font-weight:500; color:#ffffff; background:#185FA5; border:none; border-radius:8px; padding:8px 20px; cursor:pointer;">
                            Save changes
                        </button>
                    </div>
                </div>
            @endif
            </div>

            {{-- 7. Patient Records / Folders --}}
            <div class="physio-pp-patient-records">
                <p style="font-size: 10px; font-weight: 500; color: #185fa5; text-transform: uppercase; letter-spacing: 0.07em; margin-bottom: 4px;">
                    Patient records
                </p>
                <p style="font-size: 18px; font-weight: 500; color: var(--color-text-primary); margin-bottom: 4px;">
                    Folders
                </p>
                <p style="font-size: 12px; color: var(--color-text-tertiary); margin-bottom: 16px;">
                    Click a folder to view and manage records.
                </p>

                <div class="physio-pp-folder-grid">
                    <button type="button" class="physio-pp-folder-card" style="background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; cursor: pointer;" @click="showCasesList = true">
                        <div class="physio-pp-folder-icon" style="background: #e6f1fb;">
                            <i class="ti ti-folder" style="color: #185fa5;" aria-hidden="true"></i>
                        </div>
                        <p style="font-size: 13px; font-weight: 500; margin: 0 0 3px; color: var(--color-text-primary);">Cases</p>
                        <p style="font-size: 11px; font-weight: 500; margin: 0 0 4px; color: #185fa5;">{{ $cases->count() }} {{ $cases->count() === 1 ? 'case' : 'cases' }}</p>
                        <p style="font-size: 11px; color: var(--color-text-tertiary); margin: 0;">Injury &amp; rehab episodes</p>
                    </button>

                    <a href="{{ $medicalHistoryUrl }}" class="physio-pp-folder-card" style="background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; cursor: pointer;">
                        <div class="physio-pp-folder-icon" style="background: #faeeda;">
                            <i class="ti ti-heart-rate-monitor" style="color: #854f0b;" aria-hidden="true"></i>
                        </div>
                        <p style="font-size: 13px; font-weight: 500; margin: 0 0 3px; color: var(--color-text-primary);">Medical History</p>
                        <p style="font-size: 11px; font-weight: 500; margin: 0 0 4px; {{ $medicalFilled ? 'color: #854F0B;' : 'color: var(--color-text-tertiary);' }}">
                            {{ $medicalFilled ? 'Filled' : 'Not filled' }}
                        </p>
                        <p style="font-size: 11px; color: var(--color-text-tertiary); margin: 0;">Chronic diseases, allergies</p>
                    </a>

                    <a href="{{ $medicalHistoryUrl }}" class="physio-pp-folder-card" style="background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; cursor: pointer;">
                        <div class="physio-pp-folder-icon" style="background: #fbeaf0;">
                            <i class="ti ti-scissors" style="color: #993556;" aria-hidden="true"></i>
                        </div>
                        <p style="font-size: 13px; font-weight: 500; margin: 0 0 3px; color: var(--color-text-primary);">Surgical History</p>
                        <p style="font-size: 11px; font-weight: 500; margin: 0 0 4px; {{ $surgicalCount > 0 ? 'color: #993556;' : 'color: var(--color-text-tertiary);' }}">
                            {{ $surgicalCount > 0 ? $surgicalCount.' '.($surgicalCount === 1 ? 'record' : 'records') : 'Not filled' }}
                        </p>
                        <p style="font-size: 11px; color: var(--color-text-tertiary); margin: 0;">Past surgeries &amp; dates</p>
                    </a>

                    <a href="{{ $medicalHistoryUrl }}" class="physio-pp-folder-card" style="background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; cursor: pointer;">
                        <div class="physio-pp-folder-icon" style="background: #e1f5ee;">
                            <i class="ti ti-activity" style="color: #0f6e56;" aria-hidden="true"></i>
                        </div>
                        <p style="font-size: 13px; font-weight: 500; margin: 0 0 3px; color: var(--color-text-primary);">Rehabilitation</p>
                        <p style="font-size: 11px; font-weight: 500; margin: 0 0 4px; {{ $rehabCount > 0 ? 'color: #0F6E56;' : 'color: var(--color-text-tertiary);' }}">
                            {{ $rehabCount > 0 ? $rehabCount.' '.($rehabCount === 1 ? 'record' : 'records') : 'Not filled' }}
                        </p>
                        <p style="font-size: 11px; color: var(--color-text-tertiary); margin: 0;">Previous rehab records</p>
                    </a>

                    <a href="{{ $patientNotesUrl }}" class="physio-pp-folder-card" style="background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; cursor: pointer;">
                        <div class="physio-pp-folder-icon" style="background: #eeedfe;">
                            <i class="ti ti-notes" style="color: #534ab7;" aria-hidden="true"></i>
                        </div>
                        <p style="font-size: 13px; font-weight: 500; margin: 0 0 3px; color: var(--color-text-primary);">Clinical Notes</p>
                        <p style="font-size: 11px; font-weight: 500; margin: 0 0 4px; {{ $clinicalNotesCount > 0 ? 'color: #534AB7;' : 'color: var(--color-text-tertiary);' }}">
                            {{ $clinicalNotesCount }} {{ $clinicalNotesCount === 1 ? 'note' : 'notes' }}
                        </p>
                        <p style="font-size: 11px; color: var(--color-text-tertiary); margin: 0;">Session notes &amp; remarks</p>
                    </a>

                    <a href="{{ $patientFilesUrl }}" class="physio-pp-folder-card" style="background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; cursor: pointer;">
                        <div class="physio-pp-folder-icon" style="background: #f1efe8;">
                            <i class="ti ti-files" style="color: #5f5e5a;" aria-hidden="true"></i>
                        </div>
                        <p style="font-size: 13px; font-weight: 500; margin: 0 0 3px; color: var(--color-text-primary);">Documents</p>
                        <p style="font-size: 11px; font-weight: 500; margin: 0 0 4px; {{ $documentsCount > 0 ? 'color: #5F5E5A;' : 'color: var(--color-text-tertiary);' }}">
                            {{ $documentsCount }} {{ $documentsCount === 1 ? 'file' : 'files' }}
                        </p>
                        <p style="font-size: 11px; color: var(--color-text-tertiary); margin: 0;">Scans, reports, uploads</p>
                    </a>
                </div>
            </div>

            {{-- Cases list overlay (Cases folder) --}}
            <div
                class="physio-pp-cases-backdrop"
                x-cloak
                x-show="showCasesList"
                x-transition.opacity
                style="position: fixed; inset: 0; z-index: 40; background: rgba(15, 23, 42, 0.45); display: flex; align-items: center; justify-content: center; padding: 16px;"
                @click.self="showCasesList = false"
            >
                <div
                    style="background-color: #ffffff; border-radius: 12px; max-width: 960px; width: 100%; max-height: 90vh; overflow: hidden; display: flex; flex-direction: column; border: 1px solid #e5e7eb;"
                    @click.stop
                >
                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; border-bottom: 1px solid #e5e7eb;">
                        <p style="margin: 0; font-size: 16px; font-weight: 600; color: var(--color-text-primary);">Cases</p>
                        <button
                            type="button"
                            style="border: none; background: transparent; cursor: pointer; padding: 4px; color: var(--color-text-tertiary);"
                            @click="showCasesList = false"
                            aria-label="Close"
                        >
                            <svg style="width: 22px; height: 22px;" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div style="overflow: auto; padding: 0 18px 18px;">
                        @if ($cases->isNotEmpty())
                            <table style="width: 100%; border-collapse: collapse; margin-top: 8px;">
                                <thead>
                                    <tr>
                                        <th style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-text-tertiary); padding: 8px 8px 8px 0; border-bottom: 1px solid #e5e7eb; text-align: left;">#</th>
                                        <th style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-text-tertiary); padding: 8px; border-bottom: 1px solid #e5e7eb; text-align: left;">Case Title</th>
                                        <th style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-text-tertiary); padding: 8px; border-bottom: 1px solid #e5e7eb; text-align: left;">Body Area</th>
                                        <th style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-text-tertiary); padding: 8px; border-bottom: 1px solid #e5e7eb; text-align: left;">Severity</th>
                                        <th style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-text-tertiary); padding: 8px; border-bottom: 1px solid #e5e7eb; text-align: left;">Status</th>
                                        <th style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-text-tertiary); padding: 8px; border-bottom: 1px solid #e5e7eb; text-align: left;">Start Date</th>
                                        <th style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-text-tertiary); padding: 8px 0 8px 8px; border-bottom: 1px solid #e5e7eb; text-align: left;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($cases as $index => $case)
                                        <tr>
                                            <td style="font-size: 13px; padding: 10px 8px 10px 0; border-bottom: 1px solid #e5e7eb; color: var(--color-text-secondary);">{{ $index + 1 }}</td>
                                            <td style="font-size: 13px; padding: 10px 8px; border-bottom: 1px solid #e5e7eb; font-weight: 500; color: var(--color-text-primary);">{{ $case->title ?: 'Untitled case' }}</td>
                                            <td style="font-size: 13px; padding: 10px 8px; border-bottom: 1px solid #e5e7eb; color: var(--color-text-primary);">
                                                @if ($case->body_area)
                                                    {{ $case->body_area }}
                                                @else
                                                    <span class="physio-pp-mk-dash">—</span>
                                                @endif
                                            </td>
                                            <td style="font-size: 13px; padding: 10px 8px; border-bottom: 1px solid #e5e7eb; color: var(--color-text-primary);">
                                                @if ($case->severity === 'severe')
                                                    Severe
                                                @elseif ($case->severity === 'moderate')
                                                    Moderate
                                                @elseif ($case->severity === 'mild')
                                                    Mild
                                                @else
                                                    <span class="physio-pp-mk-dash">—</span>
                                                @endif
                                            </td>
                                            <td style="font-size: 13px; padding: 10px 8px; border-bottom: 1px solid #e5e7eb; color: var(--color-text-primary);">
                                                @if ($case->status === 'active')
                                                    Active
                                                @elseif ($case->status === 'on_hold')
                                                    On Hold
                                                @else
                                                    Closed
                                                @endif
                                            </td>
                                            <td style="font-size: 13px; padding: 10px 8px; border-bottom: 1px solid #e5e7eb; color: var(--color-text-secondary);">
                                                {{ $case->injury_date?->format('M d, Y') ?? '—' }}
                                            </td>
                                            <td style="font-size: 13px; padding: 10px 0 10px 8px; border-bottom: 1px solid #e5e7eb;">
                                                <a
                                                    href="{{ route('physio.patients.case', ['patient_id' => $patient->id, 'case_id' => $case->id]) }}"
                                                    style="font-size: 12px; font-weight: 500; color: #185fa5; text-decoration: none; border: 0.5px solid #b5d4f4; border-radius: 8px; padding: 4px 10px; display: inline-block;"
                                                >
                                                    View Details
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @else
                            <p style="text-align: center; padding: 32px 12px; font-size: 13px; color: var(--color-text-tertiary); margin: 0;">
                                No cases yet. Use + New Case to create the first case.
                            </p>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if ($this->showCreateCaseModal)
            <div class="physio-case-drawer-backdrop" wire:click.self="closeCreateCaseModal">
                <div class="physio-case-drawer-panel" wire:click.stop>
                    <div class="physio-case-drawer-header">
                        <h2 class="text-lg font-semibold text-gray-900">New Case</h2>
                        <button type="button" class="physio-case-drawer-close" wire:click="closeCreateCaseModal" aria-label="Close">
                            <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <form wire:submit.prevent="createCase" class="physio-case-drawer-form">
                        <div class="physio-case-drawer-body">
                            <div class="mb-4">
                                <label class="physio-pp-field-label" for="case-title">Case title <span class="physio-pp-req">*</span></label>
                                <input id="case-title" type="text" class="physio-pp-input w-full" placeholder="e.g. Left Knee Rehabilitation" wire:model.blur="caseForm.title">
                                @error('caseForm.title')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>

                            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 mb-4">
                                <div>
                                    <label class="physio-pp-field-label" for="case-body-area">Body area <span class="physio-pp-req">*</span></label>
                                    <select id="case-body-area" class="physio-pp-input w-full" wire:model.blur="caseForm.body_area">
                                        <option value="">Select body area</option>
                                        @foreach (['Neck', 'Shoulder', 'Elbow', 'Wrist', 'Hand', 'Upper Back', 'Lower Back', 'Hip', 'Knee', 'Ankle', 'Foot', 'Other'] as $bodyArea)
                                            <option value="{{ $bodyArea }}">{{ $bodyArea }}</option>
                                        @endforeach
                                    </select>
                                    @error('caseForm.body_area')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="physio-pp-field-label" for="case-severity">Severity</label>
                                    <select id="case-severity" class="physio-pp-input w-full" wire:model.blur="caseForm.severity">
                                        <option value="">—</option>
                                        <option value="mild">Mild</option>
                                        <option value="moderate">Moderate</option>
                                        <option value="severe">Severe</option>
                                    </select>
                                    @error('caseForm.severity')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 mb-4">
                                <div>
                                    <label class="physio-pp-field-label" for="case-injury-type">Case type / Injury type</label>
                                    <input id="case-injury-type" type="text" class="physio-pp-input w-full" wire:model.blur="caseForm.injury_type">
                                    @error('caseForm.injury_type')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label class="physio-pp-field-label" for="case-injury-date">Case date</label>
                                    <input id="case-injury-date" type="date" class="physio-pp-input w-full" wire:model.blur="caseForm.injury_date">
                                    @error('caseForm.injury_date')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="physio-pp-field-label" for="case-cause">Cause</label>
                                <input id="case-cause" type="text" class="physio-pp-input w-full" wire:model.blur="caseForm.cause">
                                @error('caseForm.cause')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>

                            <div class="mb-4">
                                <label class="physio-pp-field-label" for="case-diagnose">Diagnosis</label>
                                <textarea id="case-diagnose" class="physio-pp-input physio-pp-textarea w-full" rows="3" wire:model.blur="caseForm.diagnose"></textarea>
                                @error('caseForm.diagnose')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>

                            <div class="mb-4">
                                <label class="physio-pp-field-label" for="case-notes">Notes</label>
                                <textarea id="case-notes" class="physio-pp-input physio-pp-textarea w-full" rows="3" wire:model.blur="caseForm.notes"></textarea>
                                @error('caseForm.notes')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        <div class="physio-case-drawer-footer">
                            <button type="button" class="text-sm font-medium text-gray-600 hover:text-gray-800 px-2" wire:click="closeCreateCaseModal">Cancel</button>
                            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg px-4 py-2" wire:loading.attr="disabled">Create Case</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-filament::page>
