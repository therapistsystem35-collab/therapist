<x-form-modal
    title="New case"
    subtitle="Create a new injury or rehabilitation case for this patient."
    alpine-show="createCaseModalOpen"
    alpine-close-method="newCaseDraftAccidentalClose($wire)"
    lock-when="createCaseSubmitting"
    dialog-id="create-patient-case"
    modal-class="tm-modal--case"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (createCaseSubmitting) return;
            if (! $el.reportValidity()) return;
            createCaseSubmitting = true;
            $wire.createCase().finally(() => { createCaseSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="newCase" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="createCaseSubmitting"
            x-on:input.debounce.400ms="newCaseDraftQueueSave($wire)"
            x-on:change="newCaseDraftQueueSave($wire)"
        >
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
                x-on:click="if (!createCaseSubmitting) newCaseDraftCancel($wire)"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="createCaseSubmitting">
                <x-loading.busy-button
                    alpine-busy="createCaseSubmitting"
                    idle-label="Create case"
                    busy-label="Creating…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
