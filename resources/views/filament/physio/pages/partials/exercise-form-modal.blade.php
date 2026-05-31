<x-form-modal
    title="Edit exercise"
    subtitle="Update this exercise in your therapist library."
    alpine-show="editModalOpen"
    alpine-close-method="closeEditModal"
    lock-when="editSubmitting"
    dialog-id="physio-edit-exercise-library"
>
    <form wire:ignore.self x-on:submit.prevent="submitEditExercise($el)">
        <fieldset class="tm-form-body" x-bind:disabled="editSubmitting">
            @include('filament.physio.pages.partials.physio-exercise-edit-form-fields-alpine')
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="editSubmitting"
                x-on:click="closeEditModal()"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="editSubmitting">
                <x-loading.busy-button alpine-busy="editSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
