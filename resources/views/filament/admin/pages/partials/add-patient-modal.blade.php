<x-form-modal
    title="Add patient"
    title-help="Search needs any 1 field. Create patient needs the fields marked with * (plus phone or a complete guardian set). Assign a therapist before creating."
    alpine-show="createModalOpen"
    alpine-close-method="closeCreateModal"
    wire-reset-method="resetAddModal"
    lock-when="patientSearchSubmitting || patientCreateSubmitting || patientStateSubmitting || forceCreateStateSubmitting || createPatientDirectlySubmitting"
    dialog-id="admin-ap"
>
    <div class="tm-section">
        <p class="tm-section__title">Patient information</p>
        <div class="tm-grid">
            <div class="tm-field tm-field--full">
                <label for="admin-ap-phone" class="tm-label">
                    Phone number <span class="tm-hint">(optional if a complete guardian set is provided below)</span>
                </label>
                <x-phone-country-input id="admin-ap-phone" model="addForm_phone" :value="$addForm_phone ?? ''" class="tm-input @error('addForm_phone') is-invalid @enderror" placeholder="81 234 567 or leave blank to search by name" />
                @error('addForm_phone')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-grid tm-grid--names">
                <div class="tm-field">
                    <label for="admin-ap-first-name" class="tm-label">
                        First name <span class="tm-required">*</span>
                    </label>
                    <input
                        id="admin-ap-first-name"
                        name="first_name"
                        type="text"
                        wire:model="addForm_firstName"
                        placeholder="First name"
                        autocomplete="off"
                        maxlength="100"
                        class="tm-input @error('addForm_firstName') is-invalid @enderror"
                        x-name-capitalize
                        @disabled($addExistingSelected)
                    />
                    @error('addForm_firstName')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="tm-field">
                    <label for="admin-ap-middle-name" class="tm-label">
                        Middle name <span class="tm-hint">(optional)</span>
                    </label>
                    <input
                        id="admin-ap-middle-name"
                        name="middle_name"
                        type="text"
                        wire:model="addForm_middleName"
                        placeholder="Middle name"
                        autocomplete="off"
                        maxlength="100"
                        class="tm-input @error('addForm_middleName') is-invalid @enderror"
                        x-name-capitalize
                        @disabled($addExistingSelected)
                    />
                    @error('addForm_middleName')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="tm-field">
                    <label for="admin-ap-last-name" class="tm-label">
                        Last name <span class="tm-required">*</span>
                    </label>
                    <input
                        id="admin-ap-last-name"
                        name="last_name"
                        type="text"
                        wire:model="addForm_lastName"
                        placeholder="Last name"
                        autocomplete="off"
                        maxlength="100"
                        class="tm-input @error('addForm_lastName') is-invalid @enderror"
                        x-name-capitalize
                        @disabled($addExistingSelected)
                    />
                    @error('addForm_lastName')
                        <span class="tm-error">{{ $message }}</span>
                    @enderror
                </div>
            </div>

            <div class="tm-field">
                <label for="admin-ap-dob" class="tm-label">
                    Date of birth <span class="tm-required">*</span>
                </label>
                <input
                    id="admin-ap-dob"
                    name="date_of_birth"
                    type="date"
                    wire:model="addForm_dob"
                    min="1900-01-01"
                    max="{{ now()->subDay()->toDateString() }}"
                    class="tm-input @error('addForm_dob') is-invalid @enderror"
                    @disabled($addExistingSelected)
                />
                @error('addForm_dob')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-field">
                <label for="admin-ap-gender" class="tm-label">
                    Gender <span class="tm-required">*</span>
                </label>
                <select
                    id="admin-ap-gender"
                    name="gender"
                    wire:model="addForm_gender"
                    class="tm-input @error('addForm_gender') is-invalid @enderror"
                    @disabled($addExistingSelected)
                >
                    <option value="">— Select —</option>
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                </select>
                @error('addForm_gender')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-field tm-field--full">
                <label for="admin-ap-email" class="tm-label">
                    Email <span class="tm-hint">(optional)</span>
                </label>
                <input
                    id="admin-ap-email"
                    name="email"
                    type="email"
                    wire:model="addForm_email"
                    placeholder="email@example.com"
                    autocomplete="off"
                    maxlength="255"
                    class="tm-input @error('addForm_email') is-invalid @enderror"
                    @disabled($addExistingSelected)
                />
                @error('addForm_email')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-field">
                <p class="tm-label">
                    Practice setting <span class="tm-required">*</span>
                </p>
                <p class="tm-hint tm-hint--section">Select at least one. Patients can be both clinic and private.</p>
                <div
                    class="tm-practice-check-group @if ($errors->has('addForm_isClinicPatient') || $errors->has('addForm_isPrivatePatient')) is-invalid @endif"
                    role="group"
                    aria-label="Practice setting"
                >
                    <label for="admin-ap-is-clinic-patient" class="tm-export-check tm-practice-check">
                        <input
                            id="admin-ap-is-clinic-patient"
                            name="is_clinic_patient"
                            type="checkbox"
                            wire:model="addForm_isClinicPatient"
                        />
                        <span>Clinic patient</span>
                    </label>
                    <label for="admin-ap-is-private-patient" class="tm-export-check tm-practice-check">
                        <input
                            id="admin-ap-is-private-patient"
                            name="is_private_patient"
                            type="checkbox"
                            wire:model="addForm_isPrivatePatient"
                        />
                        <span>Private patient</span>
                    </label>
                </div>
                @if ($errors->has('addForm_isClinicPatient') || $errors->has('addForm_isPrivatePatient'))
                    <span class="tm-error">{{ $errors->first('addForm_isClinicPatient') ?: $errors->first('addForm_isPrivatePatient') }}</span>
                @endif
            </div>

            <div class="tm-field">
                <label id="admin-ap-therapist-label" class="tm-label" for="admin-ap-therapist-trigger">
                    Therapist <span class="tm-required">*</span>
                </label>
                <div
                    class="tm-therapist-combobox"
                    x-data="{
                        open: false,
                        query: '',
                        options: @js($therapistOptions ?? []),
                        matches() {
                            const q = this.query.trim().toLowerCase();
                            if (q === '') {
                                return this.options;
                            }
                            return this.options.filter((row) => {
                                const haystack = [
                                    row.name || '',
                                    row.email || '',
                                    row.phone || '',
                                    row.type || '',
                                ].join(' ').toLowerCase();
                                return haystack.includes(q);
                            });
                        },
                        select(row) {
                            $wire.selectAddTherapist(Number(row.profile_id), String(row.name || ''));
                            this.open = false;
                            this.query = '';
                        },
                    }"
                    x-on:keydown.escape.window="open = false"
                    x-on:click.outside="open = false"
                >
                    <button
                        id="admin-ap-therapist-trigger"
                        type="button"
                        class="tm-therapist-combobox__trigger tm-input @error('addTherapistProfileId') is-invalid @enderror"
                        x-bind:class="{ 'tm-therapist-combobox__trigger--open': open }"
                        x-on:click="open = !open; if (open) { $nextTick(() => $refs.therapistQuery?.focus()) }"
                        x-bind:aria-expanded="open.toString()"
                        aria-haspopup="listbox"
                        aria-labelledby="admin-ap-therapist-label"
                    >
                        <span
                            class="tm-therapist-combobox__value"
                            x-bind:class="{ 'tm-therapist-combobox__value--placeholder': {{ $addTherapistProfileId > 0 ? 'false' : 'true' }} }"
                        >
                            @if ($addTherapistProfileId > 0 && $addTherapistSearch !== '')
                                {{ $addTherapistSearch }}
                            @else
                                Select therapist…
                            @endif
                        </span>
                        <x-ui.icon name="chevron-right" class="tm-therapist-combobox__chevron" />
                    </button>

                    <div
                        class="tm-therapist-combobox__panel"
                        x-show="open"
                        x-cloak
                        x-transition.opacity.duration.120ms
                        role="listbox"
                        aria-labelledby="admin-ap-therapist-label"
                    >
                        <div class="tm-therapist-combobox__search">
                            <input
                                type="search"
                                class="tm-input tm-therapist-combobox__search-input"
                                placeholder="Search by name, phone or email…"
                                autocomplete="off"
                                x-ref="therapistQuery"
                                x-model="query"
                                x-on:keydown.escape.stop="open = false"
                            />
                        </div>

                        <ul class="tm-therapist-combobox__list">
                            <template x-for="row in matches()" :key="row.profile_id">
                                <li>
                                    <button
                                        type="button"
                                        class="tm-therapist-combobox__option"
                                        role="option"
                                        x-on:click="select(row)"
                                    >
                                        <span class="tm-therapist-combobox__option-name" x-text="row.name"></span>
                                        <span
                                            class="tm-therapist-combobox__option-meta"
                                            x-show="row.type"
                                            x-text="row.type"
                                        ></span>
                                    </button>
                                </li>
                            </template>
                        </ul>

                        <p
                            class="tm-therapist-combobox__empty"
                            x-show="matches().length === 0"
                            x-cloak
                        >
                            No therapists match.
                        </p>
                    </div>
                </div>
                @error('addTherapistProfileId')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>
        </div>
    </div>

    <div class="tm-divider"></div>

    <div class="tm-section">
        <p class="tm-section__title">Account access</p>
        <div class="tm-grid">
            <div class="tm-field">
                <label for="admin-ap-password" class="tm-label">Password</label>
                <div
                    class="tm-input-wrap"
                    x-data="{
                        show: false,
                        generatePassword() {
                            const alphabet = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%';
                            const bytes = new Uint32Array(14);
                            crypto.getRandomValues(bytes);
                            let password = '';
                            for (const byte of bytes) {
                                password += alphabet[byte % alphabet.length];
                            }
                            $wire.setGeneratedPassword(password);
                            this.show = true;
                        },
                    }"
                >
                    <input
                        id="admin-ap-password"
                        name="password"
                        x-bind:type="show ? 'text' : 'password'"
                        wire:model="addForm_password"
                        autocomplete="new-password"
                        class="tm-input tm-input--with-actions @error('addForm_password') is-invalid @enderror"
                        @disabled($addExistingSelected)
                    />
                    <div class="tm-input-actions">
                        <button
                            type="button"
                            class="tm-input-toggle"
                            x-on:click="generatePassword()"
                            @disabled($addExistingSelected)
                            title="Generate password"
                            aria-label="Generate password"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z"/>
                            </svg>
                        </button>
                        <button
                            type="button"
                            class="tm-input-toggle"
                            x-on:click="show = !show"
                            x-bind:aria-label="show ? 'Hide password' : 'Show password'"
                            x-bind:aria-pressed="show.toString()"
                            title="Show or hide password"
                        >
                            <svg x-show="!show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                            </svg>
                            <svg x-show="show" x-cloak viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                            </svg>
                        </button>
                    </div>
                </div>
                @error('addForm_password')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="tm-field">
                <label for="admin-ap-password-confirmation" class="tm-label">Confirm password</label>
                <div class="tm-input-wrap" x-data="{ show: false }">
                    <input
                        id="admin-ap-password-confirmation"
                        name="password_confirmation"
                        x-bind:type="show ? 'text' : 'password'"
                        wire:model="addForm_password_confirmation"
                        autocomplete="new-password"
                        class="tm-input tm-input--password @error('addForm_password_confirmation') is-invalid @enderror"
                        @disabled($addExistingSelected)
                    />
                    <button
                        type="button"
                        class="tm-input-toggle"
                        x-on:click="show = !show"
                        x-bind:aria-label="show ? 'Hide password' : 'Show password'"
                        x-bind:aria-pressed="show.toString()"
                        title="Show or hide password"
                    >
                        <svg x-show="!show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                        </svg>
                        <svg x-show="show" x-cloak viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                        </svg>
                    </button>
                </div>
                @error('addForm_password_confirmation')
                    <span class="tm-error">{{ $message }}</span>
                @enderror
            </div>
        </div>
        <p class="tm-hint tm-hint--section">
            Leave blank to send an activation link. If set, you must share the password with
            the patient directly — they will receive a login link instead. Use the key icon to generate one.
        </p>
    </div>

    @if (! $addExistingSelected)
        <div class="tm-section" x-data="{ hasGuardian: @entangle('addForm_hasGuardian') }">
            <div class="tm-guardian-toggle">
                <label class="tm-toggle" for="admin-ap-has-guardian">
                    <span class="tm-guardian-toggle__title">Has a guardian</span>
                    <input
                        id="admin-ap-has-guardian"
                        name="has_guardian"
                        type="checkbox"
                        x-model="hasGuardian"
                        x-bind:aria-checked="hasGuardian.toString()"
                    />
                    <span class="tm-toggle__track" aria-hidden="true"></span>
                    <span class="tm-toggle__text" x-text="hasGuardian ? 'On' : 'Off'"></span>
                </label>
            </div>

            <p class="tm-hint tm-hint--section tm-guardian-toggle__hint" x-show="hasGuardian" x-cloak>
                All four guardian fields are required together — a partial set is not enough.
            </p>

            <div class="tm-grid" x-show="hasGuardian" x-cloak>
                    <div class="tm-field">
                        <label for="admin-ap-guardian-first-name" class="tm-label">
                            Guardian first name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="admin-ap-guardian-first-name"
                            name="guardian_first_name"
                            type="text"
                            wire:model="addForm_guardianFirstName"
                            placeholder="Guardian first name"
                            autocomplete="off"
                            maxlength="100"
                            class="tm-input @error('addForm_guardianFirstName') is-invalid @enderror"
                            x-name-capitalize
                        />
                        @error('addForm_guardianFirstName')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="admin-ap-guardian-last-name" class="tm-label">
                            Guardian last name <span class="tm-required">*</span>
                        </label>
                        <input
                            id="admin-ap-guardian-last-name"
                            name="guardian_last_name"
                            type="text"
                            wire:model="addForm_guardianLastName"
                            placeholder="Guardian last name"
                            autocomplete="off"
                            maxlength="100"
                            class="tm-input @error('addForm_guardianLastName') is-invalid @enderror"
                            x-name-capitalize
                        />
                        @error('addForm_guardianLastName')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="admin-ap-guardian-phone" class="tm-label">
                            Guardian phone <span class="tm-required">*</span>
                        </label>
                        <x-phone-country-input
                            id="admin-ap-guardian-phone"
                            model="addForm_guardianPhone"
                            :value="$addForm_guardianPhone ?? ''"
                            class="tm-input @error('addForm_guardianPhone') is-invalid @enderror"
                            blur
                        />
                        @error('addForm_guardianPhone')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="admin-ap-guardian-relationship" class="tm-label">
                            Guardian relationship <span class="tm-required">*</span>
                        </label>
                        <select
                            id="admin-ap-guardian-relationship"
                            name="guardian_relationship"
                            wire:model="addForm_guardianRelationship"
                            class="tm-input @error('addForm_guardianRelationship') is-invalid @enderror"
                        >
                            <option value="">— Select —</option>
                            <option value="mother">Mother</option>
                            <option value="father">Father</option>
                            <option value="legal guardian">Legal Guardian</option>
                            <option value="grandparent">Grandparent</option>
                            <option value="sibling">Sibling</option>
                            <option value="other">Other</option>
                        </select>
                        @error('addForm_guardianRelationship')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
        </div>
    @endif

    @if ($searchState === 'results' && count($searchResults) > 0)
        <div class="tm-divider"></div>
        <div class="tm-section">
            <p class="tm-section__title">
                {{ count($searchResults) }}
                {{ count($searchResults) === 1 ? 'patient' : 'patients' }}
                found — select the correct one
            </p>

            <div style="max-height:320px; overflow-y:auto; display:flex;
                        flex-direction:column; gap:8px; padding-right:4px;">
                @foreach ($searchResults as $result)
                    <div
                        wire:key="admin-add-result-{{ $result['user_id'] }}"
                        style="border:1px solid {{ (int) $addExistingUserId === (int) $result['user_id'] ? '#93c5fd' : '#e5e7eb' }};
                               border-radius:8px; padding:10px 12px;
                               background:{{ (int) $addExistingUserId === (int) $result['user_id'] ? '#eff6ff' : '#ffffff' }};
                               display:flex; align-items:center;
                               justify-content:space-between; gap:12px;"
                    >
                        <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                            <div style="width:34px; height:34px; border-radius:50%; flex-shrink:0;
                                        background:#dbeafe; color:#1e40af;
                                        font-size:11px; font-weight:600;
                                        display:flex; align-items:center; justify-content:center;">
                                {{ $result['initials'] !== '' ? $result['initials'] : '?' }}
                            </div>
                            <div style="min-width:0;">
                                <div style="font-size:13px; font-weight:500; color:#111827;
                                            white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                    {{ $result['full_name'] !== '' ? $result['full_name'] : '—' }}
                                </div>
                                <div style="font-size:11px; color:#6b7280; margin-top:1px;">
                                    @if (! empty($result['phone']))
                                        @phoneDisplay($result['phone_display'] ?? $result['phone'] ?? null)
                                    @endif
                                    @if (! empty($result['dob']))
                                        @if (! empty($result['phone'])) · @endif
                                        {{ $result['dob'] }}
                                    @endif
                                    @if (! empty($result['email']))
                                        @if (! empty($result['phone']) || ! empty($result['dob'])) · @endif
                                        {{ $result['email'] }}
                                    @endif
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            wire:click="selectExistingUser({{ $result['user_id'] }})"
                            style="font-size:11px; font-weight:500; padding:5px 12px;
                                   border:none; border-radius:6px;
                                   background:{{ (int) $addExistingUserId === (int) $result['user_id'] ? '#16a34a' : '#1d4ed8' }};
                                   color:#ffffff; cursor:pointer; white-space:nowrap;
                                   flex-shrink:0;"
                        >
                            {{ (int) $addExistingUserId === (int) $result['user_id'] ? 'Selected' : 'Select' }}
                        </button>
                    </div>
                @endforeach

                <button
                    type="button"
                    x-bind:disabled="forceCreateStateSubmitting"
                    x-on:click="runWire('forceCreateStateSubmitting', () => $wire.forceCreateState())"
                    style="width:100%; padding:10px 12px;
                           font-size:12px; font-weight:500;
                           border:1px dashed #93c5fd;
                           border-radius:8px; background:#ffffff;
                           color:#1d4ed8; cursor:pointer;
                           display:flex; align-items:center;
                           justify-content:center; gap:6px;"
                >
                    <x-loading.busy-button alpine-busy="forceCreateStateSubmitting" idle-label="None of these — create new patient" busy-label="Switching…" />
                </button>
            </div>
        </div>
    @endif

    @if ($searchState === 'toomany')
        <div class="tm-divider"></div>
        <div class="tm-section">
            <div style="background:#fffbeb; border:1px solid #fde68a; border-radius:8px;
                        padding:12px 14px; text-align:center;">
                <p style="font-size:13px; color:#92400e; font-weight:500; margin:0 0 4px;">
                    Too many results
                </p>
                <p style="font-size:12px; color:#b45309; margin:0;">
                    More than 20 patients match. Add a date of birth, email,
                    or more of the name to narrow the search.
                </p>
            </div>
        </div>
    @endif

    @if ($searchState === 'notfound')
        @php
            $summaryFirst = trim((string) $addForm_firstName);
            $summaryMiddle = trim((string) $addForm_middleName);
            $summaryLast = trim((string) $addForm_lastName);
            $summaryName = trim(implode(' ', array_filter([
                $summaryFirst !== '' ? $summaryFirst : null,
                $summaryMiddle !== '' ? $summaryMiddle : null,
                $summaryLast !== '' ? $summaryLast : null,
            ])));
            $summaryPhone = trim((string) $addForm_phone);
            $summaryEmail = trim((string) $addForm_email);
            $summaryGender = trim((string) $addForm_gender);
            $summaryDobRaw = trim((string) $addForm_dob);
            $summaryDob = '';
            if ($summaryDobRaw !== '') {
                try {
                    $summaryDob = \Carbon\Carbon::parse($summaryDobRaw)->format('M d, Y');
                } catch (\Throwable $e) {
                    $summaryDob = $summaryDobRaw;
                }
            }
        @endphp

        <div class="tm-divider"></div>
        <div class="tm-section">
            <p style="font-size:13px; color:#9ca3af; margin:0 0 12px; text-align:center;">
                No patient found with this information.
            </p>

            <p class="tm-section__title">
                Patient will be created with this information
            </p>
            <div style="background:#f9fafb; border:1px solid #e5e7eb; border-radius:8px;
                        padding:10px 12px; font-size:12px; color:#374151;">
                @if ($summaryName !== '')
                    <div style="display:flex; gap:6px; padding:2px 0;">
                        <span style="color:#6b7280; min-width:90px;">Name:</span>
                        <span style="color:#111827;">{{ $summaryName }}</span>
                    </div>
                @endif
                @if ($summaryPhone !== '')
                    <div style="display:flex; gap:6px; padding:2px 0;">
                        <span style="color:#6b7280; min-width:90px;">Phone:</span>
                        <span style="color:#111827;">@phoneDisplay($summaryPhone !== '' ? $summaryPhone : null)</span>
                    </div>
                @endif
                @if ($summaryDob !== '')
                    <div style="display:flex; gap:6px; padding:2px 0;">
                        <span style="color:#6b7280; min-width:90px;">Date of birth:</span>
                        <span style="color:#111827;">{{ $summaryDob }}</span>
                    </div>
                @endif
                @if ($summaryGender !== '')
                    <div style="display:flex; gap:6px; padding:2px 0;">
                        <span style="color:#6b7280; min-width:90px;">Gender:</span>
                        <span style="color:#111827;">{{ ucfirst($summaryGender) }}</span>
                    </div>
                @endif
                @if ($summaryEmail !== '')
                    <div style="display:flex; gap:6px; padding:2px 0;">
                        <span style="color:#6b7280; min-width:90px;">Email:</span>
                        <span style="color:#111827;">{{ $summaryEmail }}</span>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <div class="tm-footer">
        @if ($searchState === 'idle')
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="closeCreateModal()"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn"
                x-bind:disabled="createPatientDirectlySubmitting || patientSearchSubmitting"
                x-on:click="runWire('createPatientDirectlySubmitting', () => $wire.createPatientDirectly())"
                style="background:#ffffff;color:#3e6ab3;border:1px solid #3e6ab3;padding:0 1.25rem;"
            >
                <x-loading.busy-button alpine-busy="createPatientDirectlySubmitting" idle-label="+ Create patient" busy-label="Creating…" />
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="patientSearchSubmitting"
                x-on:click="submitPatientSearch()"
            >
                <x-loading.busy-button alpine-busy="patientSearchSubmitting" idle-label="Search" busy-label="Searching…" />
            </button>
        @elseif ($searchState === 'results' || $searchState === 'toomany')
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="patientStateSubmitting"
                x-on:click="resetPatientSearchState()"
            >
                <x-loading.busy-button
                    alpine-busy="patientStateSubmitting"
                    idle-label="← Search again"
                    busy-label="Resetting…"
                />
            </button>
            @if ($addExistingUserId > 0)
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-bind:disabled="patientCreateSubmitting"
                    x-on:click="submitCreatePatient()"
                >
                    <x-loading.busy-button
                        alpine-busy="patientCreateSubmitting"
                        idle-label="Create patient"
                        busy-label="Creating…"
                    />
                </button>
            @endif
        @elseif ($searchState === 'notfound')
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="patientStateSubmitting"
                x-on:click="resetPatientSearchState()"
            >
                <x-loading.busy-button
                    alpine-busy="patientStateSubmitting"
                    idle-label="← Search again"
                    busy-label="Resetting…"
                />
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="patientCreateSubmitting"
                x-on:click="submitCreatePatient()"
            >
                <x-loading.busy-button
                    alpine-busy="patientCreateSubmitting"
                    idle-label="Create new patient"
                    busy-label="Creating…"
                />
            </button>
        @endif
    </div>
</x-form-modal>
