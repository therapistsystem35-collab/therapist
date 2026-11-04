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
@endphp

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
        $portalBadge = $this->portalAccessBadge;
    @endphp

    <div class="pp-card-head">
        <div>
            <p class="pp-section-label">Identity &amp; Contact</p>
            @if ($this->portalIdentitySectionLockNotice)
                <p class="pp-section-sub si-identity-notice" role="status">
                    <x-physio.icon name="lock" class="pp-icon pp-icon--lock si-identity-notice__icon" aria-hidden="true" />
                    <span>{{ $this->portalIdentitySectionLockNotice }}</span>
                </p>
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
                'patientPhone' => trim((string) ($patient->user?->phone ?? '')),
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
