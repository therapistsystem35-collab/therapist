@php
    $portalUser = $patient->user;
    $hasLinkedGuardian = $this->guardianLinks->isNotEmpty();

    $fieldCellClass = static function (bool $editable, bool $hasValue): string {
        if ($editable) {
            return 'pp-field-cell pp-field-cell--editable';
        }

        return 'pp-field-cell pp-field-cell--locked'.($hasValue ? '' : ' pp-field-cell--empty');
    };
@endphp

<style>
    /* Locked identity values reuse the red si-locked-input box, on text instead of an input. */
    .si-overview-section .si-locked-input .si-identity-locked {
        display: flex;
        align-items: center;
        margin: 0;
        overflow-wrap: anywhere;
        cursor: default;
    }
    .si-overview-section .si-locked-input .si-identity-locked--multiline {
        align-items: flex-start;
        min-height: 5.5rem;
        white-space: pre-line;
    }
    .si-overview-section .si-locked-input .si-identity-locked--empty {
        opacity: 0.7;
    }
    .si-overview-section .si-identity-locked__sr {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
    }
    .si-overview-card .si-identity-notice {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .si-overview-card .si-identity-notice__icon {
        flex: 0 0 auto;
        color: #dc2626;
    }
    html[data-theme='dark'] .fi-panel-physio .si-identity-notice__icon {
        color: #f87171;
    }
</style>

<div id="section-user-identity" class="si-overview-section">
    <div class="si-overview-grid">
        {{-- First name --}}
        @php $editable = $this->canTherapistEditIdentityField('first_name'); @endphp
        <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->first_name) }}">
            <label class="pp-inp-label" for="pi-first-name">First name</label>
            @if ($editable)
                <input id="pi-first-name" type="text" class="pp-inp" wire:model="profileForm_first_name" placeholder="First name" autocomplete="given-name" x-name-capitalize>
                @error('profileForm.first_name')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-first-name', 'value' => $portalUser?->first_name])
            @endif
        </div>

        {{-- Last name --}}
        @php $editable = $this->canTherapistEditIdentityField('last_name'); @endphp
        <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->last_name) }}">
            <label class="pp-inp-label" for="pi-last-name">Last name</label>
            @if ($editable)
                <input id="pi-last-name" type="text" class="pp-inp" wire:model="profileForm_last_name" placeholder="Last name" autocomplete="family-name" x-name-capitalize>
                @error('profileForm.last_name')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-last-name', 'value' => $portalUser?->last_name])
            @endif
        </div>

        {{-- Middle name --}}
        @php $editable = $this->canTherapistEditIdentityField('middle_name'); @endphp
        <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->middle_name) }}">
            <label class="pp-inp-label" for="pi-middle-name">Middle name</label>
            @if ($editable)
                <input id="pi-middle-name" type="text" class="pp-inp" wire:model="profileForm_middle_name" placeholder="Middle name" autocomplete="additional-name" x-name-capitalize>
                @error('profileForm.middle_name')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-middle-name', 'value' => $portalUser?->middle_name])
            @endif
        </div>

        {{-- Nationality --}}
        @php $editable = $this->canTherapistEditIdentityField('nationality'); @endphp
        <div class="{{ $fieldCellClass($editable, ($natDisplay ?? '') !== '') }}">
            <label class="pp-inp-label" for="pi-nationality">Nationality</label>
            @if ($editable)
                <x-nationality-select
                    id="pi-nationality"
                    model="profileForm_nationality"
                    :value="$profileForm_nationality ?? ''"
                    button-class="pp-inp"
                />
                @error('profileForm.nationality')<p class="si-field-error">{{ $message }}</p>@enderror
                @error('profileForm.nationality_other')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-nationality', 'value' => $natDisplay ?? ''])
            @endif
        </div>

        {{-- Gender --}}
        @php $editable = $this->canTherapistEditIdentityField('gender'); @endphp
        <div class="{{ $fieldCellClass($editable, (bool) $genderFull) }}">
            <label class="pp-inp-label" for="pi-gender">Gender</label>
            @if ($editable)
                <select id="pi-gender" class="pp-inp" wire:model="profileForm_gender">
                    <option value="">Select…</option>
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                </select>
                @error('profileForm.gender')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-gender', 'value' => $genderFull ?? ''])
            @endif
        </div>

        {{-- Blood type --}}
        @php $editable = $this->canTherapistEditIdentityField('blood_type'); @endphp
        <div class="{{ $fieldCellClass($editable, ($portalContact['blood_type'] ?? '') !== '') }}">
            <label class="pp-inp-label" for="pi-blood-type">Blood type</label>
            @if ($editable)
                <select id="pi-blood-type" class="pp-inp" wire:model="form_blood_type">
                    <option value="">Select…</option>
                    @foreach (\App\Domains\Patients\Enums\BloodType::cases() as $bloodType)
                        <option value="{{ $bloodType->value }}">{{ $bloodType->value }}</option>
                    @endforeach
                </select>
                @error('form_blood_type')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-blood-type', 'value' => $portalContact['blood_type'] ?? ''])
            @endif
        </div>

        {{-- Date of birth --}}
        @php $editable = $this->canTherapistEditIdentityField('date_of_birth'); @endphp
        <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->date_of_birth) }}">
            <label class="pp-inp-label" for="pi-dob">Date of birth</label>
            @if ($editable)
                <input id="pi-dob" type="date" class="pp-inp" wire:model="profileForm_date_of_birth" max="{{ now()->toDateString() }}">
                @error('profileForm.date_of_birth')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-dob', 'value' => $portalUser?->date_of_birth ? $portalUser->date_of_birth->format('M d, Y').($ageYrs ? ' · '.$ageYrs : '') : ''])
            @endif
        </div>

        {{-- Email --}}
        @php $editable = $this->canTherapistEditIdentityField('email'); @endphp
        <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->email) }}">
            <label class="pp-inp-label" for="pi-email">Email</label>
            @if ($editable)
                <input id="pi-email" type="email" class="pp-inp" wire:model="profileForm_email" placeholder="email@example.com" autocomplete="email">
                @error('profileForm.email')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-email', 'value' => $portalUser?->email])
            @endif
        </div>

        {{-- Phone --}}
        @php $editable = $this->canTherapistEditIdentityField('phone'); @endphp
        <div class="{{ $fieldCellClass($editable, (bool) $portalUser?->phone) }}">
            <label class="pp-inp-label" for="pi-phone">Tel.</label>
            @if ($editable)
                <x-phone-country-input id="pi-phone" model="profileForm_phone" :value="$profileForm_phone ?? ''" class="pp-inp" blur />
                @if ($hasLinkedGuardian)
                    <p class="pp-field-hint">Optional while guardian-managed. Add when the patient should sign in on their own number.</p>
                @endif
                @error('profileForm.phone')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-phone', 'value' => app(\App\Domains\Patients\Support\PhoneDisplayFormatter::class)->format($portalUser?->phone, '')])
            @endif
        </div>

        {{-- Address --}}
        @php $editable = $this->canTherapistEditIdentityField('address'); @endphp
        <div class="{{ $fieldCellClass($editable, ($portalContact['address'] ?? '') !== '') }} si-overview-grid__full">
            <label class="pp-inp-label" for="pi-address">
                Address
                <span class="si-field-hint-inline">(Town · District / Caza · Street · Building · Floor)</span>
            </label>
            @if ($editable)
                <textarea id="pi-address" class="pp-inp" rows="3" wire:model="profileForm_address" placeholder="Town · District · Street · Building · Floor"></textarea>
                @error('profileForm.address')<p class="si-field-error">{{ $message }}</p>@enderror
            @else
                @include('filament.physio.patients._portal-identity-locked-value', ['id' => 'pi-address', 'value' => $portalContact['address'] ?? '', 'multiline' => true])
            @endif
        </div>
    </div>

    <div id="section-patient-contact" class="si-overview-emergency">
        <div class="si-overview-emergency__head">
            <p class="pp-subsection-title">Emergency contact</p>
            <p class="pp-subsection-desc">Name, relationship, and family telephone for emergencies</p>
        </div>

        <div class="si-overview-grid">
            <div>
                <label class="pp-inp-label" for="pi-emer-name">Contact name</label>
                <input id="pi-emer-name" type="text" class="pp-inp" wire:model="profileForm_emergency_contact_name" placeholder="Full name" autocomplete="name" x-name-capitalize>
                @error('profileForm.emergency_contact_name')<p class="si-field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="pp-inp-label" for="pi-emer-relation">Relationship</label>
                <input id="pi-emer-relation" type="text" class="pp-inp" wire:model="profileForm_emergency_contact_relation" placeholder="e.g. Father, Sibling">
                @error('profileForm.emergency_contact_relation')<p class="si-field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="pp-inp-label" for="pi-fam-tel">Family tel.</label>
                <x-phone-country-input id="pi-fam-tel" model="profileForm_family_tel" :value="$profileForm_family_tel ?? ''" class="pp-inp" blur />
                @error('profileForm.family_tel')<p class="si-field-error">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    <div class="si-overview-emergency">
        <div class="si-overview-emergency__head">
            <p class="pp-subsection-title">Insurance</p>
            <p class="pp-subsection-desc">Provider and policy details shared across the patient record</p>
        </div>

        <div class="si-overview-grid">
            <div>
                <label class="pp-inp-label" for="pi-insurance-provider">Insurance provider</label>
                <input id="pi-insurance-provider" type="text" class="pp-inp" wire:model="profileForm_insurance_provider" placeholder="e.g. NSSF, Allianz, AXA">
                @error('profileForm.insurance_provider')<p class="si-field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="pp-inp-label" for="pi-insurance-holder">Holder name</label>
                <input id="pi-insurance-holder" type="text" class="pp-inp" wire:model="profileForm_insurance_holder_name" placeholder="Full name on policy" x-name-capitalize>
                @error('profileForm.insurance_holder_name')<p class="si-field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="pp-inp-label" for="ins-phone">Insurance tel.</label>
                <x-phone-country-input id="ins-phone" model="profileForm_insurance_phone" :value="$profileForm_insurance_phone ?? ''" class="pp-inp" blur />
                @error('profileForm.insurance_phone')<p class="si-field-error">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>
</div>
