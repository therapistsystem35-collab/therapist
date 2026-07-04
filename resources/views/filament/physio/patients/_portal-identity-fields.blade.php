@php
    $portalUser = $patient->user;
    $sectionLockNotice = $this->portalIdentitySectionLockNotice;
    $hasEditableFields = $this->hasEditablePortalIdentityFields;
    $hasLinkedGuardian = $this->guardianLinks->isNotEmpty();

    $fieldCellClass = static function (bool $editable, bool $hasValue): string {
        if ($editable) {
            return 'pp-field-cell pp-field-cell--editable';
        }

        return 'pp-field-cell pp-field-cell--locked'.($hasValue ? '' : ' pp-field-cell--empty');
    };
@endphp

<div id="section-user-identity"
     class="pp-subsection"
     x-data="{ editing: false }"
     x-on:portal-identity-edit-close.window="editing = false">

    <div class="pp-subsection-head">
        <div>
            <p class="pp-subsection-title">Portal identity</p>
            @if ($hasEditableFields && ! $sectionLockNotice)
                <p class="pp-subsection-desc">Blank fields can be filled in. Once a field is set, only the patient or an admin can change it.</p>
            @endif
        </div>
        @if ($hasEditableFields)
            <button type="button" class="pp-btn-edit" aria-label="Edit portal identity" x-show="!editing" x-on:click="editing = true">
                <x-physio.icon name="pencil" class="pp-icon pp-icon--sm" aria-hidden="true" /> Edit
            </button>
        @endif
    </div>

    @if ($sectionLockNotice)
        <div class="pp-callout pp-callout--info" role="status">
            <x-physio.icon name="info-circle" class="pp-callout__icon" aria-hidden="true" />
            <p style="margin:0;">{{ $sectionLockNotice }}</p>
        </div>
    @endif

    {{-- ── VIEW ── --}}
    <div x-show="!editing">
        <div class="pp-grid-2">
            <div class="{{ $fieldCellClass(false, (bool) $portalUser?->first_name) }}">
                <p class="pp-field-label">First name</p>
                <p class="{{ $portalUser?->first_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalUser?->first_name ?: '—' }}</p>
            </div>
            <div class="{{ $fieldCellClass(false, (bool) $portalUser?->last_name) }}">
                <p class="pp-field-label">Last name</p>
                <p class="{{ $portalUser?->last_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalUser?->last_name ?: '—' }}</p>
            </div>
            <div class="{{ $fieldCellClass(false, (bool) $portalUser?->middle_name) }}">
                <p class="pp-field-label">Middle name</p>
                <p class="{{ $portalUser?->middle_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalUser?->middle_name ?: '—' }}</p>
            </div>
            <div class="{{ $fieldCellClass(false, ($natDisplay ?? '') !== '') }}">
                <p class="pp-field-label">Nationality</p>
                <p class="{{ ($natDisplay ?? '') !== '' ? 'pp-field-value' : 'pp-field-empty' }}">{{ ($natDisplay ?? '') !== '' ? $natDisplay : '—' }}</p>
            </div>
            <div class="{{ $fieldCellClass(false, (bool) $genderFull) }}">
                <p class="pp-field-label">Gender</p>
                <p class="{{ $genderFull ? 'pp-field-value' : 'pp-field-empty' }}">{{ $genderFull ?? '—' }}</p>
            </div>
            <div class="{{ $fieldCellClass(false, ($portalContact['blood_type'] ?? '') !== '') }}">
                <p class="pp-field-label">Blood type</p>
                <p class="{{ ($portalContact['blood_type'] ?? '') !== '' ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalContact['blood_type'] ?: '—' }}</p>
            </div>
            <div class="{{ $fieldCellClass(false, (bool) $portalUser?->date_of_birth) }}">
                <p class="pp-field-label">Date of birth</p>
                <p class="{{ $portalUser?->date_of_birth ? 'pp-field-value' : 'pp-field-empty' }}">
                    @if ($portalUser?->date_of_birth)
                        {{ $portalUser->date_of_birth->format('M d, Y') }}@if($ageYrs) &middot; {{ $ageYrs }}@endif
                    @else
                        —
                    @endif
                </p>
            </div>
            <div class="{{ $fieldCellClass(false, (bool) $portalUser?->email) }}">
                <p class="pp-field-label">Email</p>
                <p class="{{ $portalUser?->email ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalUser?->email ?: '—' }}</p>
            </div>
            <div class="{{ $fieldCellClass(false, (bool) $patient->phone) }}">
                <p class="pp-field-label">Tel.</p>
                <p class="{{ $patient->phone ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->phone ?: '—' }}</p>
            </div>
            <div class="{{ $fieldCellClass(false, ($portalContact['address'] ?? '') !== '') }}" style="grid-column:1/-1;">
                <p class="pp-field-label">
                    Address
                    <span style="font-size:10px;font-weight:400;color:#94a3b8;">(Town · District / Caza · Street · Building · Floor)</span>
                </p>
                <p class="{{ ($portalContact['address'] ?? '') !== '' ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.55;">{{ $portalContact['address'] ?: '—' }}</p>
            </div>
        </div>
    </div>

    {{-- ── EDIT ── --}}
    @if ($hasEditableFields)
        <div x-show="editing" x-cloak>
            <div class="pp-grid-2">
                {{-- First name --}}
                @php $editable = $this->canTherapistEditIdentityField('first_name'); @endphp
                <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->first_name) }}">
                    <p class="pp-field-label">
                        First name
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <input id="pi-first-name" type="text" class="pp-inp" wire:model="profileForm_first_name" placeholder="First name">
                        @error('profileForm.first_name')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ $portalUser?->first_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalUser?->first_name ?: '—' }}</p>
                    @endif
                </div>

                {{-- Last name --}}
                @php $editable = $this->canTherapistEditIdentityField('last_name'); @endphp
                <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->last_name) }}">
                    <p class="pp-field-label">
                        Last name
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <input id="pi-last-name" type="text" class="pp-inp" wire:model="profileForm_last_name" placeholder="Last name">
                        @error('profileForm.last_name')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ $portalUser?->last_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalUser?->last_name ?: '—' }}</p>
                    @endif
                </div>

                {{-- Middle name --}}
                @php $editable = $this->canTherapistEditIdentityField('middle_name'); @endphp
                <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->middle_name) }}">
                    <p class="pp-field-label">
                        Middle name
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <input id="pi-middle-name" type="text" class="pp-inp" wire:model="profileForm_middle_name" placeholder="Middle name">
                        @error('profileForm.middle_name')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ $portalUser?->middle_name ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalUser?->middle_name ?: '—' }}</p>
                    @endif
                </div>

                {{-- Nationality --}}
                @php $editable = $this->canTherapistEditIdentityField('nationality'); @endphp
                <div class="{{ $fieldCellClass($editable, ($natDisplay ?? '') !== '') }}">
                    <p class="pp-field-label">
                        Nationality
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <select id="pi-nationality" class="pp-inp" wire:model.live="profileForm_nationality">
                            <option value="">Select…</option>
                            @foreach (\App\Domains\Patients\Enums\NationalityPreset::cases() as $nationalityPreset)
                                <option value="{{ $nationalityPreset->value }}">{{ $nationalityPreset->label() }}</option>
                            @endforeach
                            <option value="Other">Other</option>
                        </select>
                        @if (($profileForm_nationality ?? '') === 'Other')
                            <input id="pi-nationality-other" type="text" class="pp-inp" style="margin-top:8px;" wire:model="profileForm_nationality_other" placeholder="Specify nationality">
                        @endif
                        @error('profileForm.nationality')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                        @error('profileForm.nationality_other')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ ($natDisplay ?? '') !== '' ? 'pp-field-value' : 'pp-field-empty' }}">{{ ($natDisplay ?? '') !== '' ? $natDisplay : '—' }}</p>
                    @endif
                </div>

                {{-- Gender --}}
                @php $editable = $this->canTherapistEditIdentityField('gender'); @endphp
                <div class="{{ $fieldCellClass($editable, (bool) $genderFull) }}">
                    <p class="pp-field-label">
                        Gender
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <select id="pi-gender" class="pp-inp" wire:model="profileForm_gender">
                            <option value="">Select…</option>
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                        </select>
                        @error('profileForm.gender')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ $genderFull ? 'pp-field-value' : 'pp-field-empty' }}">{{ $genderFull ?? '—' }}</p>
                    @endif
                </div>

                {{-- Blood type --}}
                @php $editable = $this->canTherapistEditIdentityField('blood_type'); @endphp
                <div class="{{ $fieldCellClass($editable, ($portalContact['blood_type'] ?? '') !== '') }}">
                    <p class="pp-field-label">
                        Blood type
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <select id="pi-blood-type" class="pp-inp" wire:model="form_blood_type">
                            <option value="">Select…</option>
                            @foreach (\App\Domains\Patients\Enums\BloodType::cases() as $bloodType)
                                <option value="{{ $bloodType->value }}">{{ $bloodType->value }}</option>
                            @endforeach
                        </select>
                        @error('form_blood_type')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ ($portalContact['blood_type'] ?? '') !== '' ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalContact['blood_type'] ?: '—' }}</p>
                    @endif
                </div>

                {{-- Date of birth --}}
                @php $editable = $this->canTherapistEditIdentityField('date_of_birth'); @endphp
                <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->date_of_birth) }}">
                    <p class="pp-field-label">
                        Date of birth
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <input id="pi-dob" type="date" class="pp-inp" wire:model="profileForm_date_of_birth">
                        @error('profileForm.date_of_birth')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ $portalUser?->date_of_birth ? 'pp-field-value' : 'pp-field-empty' }}">
                            @if ($portalUser?->date_of_birth)
                                {{ $portalUser->date_of_birth->format('M d, Y') }}@if($ageYrs) &middot; {{ $ageYrs }}@endif
                            @else
                                —
                            @endif
                        </p>
                    @endif
                </div>

                {{-- Email --}}
                @php $editable = $this->canTherapistEditIdentityField('email'); @endphp
                <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->email) }}">
                    <p class="pp-field-label">
                        Email
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <input id="pi-email" type="email" class="pp-inp" wire:model="profileForm_email" placeholder="email@example.com">
                        @error('profileForm.email')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ $portalUser?->email ? 'pp-field-value' : 'pp-field-empty' }}">{{ $portalUser?->email ?: '—' }}</p>
                    @endif
                </div>

                {{-- Phone --}}
                @php $editable = $this->canTherapistEditIdentityField('phone'); @endphp
                <div class="{{ $fieldCellClass($editable, (bool) $patient->phone) }}">
                    <p class="pp-field-label">
                        Tel.
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <input id="pi-phone" type="tel" class="pp-inp" data-lebanon-phone data-wire-model="profileForm_phone" placeholder="+961 81 234 567">
                        @if ($hasLinkedGuardian)
                            <p class="pp-field-hint">Optional while guardian-managed. Add when the patient should sign in on their own number.</p>
                        @endif
                        @error('profileForm.phone')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ $patient->phone ? 'pp-field-value' : 'pp-field-empty' }}">{{ $patient->phone ?: '—' }}</p>
                    @endif
                </div>

                {{-- Address --}}
                @php $editable = $this->canTherapistEditIdentityField('address'); @endphp
                <div class="{{ $fieldCellClass($editable, ($portalContact['address'] ?? '') !== '') }}" style="grid-column:1/-1;">
                    <p class="pp-field-label">
                        Address
                        <span style="font-size:10px;font-weight:400;color:#94a3b8;">(Town · District / Caza · Street · Building · Floor)</span>
                        @unless ($editable)
                            <span class="pp-field-lock-icon" title="Locked"><x-physio.icon name="lock" class="pp-icon pp-icon--lock" aria-hidden="true" /></span>
                        @endunless
                    </p>
                    @if ($editable)
                        <textarea id="pi-address" class="pp-inp" rows="3" wire:model="profileForm_address" placeholder="Town · District · Street · Building · Floor"></textarea>
                        @error('profileForm.address')<p style="font-size:11px;color:#dc2626;margin-top:3px;">{{ $message }}</p>@enderror
                    @else
                        <p class="{{ ($portalContact['address'] ?? '') !== '' ? 'pp-field-value' : 'pp-field-empty' }}" style="white-space:pre-wrap;line-height:1.55;">{{ $portalContact['address'] ?: '—' }}</p>
                    @endif
                </div>
            </div>

            <div class="pp-form-actions">
                <button type="button" class="pp-btn-cancel" x-on:click="editing = false; $wire.cancelPatientInfo()">Cancel</button>
                <button type="button" class="pp-btn-primary" wire:click="savePortalIdentity" wire:loading.attr="disabled" wire:target="savePortalIdentity">
                    <x-loading.busy-button wire-target="savePortalIdentity" idle-label="Save portal identity" busy-label="Saving…" />
                </button>
            </div>
        </div>
    @endif
</div>
