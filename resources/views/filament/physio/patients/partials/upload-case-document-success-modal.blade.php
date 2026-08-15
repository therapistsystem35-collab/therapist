@php
    $documentsUrl = \App\Filament\Physio\Patients\Pages\PatientCaseDocuments::getUrl([
        'patient_id' => $encryptedPatientId,
        'case_id' => $encryptedCaseId,
    ], panel: 'physio');
@endphp

<x-confirm-modal
    title="Document uploaded"
    subtitle="Your file was attached to this case."
    alpine-show="uploadDocSuccessModalOpen"
    dialog-id="case-upload-document-success"
    variant="celebration"
>
    <p class="tm-confirm-text">
        Would you like to view the case documents now?
    </p>

    <x-slot:footer>
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-on:click="uploadDocSuccessModalOpen = false"
        >
            No thank you
        </button>
        <a
            href="{{ $documentsUrl }}"
            class="tm-btn tm-btn--primary"
            x-on:click="uploadDocSuccessModalOpen = false"
        >
            View it now
        </a>
    </x-slot:footer>
</x-confirm-modal>
