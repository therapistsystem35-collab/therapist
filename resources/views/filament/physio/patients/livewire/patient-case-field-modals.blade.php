{{--
    Production host for case field modals (Phase 16).
    Delete-case stays on the parent (Livewire showDeleteCaseModal).
    Pest uses the parent page include bridge instead of this component.
--}}
<div data-patient-case-field-modals>
    @include('filament.physio.patients.partials.close-case-modal')
    @include('filament.physio.patients.partials.edit-case-modal')
    @include('filament.physio.patients.partials.edit-case-notes-modal')
    <div wire:ignore>
        @include('filament.physio.patients.partials.edit-case-referral-modal')
    </div>
    <div wire:ignore>
        @include('filament.physio.patients.partials.edit-case-activities-modal')
    </div>
    @include('filament.physio.patients.partials.edit-case-discharge-modal')
</div>
