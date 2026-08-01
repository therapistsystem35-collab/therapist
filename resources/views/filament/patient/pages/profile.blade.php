<x-filament::page>
    @php
        $showSelector   = $this->showIdentitySelector;
        $targets        = $this->identityTargets;
        $isGuardian     = $this->isEditingAsGuardian;
        $guardedName    = $this->guardedDisplayName;
        $selectedUserId = $this->selectedTargetUser?->id;
    @endphp

    @push('styles')
        <link
            href="{{ asset('css/filament/Patient/Pages/profile.css') }}?v={{ file_exists(public_path('css/filament/Patient/Pages/profile.css')) ? filemtime(public_path('css/filament/Patient/Pages/profile.css')) : 1 }}"
            rel="stylesheet"
        >
    @endpush

    <div
        x-data="{
            phoneTransferModalOpen: @entangle('showPhoneTransferConfirmModal'),
            phoneTransferSubmitting: false,
            identityOpen: true,
            passwordOpen: true,
            closePhoneTransferModal() {
                if (this.phoneTransferSubmitting) return;
                this.phoneTransferModalOpen = false;
                $wire.cancelPhoneTransferAccess();
            },
            async confirmPhoneTransfer() {
                if (this.phoneTransferSubmitting) return;
                this.phoneTransferSubmitting = true;
                try {
                    await $wire.confirmPhoneTransferAccess();
                } finally {
                    this.phoneTransferSubmitting = false;
                }
            },
        }"
        x-effect="document.body.style.overflow = phoneTransferModalOpen ? 'hidden' : ''"
    >

    @if ($isGuardian && $guardedName)
        <div class="pt-prof-guardian-banner">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"/>
            </svg>
            Editing: {{ $guardedName }}&rsquo;s profile
        </div>
    @endif

    <div class="pt-page">

        <x-ui.admin-page-header
            title="Profile"
            subtitle="Manage your identity, contact details, and account password."
        />

        @if ($showSelector)
            <div class="pt-prof-selector-section">
                <p class="pt-prof-selector-label">Whose profile are you editing?</p>
                <div class="pt-prof-selector-grid">
                    @foreach ($targets as $targetPatient)
                        @php
                            $targetUser = $targetPatient->user;
                            $displayName = trim(collect([$targetUser?->first_name, $targetUser?->last_name])->filter()->implode(' '));
                            $isSelected = (int) $this->selectedPatientId === (int) $targetPatient->id
                                || ($selectedUserId !== null && (int) $targetUser?->id === (int) $selectedUserId);
                            $initials = strtoupper(substr((string) ($targetUser?->first_name ?? '?'), 0, 1))
                                . strtoupper(substr((string) ($targetUser?->last_name ?? ''), 0, 1));
                        @endphp
                        <button
                            type="button"
                            class="pt-prof-selector-card {{ $isSelected ? 'pt-prof-selector-card--active' : '' }}"
                            wire:click="selectPatient({{ $targetPatient->id }})"
                            wire:loading.class="opacity-50"
                            wire:target="selectPatient({{ $targetPatient->id }})"
                        >
                            <span class="pt-prof-selector-avatar" aria-hidden="true">{{ $initials ?: '?' }}</span>
                            <span class="pt-prof-selector-body">
                                <span class="pt-prof-selector-name">{{ $displayName !== '' ? $displayName : 'Patient' }}</span>
                                @if ((int) $targetUser?->id === (int) auth()->id())
                                    <span class="pt-prof-selector-meta">Your account</span>
                                @else
                                    <span class="pt-prof-selector-meta">Managed profile</span>
                                @endif
                            </span>
                            @if ($isSelected)
                                <svg class="pt-prof-selector-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/>
                                </svg>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="pt-prof-layout">
            <div class="pt-prof-main">
                <button
                    type="button"
                    class="pt-prof-card-header pt-prof-card-header--toggle"
                    x-on:click="identityOpen = !identityOpen"
                    :aria-expanded="identityOpen.toString()"
                    aria-controls="pt-prof-identity-body"
                >
                    <div class="pt-prof-header-icon">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"/>
                        </svg>
                    </div>
                    <div class="pt-prof-header-copy">
                        <h2 class="pt-prof-title">Identity &amp; Contact</h2>
                        <p class="pt-prof-subtitle" x-text="identityOpen ? 'Update your name, contact details, nationality, and address' : 'Tap to expand'"></p>
                    </div>
                    <span class="pt-prof-chevron" :class="{ 'pt-prof-chevron--open': identityOpen }" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg>
                    </span>
                </button>

                <div
                    id="pt-prof-identity-body"
                    class="pt-prof-collapse"
                    :class="{ 'pt-prof-collapse--open': identityOpen }"
                    x-bind:inert="!identityOpen"
                >
                    <div class="pt-prof-collapse__inner">
                <form wire:submit.prevent="saveProfile" class="pt-prof-form">
                    <div class="pt-prof-grid">
                        <div class="pt-field">
                            <label for="profile-first-name" class="pt-label">First name</label>
                            <input
                                id="profile-first-name"
                                type="text"
                                wire:model="firstName"
                                autocomplete="given-name"
                                class="pt-input pt-input--plain @error('firstName') pt-input--error @enderror"
                            >
                            @error('firstName')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="pt-field">
                            <label for="profile-last-name" class="pt-label">Last name</label>
                            <input
                                id="profile-last-name"
                                type="text"
                                wire:model="lastName"
                                autocomplete="family-name"
                                class="pt-input pt-input--plain @error('lastName') pt-input--error @enderror"
                            >
                            @error('lastName')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="pt-field">
                            <label for="profile-middle-name" class="pt-label">Middle name</label>
                            <input
                                id="profile-middle-name"
                                type="text"
                                wire:model="middleName"
                                autocomplete="additional-name"
                                class="pt-input pt-input--plain @error('middleName') pt-input--error @enderror"
                            >
                            @error('middleName')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="pt-field">
                            <label for="profile-dob" class="pt-label">Date of birth</label>
                            <input
                                id="profile-dob"
                                type="date"
                                wire:model="dateOfBirth"
                                autocomplete="bday"
                                class="pt-input pt-input--plain @error('dateOfBirth') pt-input--error @enderror"
                            >
                            @error('dateOfBirth')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="pt-field">
                            <label for="profile-gender" class="pt-label">Gender</label>
                            <select
                                id="profile-gender"
                                wire:model="gender"
                                class="pt-input pt-input--plain @error('gender') pt-input--error @enderror"
                            >
                                <option value="">— Select —</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                            </select>
                            @error('gender')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="pt-field">
                            <label for="profile-phone-local" class="pt-label">
                                Phone
                                @if ($isGuardian)
                                    <span class="pt-label-optional">(optional)</span>
                                @endif
                            </label>
                            <x-phone-country-input
                                id="profile-phone"
                                model="phone"
                                :value="$phone ?? ''"
                                class="pt-input pt-input--plain{{ $errors->has('phone') ? ' pt-input--error' : '' }}"
                            />
                            @error('phone')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="pt-field">
                            <label for="profile-email" class="pt-label">Email</label>
                            <input
                                id="profile-email"
                                type="email"
                                wire:model="email"
                                autocomplete="email"
                                placeholder="you@example.com"
                                class="pt-input pt-input--plain @error('email') pt-input--error @enderror"
                            >
                            @error('email')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="pt-field">
                            <label for="profile-nationality" class="pt-label">Nationality</label>
                            <select
                                id="profile-nationality"
                                wire:model.live="nationality"
                                class="pt-input pt-input--plain @error('nationality') pt-input--error @enderror"
                            >
                                <option value="">— Select —</option>
                                @foreach (\App\Domains\Patients\Enums\NationalityPreset::cases() as $nationalityPreset)
                                    <option value="{{ $nationalityPreset->value }}">{{ $nationalityPreset->label() }}</option>
                                @endforeach
                                <option value="Other">Other</option>
                            </select>
                            @error('nationality')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>

                        <div class="pt-field">
                            <label for="profile-blood-type" class="pt-label">Blood type</label>
                            <select
                                id="profile-blood-type"
                                wire:model="bloodType"
                                class="pt-input pt-input--plain @error('bloodType') pt-input--error @enderror"
                            >
                                <option value="">— Select —</option>
                                @foreach (\App\Domains\Patients\Enums\BloodType::cases() as $bloodTypeOption)
                                    <option value="{{ $bloodTypeOption->value }}">{{ $bloodTypeOption->value }}</option>
                                @endforeach
                            </select>
                            @error('bloodType')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>

                        @if ($nationality === 'Other')
                            <div class="pt-field pt-field--full">
                                <label for="profile-nationality-other" class="pt-label">Specify nationality</label>
                                <input
                                    id="profile-nationality-other"
                                    type="text"
                                    wire:model="nationalityOther"
                                    placeholder="e.g. French"
                                    class="pt-input pt-input--plain @error('nationalityOther') pt-input--error @enderror"
                                >
                                @error('nationalityOther')<p class="pt-field-error">{{ $message }}</p>@enderror
                            </div>
                        @endif

                        <div class="pt-field pt-field--full">
                            <label for="profile-address" class="pt-label">
                                Address
                                <span class="pt-label-hint">Town · District / Caza · Street · Building · Floor</span>
                            </label>
                            <textarea
                                id="profile-address"
                                rows="3"
                                wire:model="address"
                                placeholder="e.g. Tripoli, Mina District, Corniche St, Building Nour, Floor 2"
                                class="pt-input pt-input--plain pt-input--textarea @error('address') pt-input--error @enderror"
                            ></textarea>
                            @error('address')<p class="pt-field-error">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div class="pt-prof-actions">
                        <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="saveProfile">Save changes</span>
                            <span wire:loading wire:target="saveProfile" class="pt-prof-loading">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" class="pt-spin">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/>
                                </svg>
                                Saving…
                            </span>
                        </button>
                    </div>
                </form>
                    </div>
                </div>
            </div>
        </div>

        @if ($this->showPasswordSection)
            <div class="pt-prof-password-section" id="change-password">
                <div class="pt-prof-main">
                    <button
                        type="button"
                        class="pt-prof-card-header pt-prof-card-header--toggle"
                        x-on:click="passwordOpen = !passwordOpen"
                        :aria-expanded="passwordOpen.toString()"
                        aria-controls="pt-prof-password-body"
                    >
                        <div class="pt-prof-header-icon pt-prof-header-icon--password">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/>
                            </svg>
                        </div>
                        <div class="pt-prof-header-copy">
                            <h2 class="pt-prof-title">Change Password</h2>
                            <p class="pt-prof-subtitle" x-text="passwordOpen ? 'Update your account password' : 'Tap to expand'"></p>
                        </div>
                        <span class="pt-prof-chevron" :class="{ 'pt-prof-chevron--open': passwordOpen }" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg>
                        </span>
                    </button>

                    <div
                        id="pt-prof-password-body"
                        class="pt-prof-collapse"
                        :class="{ 'pt-prof-collapse--open': passwordOpen }"
                        x-bind:inert="!passwordOpen"
                    >
                        <div class="pt-prof-collapse__inner">
                    <form
                        wire:submit.prevent="savePassword"
                        x-data="{ showCurrent: false, showNew: false, showConfirm: false }"
                        class="pt-prof-form"
                    >
                        <div class="pt-prof-password-grid">
                            <div class="pt-field">
                                <label for="current_password" class="pt-label">Current password</label>
                                <div class="pt-input-wrap">
                                    <input
                                        :type="showCurrent ? 'text' : 'password'"
                                        id="current_password"
                                        wire:model="currentPassword"
                                        autocomplete="current-password"
                                        class="pt-input pt-input--password @error('currentPassword') pt-input--error @enderror"
                                        placeholder="Enter current password"
                                    >
                                    <button type="button" class="pt-eye-btn" @click="showCurrent = !showCurrent" aria-label="Toggle visibility">
                                        <span x-show="!showCurrent">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                            </svg>
                                        </span>
                                        <span x-show="showCurrent" x-cloak>
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                            </svg>
                                        </span>
                                    </button>
                                </div>
                                @error('currentPassword')<p class="pt-field-error">{{ $message }}</p>@enderror
                            </div>

                            <div class="pt-field">
                                <label for="new_password" class="pt-label">New password</label>
                                <div class="pt-input-wrap">
                                    <input
                                        :type="showNew ? 'text' : 'password'"
                                        id="new_password"
                                        wire:model="newPassword"
                                        autocomplete="new-password"
                                        class="pt-input pt-input--password @error('newPassword') pt-input--error @enderror"
                                        placeholder="Enter new password"
                                    >
                                    <button type="button" class="pt-eye-btn" @click="showNew = !showNew" aria-label="Toggle visibility">
                                        <span x-show="!showNew">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                            </svg>
                                        </span>
                                        <span x-show="showNew" x-cloak>
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                            </svg>
                                        </span>
                                    </button>
                                </div>
                                @error('newPassword')<p class="pt-field-error">{{ $message }}</p>@enderror
                            </div>

                            <div class="pt-field">
                                <label for="new_password_confirmation" class="pt-label">Confirm new password</label>
                                <div class="pt-input-wrap">
                                    <input
                                        :type="showConfirm ? 'text' : 'password'"
                                        id="new_password_confirmation"
                                        wire:model="newPasswordConfirmation"
                                        autocomplete="new-password"
                                        class="pt-input pt-input--password @error('newPasswordConfirmation') pt-input--error @enderror"
                                        placeholder="Repeat new password"
                                    >
                                    <button type="button" class="pt-eye-btn" @click="showConfirm = !showConfirm" aria-label="Toggle visibility">
                                        <span x-show="!showConfirm">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/>
                                            </svg>
                                        </span>
                                        <span x-show="showConfirm" x-cloak>
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                            </svg>
                                        </span>
                                    </button>
                                </div>
                                @error('newPasswordConfirmation')<p class="pt-field-error">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        <div class="pt-prof-actions">
                            <button type="submit" class="tm-btn tm-btn--primary" wire:loading.attr="disabled" wire:target="savePassword">
                                <span wire:loading.remove wire:target="savePassword">Update password</span>
                                <span wire:loading wire:target="savePassword" class="pt-prof-loading">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" class="pt-spin">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/>
                                    </svg>
                                    Updating…
                                </span>
                            </button>
                        </div>
                    </form>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @if ($isGuardian && $this->currentGuardianLink)
            <div class="pt-prof-card pt-prof-card--danger-zone">
                <h3 class="pt-prof-danger-title">Guardian access</h3>
                <p class="pt-prof-danger-desc">
                    To end your access to {{ $guardedName ?? 'this profile' }}&rsquo;s account, first enter their
                    phone number in the form above. Portal login will move to that number and they will receive
                    a WhatsApp activation link.
                </p>
                @unless ($this->canEndGuardianAccess)
                    <p class="pt-prof-danger-hint">
                        Add a complete patient phone number (e.g. +96170123456) above to enable this action.
                    </p>
                @endunless
                <button
                    type="button"
                    class="tm-btn tm-btn--danger"
                    @disabled(! $this->canEndGuardianAccess)
                    x-on:click="phoneTransferModalOpen = true; $wire.openPhoneTransferConfirmModal()"
                >
                    End my access to this profile
                </button>
            </div>
        @endif
    </div>

    @if ($isGuardian)
        <x-confirm-modal
            title="Transfer portal login?"
            alpine-show="phoneTransferModalOpen"
            lock-when="phoneTransferSubmitting"
            dialog-id="phone-transfer-modal"
        >
            <p class="tm-confirm-text">
                Are you sure you want to add this phone number? This will move portal login to
                <strong class="tm-confirm-name">@phoneDisplay($this->phoneTransferNewNumber)</strong>
                and you will no longer be able to log in with
                <strong class="tm-confirm-name">@phoneDisplay($this->phoneTransferOldNumber)</strong>.
            </p>

            <x-slot name="footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="phoneTransferSubmitting"
                    x-on:click="closePhoneTransferModal()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--danger"
                    x-bind:disabled="phoneTransferSubmitting"
                    x-on:click="confirmPhoneTransfer()"
                >
                    <span x-show="! phoneTransferSubmitting">Confirm transfer</span>
                    <span x-show="phoneTransferSubmitting" x-cloak>Transferring…</span>
                </button>
            </x-slot>
        </x-confirm-modal>
    @endif
    </div>
</x-filament::page>
