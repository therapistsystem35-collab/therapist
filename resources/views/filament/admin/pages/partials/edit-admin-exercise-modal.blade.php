<x-form-modal
    title="Edit exercise"
    subtitle="Update library metadata, classification, and ownership."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditModal"
    lock-when="exerciseEditSubmitting"
    dialog-id="edit-admin-exercise"
>
    <form
        id="admin-exercise-edit-form"
        wire:ignore.self
        x-on:submit.prevent="submitEditExercise($el)"
    >
        <fieldset class="tm-form-body" x-bind:disabled="exerciseEditSubmitting">
            @include('filament.admin.pages.partials.admin-exercise-edit-form-fields-alpine', [
                'idPrefix' => 'admin-exercise-edit',
                'filterOptions' => $adminExerciseFilterOptions,
                'createrTherapists' => $adminExerciseCreaterTherapists,
                'limits' => $this->adminExerciseFormLimits(),
            ])
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="exerciseEditSubmitting"
                x-on:click="closeEditModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="exerciseEditSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="exerciseEditSubmitting"
                    idle-label="Save changes"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
