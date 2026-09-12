<x-form-modal
    title="Edit exercise"
    :subtitle="'Update exercise #'.$exerciseId.' metadata and library settings.'"
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditModal"
    lock-when="exerciseEditSubmitting"
    dialog-id="edit-exercise-details"
>
    <form
        id="admin-exercise-details-edit-form"
        wire:key="admin-exercise-details-edit-form-{{ $exerciseId }}"
        x-on:submit.prevent="
            if (exerciseEditSubmitting) return;
            if (! $el.reportValidity()) return;
            exerciseEditSubmitting = true;
            $wire.updateExercise().finally(() => { exerciseEditSubmitting = false });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="exerciseEditSubmitting">
            @include('filament.admin.pages.partials.admin-exercise-form-fields', [
                'wirePrefix' => 'editData',
                'idPrefix' => 'admin-exercise-details-edit',
                'mode' => 'edit',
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
