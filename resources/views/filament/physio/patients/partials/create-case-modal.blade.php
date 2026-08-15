<x-form-modal
    title="New case"
    subtitle="Create a new injury or rehabilitation case for this patient."
    alpine-show="createCaseModalOpen"
    wire-reset-method="resetCreateCaseForm"
    lock-when="createCaseSubmitting"
    dialog-id="create-patient-case"
    modal-class="tm-modal--case"
>
    <form
        x-on:submit.prevent="
            if (createCaseSubmitting) return;
            if (! $el.reportValidity()) return;
            createCaseSubmitting = true;
            $wire.createCase().finally(() => { createCaseSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="createCaseSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Case details</p>
                @include('filament.physio.patients.partials.case-form-fields', ['idPrefix' => 'case-create'])
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="createCaseSubmitting"
                x-on:click="if (!createCaseSubmitting) { createCaseModalOpen = false; $wire.resetCreateCaseForm(); }"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="createCaseSubmitting">
                <span x-show="! createCaseSubmitting">Create case</span>
                <span x-show="createCaseSubmitting" x-cloak>Creating…</span>
            </button>
        </div>
    </form>
</x-form-modal>
