<div
    class="therapist-details__tab-island"
    data-admin-therapist-profile-tab
    wire:key="admin-therapist-profile-tab-{{ $therapistId }}"
>
    <div class="therapist-details__profile-body">
        @include('filament.admin.TherapistPage.partials.therapist-information-section')
        @include('filament.admin.TherapistPage.partials.therapist-patient-identity-section')
    </div>

    {{-- Header Edit Therapist modal — owned here; page Alpine opens via Livewire.dispatch --}}
    @include('filament.admin.TherapistPage.EditTherapist')
</div>
