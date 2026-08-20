@php
    $caseTemplatesUrl = \App\Filament\Physio\Patients\Pages\PatientCaseTemplates::getUrl([
        'patient_id' => $encryptedPatientId,
        'case_id' => $encryptedCaseId,
    ], panel: 'physio');
@endphp

<x-confirm-modal
    title="Template assigned"
    subtitle="The template is ready."
    alpine-show="assignTemplateSuccessModalOpen"
    dialog-id="assign-template-success"
    variant="celebration"
>
    <p class="tm-confirm-text" x-show="assignTemplateSuccessContext === 'case'" x-cloak>
        Would you like to view the case templates now?
    </p>
    <p class="tm-confirm-text" x-show="assignTemplateSuccessContext === 'session'" x-cloak>
        Would you like to view the session templates now?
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
            href="{{ $caseTemplatesUrl }}"
            class="tm-btn tm-btn--primary"
            x-show="assignTemplateSuccessContext === 'case'"
            x-cloak
            x-on:click="assignTemplateSuccessModalOpen = false"
        >
            View it now
        </a>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-show="assignTemplateSuccessContext === 'session'"
            x-cloak
            x-on:click="assignTemplateSuccessModalOpen = false; $dispatch('scroll-to-session-templates')"
        >
            View it now
        </button>
    </x-slot:footer>
</x-confirm-modal>
