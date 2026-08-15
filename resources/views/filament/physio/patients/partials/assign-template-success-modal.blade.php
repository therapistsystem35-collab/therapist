@php
    $templatesUrl = \App\Filament\Physio\Patients\Pages\PatientCaseTemplates::getUrl([
        'patient_id' => $encryptedPatientId,
        'case_id' => $encryptedCaseId,
    ], panel: 'physio');
@endphp

<x-confirm-modal
    title="Template assigned"
    subtitle="The template is ready on this case."
    alpine-show="assignTemplateSuccessModalOpen"
    dialog-id="case-assign-template-success"
    variant="celebration"
>
    <p class="tm-confirm-text">
        Would you like to view the case templates now?
    </p>

    <x-slot:footer>
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-on:click="assignTemplateSuccessModalOpen = false"
        >
            No thank you
        </button>
        <a
            href="{{ $templatesUrl }}"
            class="tm-btn tm-btn--primary"
            x-on:click="assignTemplateSuccessModalOpen = false"
        >
            View it now
        </a>
    </x-slot:footer>
</x-confirm-modal>
