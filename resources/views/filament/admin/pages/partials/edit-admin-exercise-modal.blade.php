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
        wire:key="admin-exercise-edit-form-{{ $editingExerciseId ?? 'none' }}"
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
                'idPrefix' => 'admin-exercise-edit',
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
                <span x-show="! exerciseEditSubmitting">Save changes</span>
                <span x-show="exerciseEditSubmitting" x-cloak>Saving…</span>
            </button>
        </div>
    </form>
</x-form-modal>
