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

    <div
        class="patients-page page-container"
        data-folder-base-url="{{ \App\Filament\Physio\Patients\Pages\PatientFolder::getUrl(panel: 'physio') }}"
        data-patient-id="{{ $patientId }}"
        data-folders='@json($folders)'
        x-data="physioProfilePage($el)"
    >
        @if ($patient)
        @php
            $cases = $this->cases;
            $natRead = $patient->nationality;
            $natDisplay = match ($natRead) {
                'L' => 'L',
                'Syr' => 'Syr.',
                'Pal' => 'Pal.',
                null, '' => null,
                default => $natRead,
            };
        @endphp
        <div class="physio-pp-page-wrap">
            <div class="patient-summary-card">
                <div class="patient-summary-header">
                    <div class="patient-identity">
                        <div class="patient-avatar-lg">{{ strtoupper($patient->initials()) }}</div>
                        <div>
                            <p class="page-eyebrow">Patient Profile</p>
                            <h2 class="patient-name">{{ $patient->fullName() }}</h2>
                            <div class="physio-pp-header-pills" aria-label="Patient identifiers">
                                <span class="physio-pp-header-pill">
                                    <span class="physio-pp-header-pill-label">File No</span>
                                    <span class="physio-pp-header-pill-value">{{ $patient->file_no }}</span>
                                </span>
                                <span class="physio-pp-header-pill">
                                    <span class="physio-pp-header-pill-label">Phy Code</span>
                                    <span class="physio-pp-header-pill-value">
                                        @if ($patient->physio_code)
                                            {{ $patient->physio_code }}
                                        @else
                                            <span class="physio-pp-dash">—</span>
                                        @endif
                                    </span>
                                </span>
                            </div>
                            <p class="patient-basic-line">
                                {{ $patient->age }} years
                                @if ($patient->gender)
                                    • {{ ucfirst((string) $patient->gender) }}
                                @endif
                                @if ($patient->phone)
                                    • {{ $patient->phone }}
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="patient-summary-actions">
                        <button class="secondary-btn" type="button" wire:click="openPatientInfoSection">Edit Patient</button>
                        <button class="danger-btn" type="button">Delete Patient</button>
                    </div>
                </div>

                <div class="patient-activity-grid">
                    <div class="activity-card">
                        <span class="label">Last session</span>
                        <span class="value">—</span>
                        <span class="meta">No sessions recorded yet.</span>
                    </div>
                    <div class="activity-card">
                        <span class="label">Next appointment</span>
                        <span class="value">—</span>
                        <span class="meta">Schedule from Appointments.</span>
                    </div>
                    <div class="activity-card quick-actions-card">
                        <span class="label">Quick actions</span>
                        <div class="quick-actions">
                            <button class="secondary-btn" type="button">Add Note</button>
                            <button class="secondary-btn" type="button">Upload File</button>
                            <button class="secondary-btn" type="button">Schedule Appointment</button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Section 1: Patient Info --}}
            <div id="section-patient-info" class="physio-pp-section-card bg-white rounded-xl border border-gray-100 shadow-sm p-6">
                <div class="physio-pp-section-header">
                    <h3 class="physio-pp-section-title">Patient Info</h3>
                    @if (! $this->editingPatientInfo)
                        <button type="button" wire:click="editPatientInfo" class="physio-pp-edit-btn">
                            <svg class="physio-pp-icon-pencil" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                            </svg>
                            Edit
                        </button>
                    @endif
                </div>

                @if ($this->editingPatientInfo)
                    <div class="physio-pp-edit-grid physio-pp-edit-grid--2">
                        <div>
                            <label class="physio-pp-field-label" for="pi-file">File no <span class="physio-pp-req">*</span></label>
                            <input id="pi-file" type="text" class="physio-pp-input" wire:model.blur="profileForm.file_no">
                            @error('profileForm.file_no')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="physio-pp-field-label" for="pi-code">Physio code</label>
                            <input id="pi-code" type="text" class="physio-pp-input" wire:model.blur="profileForm.physio_code">
                            @error('profileForm.physio_code')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="physio-pp-patient-info-grid physio-pp-patient-info-grid--edit">
                        <div class="physio-pp-patient-info-col">
                            <div>
                                <label class="physio-pp-field-label" for="pi-first">First name <span class="physio-pp-req">*</span></label>
                                <input id="pi-first" type="text" class="physio-pp-input" wire:model.blur="profileForm.first_name">
                                @error('profileForm.first_name')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-middle">Middle name</label>
                                <input id="pi-middle" type="text" class="physio-pp-input" wire:model.blur="profileForm.middle_name">
                                @error('profileForm.middle_name')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-last">Last name <span class="physio-pp-req">*</span></label>
                                <input id="pi-last" type="text" class="physio-pp-input" wire:model.blur="profileForm.last_name">
                                @error('profileForm.last_name')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-dob">Date of birth <span class="physio-pp-req">*</span></label>
                                <input id="pi-dob" type="date" class="physio-pp-input" wire:model.blur="profileForm.dob">
                                @error('profileForm.dob')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-address">Address</label>
                                <input id="pi-address" type="text" class="physio-pp-input" wire:model.blur="profileForm.address">
                                @error('profileForm.address')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-prof">Profession</label>
                                <input id="pi-prof" type="text" class="physio-pp-input" wire:model.blur="profileForm.profession">
                                @error('profileForm.profession')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-marital">Social status</label>
                                <select id="pi-marital" class="physio-pp-input" wire:model.blur="profileForm.marital_status">
                                    <option value="">—</option>
                                    <option value="single">Single</option>
                                    <option value="married">Married</option>
                                    <option value="divorced">Divorced</option>
                                    <option value="widowed">Widowed</option>
                                </select>
                                @error('profileForm.marital_status')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-children">Nb of children</label>
                                <input id="pi-children" type="number" min="0" class="physio-pp-input" wire:model.blur="profileForm.nb_children">
                                @error('profileForm.nb_children')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div class="physio-pp-patient-info-col">
                            <fieldset class="physio-pp-fieldset-reset">
                                <legend class="physio-pp-field-label">Nationality</legend>
                                <div class="physio-pp-radio-row" role="radiogroup" aria-label="Nationality">
                                    <label class="physio-pp-radio-chip"><input type="radio" wire:model.live="profileForm.nationality" value="L"> <span>L</span></label>
                                    <label class="physio-pp-radio-chip"><input type="radio" wire:model.live="profileForm.nationality" value="Syr"> <span>Syr.</span></label>
                                    <label class="physio-pp-radio-chip"><input type="radio" wire:model.live="profileForm.nationality" value="Pal"> <span>Pal.</span></label>
                                    <label class="physio-pp-radio-chip"><input type="radio" wire:model.live="profileForm.nationality" value="Other"> <span>Other</span></label>
                                </div>
                                @error('profileForm.nationality')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </fieldset>
                            @if (($profileForm['nationality'] ?? '') === 'Other')
                                <div class="physio-pp-nationality-other">
                                    <label class="physio-pp-field-label" for="pi-nat-other">Specify</label>
                                    <input id="pi-nat-other" type="text" class="physio-pp-input" wire:model.blur="profileForm.nationality_other">
                                    @error('profileForm.nationality_other')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                                </div>
                            @endif
                            <fieldset class="physio-pp-fieldset-reset">
                                <legend class="physio-pp-field-label">Gender <span class="physio-pp-req">*</span></legend>
                                <div class="physio-pp-radio-row" role="radiogroup" aria-label="Gender">
                                    <label class="physio-pp-radio-chip"><input type="radio" wire:model="profileForm.gender" value="female"> <span>F</span></label>
                                    <label class="physio-pp-radio-chip"><input type="radio" wire:model="profileForm.gender" value="male"> <span>M</span></label>
                                </div>
                                @error('profileForm.gender')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </fieldset>
                            <div>
                                <label class="physio-pp-field-label" for="pi-phone">Tel. <span class="physio-pp-req">*</span></label>
                                <input id="pi-phone" type="tel" placeholder="+961…" class="physio-pp-input" wire:model.blur="profileForm.phone">
                                @error('profileForm.phone')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-family-tel">Family Tel.</label>
                                <input id="pi-family-tel" type="tel" placeholder="+…" class="physio-pp-input" wire:model.blur="profileForm.family_tel">
                                @error('profileForm.family_tel')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-edu">Level of education</label>
                                <input id="pi-edu" type="text" class="physio-pp-input" wire:model.blur="profileForm.educational_level">
                                @error('profileForm.educational_level')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-mother">Mother name</label>
                                <input id="pi-mother" type="text" class="physio-pp-input" wire:model.blur="profileForm.mother_name">
                                @error('profileForm.mother_name')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-father">Father name</label>
                                <input id="pi-father" type="text" class="physio-pp-input" wire:model.blur="profileForm.father_name">
                                @error('profileForm.father_name')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-first-visit">Date of 1st visit</label>
                                <input id="pi-first-visit" type="date" class="physio-pp-input" wire:model.blur="profileForm.first_visit_date">
                                @error('profileForm.first_visit_date')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="physio-pp-field-label" for="pi-email">Patient email (record)</label>
                                <input id="pi-email" type="email" class="physio-pp-input" wire:model.blur="profileForm.email">
                                @error('profileForm.email')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>
                    <div class="physio-pp-section-actions">
                        <button type="button" wire:click="cancelPatientInfo" class="physio-pp-btn-cancel">Cancel</button>
                        <button type="button" wire:click="savePatientInfo" wire:loading.attr="disabled" class="physio-pp-btn-save">Save changes</button>
                    </div>
                @else
                    <div class="physio-pp-patient-info-grid">
                        <div class="physio-pp-patient-info-col">
                            <div>
                                <p class="physio-pp-read-label">Full name</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->fullName() }}</p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">DOB</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">
                                    @if ($patient->dob)
                                        {{ $patient->dob->format('Y-m-d') }}
                                    @else
                                        <span class="physio-pp-dash">—</span>
                                    @endif
                                </p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Address</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">
                                    @if ($patient->address)
                                        {{ $patient->address }}
                                    @else
                                        <span class="physio-pp-dash">—</span>
                                    @endif
                                </p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Profession</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">
                                    @if ($patient->profession)
                                        {{ $patient->profession }}
                                    @else
                                        <span class="physio-pp-dash">—</span>
                                    @endif
                                </p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Social status</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->marital_status ? ucfirst((string) $patient->marital_status) : '—' }}</p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Nb of children</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->nb_children !== null ? $patient->nb_children : '—' }}</p>
                            </div>
                        </div>
                        <div class="physio-pp-patient-info-col">
                            <div>
                                <p class="physio-pp-read-label">Nationality</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">
                                    @if ($natDisplay !== null && $natDisplay !== '')
                                        <span class="physio-pp-badge-read">{{ $natDisplay }}</span>
                                    @else
                                        <span class="physio-pp-dash">—</span>
                                    @endif
                                </p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Gender</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">
                                    @if ($patient->gender === 'female')
                                        <span class="physio-pp-badge-read">F</span>
                                    @elseif ($patient->gender === 'male')
                                        <span class="physio-pp-badge-read">M</span>
                                    @else
                                        <span class="physio-pp-dash">—</span>
                                    @endif
                                </p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Tel.</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->phone ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Family Tel.</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->family_tel ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Level of education</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->educational_level ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Mother name</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->mother_name ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Father name</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->father_name ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Date of 1st visit</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->first_visit_date?->format('Y-m-d') ?? '—' }}</p>
                            </div>
                            <div>
                                <p class="physio-pp-read-label">Patient email (record)</p>
                                <p class="physio-pp-read-value text-sm font-medium text-gray-800">
                                    @if ($patient->email)
                                        {{ $patient->email }}
                                    @else
                                        <span class="physio-pp-dash">—</span>
                                    @endif
                                </p>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            {{-- Section 2: Referral & Diagnosis --}}
            <div class="physio-pp-section-card bg-white rounded-xl border border-gray-100 shadow-sm p-6">
                <div class="physio-pp-section-header">
                    <h3 class="physio-pp-section-title">Referral &amp; Diagnosis</h3>
                    @if (! $this->editingReferral)
                        <button type="button" wire:click="editReferral" class="physio-pp-edit-btn">
                            <svg class="physio-pp-icon-pencil" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                            </svg>
                            Edit
                        </button>
                    @endif
                </div>

                @if ($this->editingReferral)
                    <div class="physio-pp-referral-grid">
                        <div>
                            <label class="physio-pp-field-label" for="rf-referred">Referred by Dr.</label>
                            <input id="rf-referred" type="text" class="physio-pp-input" wire:model.blur="profileForm.reffered_by">
                            @error('profileForm.reffered_by')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="physio-pp-field-label" for="rf-date">Date Ref.</label>
                            <input id="rf-date" type="date" class="physio-pp-input" wire:model.blur="profileForm.referred_date">
                            @error('profileForm.referred_date')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="physio-pp-referral-diagnosis">
                        <label class="physio-pp-field-label" for="rf-dx">Diagnosis</label>
                        <textarea id="rf-dx" class="physio-pp-input physio-pp-textarea" rows="5" wire:model.blur="profileForm.diagnosis"></textarea>
                        @error('profileForm.diagnosis')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="physio-pp-section-actions">
                        <button type="button" wire:click="cancelReferral" class="physio-pp-btn-cancel">Cancel</button>
                        <button type="button" wire:click="saveReferral" wire:loading.attr="disabled" class="physio-pp-btn-save">Save changes</button>
                    </div>
                @else
                    <div class="physio-pp-referral-grid">
                        <div>
                            <p class="physio-pp-read-label">Referred by Dr.</p>
                            <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->reffered_by ?: '—' }}</p>
                        </div>
                        <div>
                            <p class="physio-pp-read-label">Date Ref.</p>
                            <p class="physio-pp-read-value text-sm font-medium text-gray-800">{{ $patient->referred_date?->format('Y-m-d') ?? '—' }}</p>
                        </div>
                    </div>
                    <div class="physio-pp-referral-diagnosis">
                        <p class="physio-pp-read-label">Diagnosis</p>
                        <p class="physio-pp-read-value text-sm font-medium text-gray-800 physio-pp-read-multiline">
                            @if ($patient->diagnosis)
                                {{ $patient->diagnosis }}
                            @else
                                <span class="physio-pp-dash">—</span>
                            @endif
                        </p>
                    </div>
                @endif
            </div>

            {{-- Section 3: Medical History --}}
            <div class="physio-pp-section-card bg-white rounded-xl border border-gray-100 shadow-sm p-6">
                <div class="physio-pp-section-header">
                    <div>
                        <h3 class="physio-pp-section-title">Medical History · معلومات طبية</h3>
                        <p class="physio-pp-section-lead">Personal health history and current diagnosis</p>
                    </div>
                </div>
                <p class="physio-pp-medical-guidance text-gray-500 text-sm leading-relaxed">
                    Child: pregnancy, delivery, incubator, congenital defects, developmental milestones.
                    Adult: causes, CVA, coma, trauma, date of injury, hospitalization, chronic problems, surgeries.
                </p>
                <div class="physio-pp-medical-actions">
                    <a
                        href="{{ \App\Filament\Physio\Patients\Pages\PatientMedicalHistory::getUrl(['patient_id' => $patientId]) }}"
                        class="physio-pp-btn-save physio-pp-btn-save--inline"
                    >
                        View Medical History
                    </a>
                </div>
            </div>

            {{-- Section 4: Medication / Antecedents --}}
            <div class="physio-pp-section-card bg-white rounded-xl border border-gray-100 shadow-sm p-6">
                <div class="physio-pp-section-header">
                    <h3 class="physio-pp-section-title">Medication / Antecedents</h3>
                </div>
                <div class="physio-pp-table-wrap">
                    <table class="physio-pp-medication-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Medicine</th>
                                <th>Start date</th>
                                <th>Dose and frequency</th>
                                <th>Comments (allergic to…)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($patient->medicationHistory as $med)
                                @php
                                    $doseLine = trim(trim((string) ($med->dosage ?? '')).' '.trim((string) ($med->frequency ?? '')));
                                @endphp
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $med->medicationm_name }}</td>
                                    <td>{{ $med->start_date?->format('Y-m-d') ?? '—' }}</td>
                                    <td>{{ $doseLine !== '' ? $doseLine : '—' }}</td>
                                    <td><span class="physio-pp-dash">—</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="physio-pp-table-empty">No medication records yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="physio-pp-medical-actions">
                    <a
                        href="{{ \App\Filament\Physio\Patients\Pages\PatientCases::getUrl(['patient_id' => $patientId]) }}"
                        class="physio-pp-btn-save physio-pp-btn-save--inline"
                    >
                        Add Medication
                    </a>
                </div>
            </div>

            {{-- Note --}}
            <div class="physio-pp-section-card bg-white rounded-xl border border-gray-100 shadow-sm p-6">
                <div class="physio-pp-section-header">
                    <h3 class="physio-pp-section-title">Note</h3>
                    @if (! $this->editingNote)
                        <button type="button" wire:click="editNote" class="physio-pp-edit-btn">
                            <svg class="physio-pp-icon-pencil" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                            </svg>
                            Edit
                        </button>
                    @endif
                </div>

                @if ($this->editingNote)
                    <div class="physio-pp-note-edit">
                        <textarea class="physio-pp-input physio-pp-textarea" rows="5" wire:model.blur="profileForm.note"></textarea>
                        @error('profileForm.note')<p class="physio-pp-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="physio-pp-section-actions">
                        <button type="button" wire:click="cancelNote" class="physio-pp-btn-cancel">Cancel</button>
                        <button type="button" wire:click="saveNote" wire:loading.attr="disabled" class="physio-pp-btn-save">Save changes</button>
                    </div>
                @else
                    @if ($patient->note)
                        <p class="physio-pp-note-read">{{ $patient->note }}</p>
                    @else
                        <p class="physio-pp-read-value"><span class="physio-pp-dash">—</span></p>
                    @endif
                @endif
            </div>

            {{-- Cases --}}
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                    <h3 class="text-sm font-semibold text-gray-400 uppercase tracking-wider">
                        Cases
                    </h3>
                    <button
                        type="button"
                        wire:click="openCreateCaseModal"
                        class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg px-4 py-2"
                    >
                        + New Case
                    </button>
                </div>

                @if ($cases->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50 border-b border-gray-100">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider w-8">#</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Case Title</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Body Area</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Severity</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Start Date</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                @foreach ($cases as $index => $case)
                                    <tr class="hover:bg-gray-50 transition-colors {{ $case->status !== 'active' ? 'opacity-60' : '' }}">
                                        <td class="px-6 py-4 text-sm text-gray-400">{{ $index + 1 }}</td>
                                        <td class="px-6 py-4">
                                            <span class="text-sm font-medium text-gray-900">{{ $case->title ?: 'Untitled case' }}</span>
                                        </td>
                                        <td class="px-6 py-4">
                                            @if ($case->body_area)
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">
                                                    {{ $case->body_area }}
                                                </span>
                                            @else
                                                <span class="text-gray-300">—</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4">
                                            @if ($case->severity === 'severe')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-50 text-red-700">Severe</span>
                                            @elseif ($case->severity === 'moderate')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-50 text-yellow-700">Moderate</span>
                                            @elseif ($case->severity === 'mild')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-50 text-green-700">Mild</span>
                                            @else
                                                <span class="text-gray-300">—</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4">
                                            @if ($case->status === 'active')
                                                <span class="flex items-center gap-1.5 text-xs font-medium text-green-700">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span> Active
                                                </span>
                                            @elseif ($case->status === 'on_hold')
                                                <span class="flex items-center gap-1.5 text-xs font-medium text-yellow-700">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-yellow-500"></span> On Hold
                                                </span>
                                            @else
                                                <span class="flex items-center gap-1.5 text-xs font-medium text-gray-400">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-gray-300"></span> Closed
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-500">
                                            {{ $case->injury_date?->format('M d, Y') ?? '—' }}
                                        </td>
                                        <td class="px-6 py-4">
                                            <a
                                                href="{{ route('physio.patients.case', ['patient_id' => $patient->id, 'case_id' => $case->id]) }}"
                                                class="text-sm font-medium text-blue-600 hover:text-blue-800 border border-blue-200 rounded-lg px-3 py-1.5 hover:bg-blue-50 transition-colors inline-block"
                                            >
                                                View Details
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div style="padding: 3rem 1.5rem; text-align: center;">
                        <p style="color: #6b7280; font-size: 0.875rem; font-weight: 500;">
                            No cases yet.
                        </p>
                        <p style="color: #9ca3af; font-size: 0.75rem; margin-top: 0.25rem;">
                            Click + New Case to create the first case for this patient.
                        </p>
                    </div>
                @endif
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

        <div class="folder-header-row page-header">
            <div>
                <p class="page-eyebrow">Patient Records</p>
                <h2 class="section-title">Folders</h2>
                <p class="page-subtitle">Open notes and file folders by category.</p>
            </div>

            <div class="page-actions">
                <button
                    class="secondary-btn"
                    type="button"
                    x-on:click="openCreateFolderModal()"
                >
                    New Folder
                </button>
            </div>
        </div>

        <div class="folder-grid">
            <template x-for="folder in folders" :key="folder.id">
                <a
                    class="folder-item folder-card-link"
                    :href="folderUrl(folder)"
                >
                    <div class="folder-icon">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="#2563eb" aria-hidden="true">
                            <path d="M10 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-8l-2-2z"/>
                        </svg>
                    </div>
                    <div class="folder-copy">
                        <div class="folder-name" x-text="folderTitle(folder)"></div>
                        <div class="folder-count" x-text="folderCountLabel(folder)"></div>
                        <div class="folder-description" x-text="folderDescription(folder.type)"></div>
                    </div>
                </a>
            </template>
        </div>

        <div
            class="modal-backdrop"
            x-cloak
            x-show="showCreateFolderModal"
            x-transition.opacity
            x-on:click.self="closeCreateFolderModal()"
            x-on:keydown.escape.window="closeCreateFolderModal()"
        >
            <div class="modal-panel" x-show="showCreateFolderModal" x-transition.scale.origin.top>
                <div class="modal-header">
                    <div>
                        <p class="page-eyebrow">New Folder</p>
                        <h3>Create Folder</h3>
                        <p class="page-subtitle">Add a notes or files folder for this patient.</p>
                    </div>
                </div>

                <form class="folder-form" x-on:submit.prevent="createFolder()">
                    <div class="field-group">
                        <label class="field-label" for="folder-name">Folder Name</label>
                        <input
                            id="folder-name"
                            type="text"
                            class="field-input"
                            placeholder="Enter folder name"
                            x-model="folderName"
                        >
                        <p class="field-error" x-show="folderError" x-text="folderError"></p>
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="folder-type">Folder Type</label>
                        <select id="folder-type" class="field-input" x-model="folderType">
                            <option value="notes">notes</option>
                            <option value="files">files</option>
                        </select>
                    </div>

                    <div class="modal-actions">
                        <button
                            class="secondary-btn"
                            type="button"
                            x-on:click="closeCreateFolderModal()"
                        >
                            Cancel
                        </button>
                        <button class="primary-btn" type="submit">Create Folder</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="{{ asset('js/filament/filament/profile.js') }}"></script>
</x-filament::page>
