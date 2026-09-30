@php
    $patient = $this->patient;
@endphp
{{-- Unconditional single root so Livewire can stamp wire:id on this element. --}}
<div
    x-data="{
        guardianHandoffModalOpen: @entangle('showGuardianHandoffConfirmModal'),
        guardianHandoffSubmitting: false,
        confirmGuardianHandoffSave() {
            if (this.guardianHandoffSubmitting) return;
            this.guardianHandoffSubmitting = true;
            $wire.confirmGuardianHandoffSave().finally(() => { this.guardianHandoffSubmitting = false; });
        },
        cancelGuardianHandoffSave() {
            if (this.guardianHandoffSubmitting) return;
            this.guardianHandoffModalOpen = false;
            $wire.cancelGuardianHandoffSave();
        },
        confirmGuardianHandoff() { this.confirmGuardianHandoffSave(); },
        closeGuardianHandoffModal() { this.cancelGuardianHandoffSave(); },
    }"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('subjective-overview-island', guardianHandoffModalOpen)"
>
    @if ($patient)
        @include('filament.physio.patients.partials.subjective.overview-body', ['patient' => $patient])
        @include('filament.physio.patients.partials.guardian-handoff-confirm-modal')
    @endif
</div>
