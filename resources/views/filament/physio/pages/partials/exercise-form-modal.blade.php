<x-form-modal
    title="Edit exercise"
    subtitle="Update this exercise in your therapist library."
    alpine-show="editModalOpen"
    alpine-close-method="editExerciseDraftAccidentalClose($wire)"
    lock-when="editSubmitting"
    dialog-id="physio-edit-exercise-library"
>
    <form wire:ignore x-on:submit.prevent="submitEditExercise($el)">
        <x-modal-draft-restored prefix="editExercise" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="editSubmitting"
            x-on:input.debounce.400ms="editExerciseDraftQueueSave($wire)"
            x-on:change="editExerciseDraftQueueSave($wire)"
        >
            @include('filament.physio.pages.partials.physio-exercise-edit-form-fields-alpine')
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="editSubmitting"
                x-on:click="if (!editSubmitting) editExerciseDraftCancel($wire)"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="editSubmitting">
                <x-loading.busy-button alpine-busy="editSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
