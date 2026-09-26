<x-form-modal
    title="Add exercise"
    subtitle="Create a platform-wide exercise for the library."
    alpine-show="createModalOpen"
    wire-reset-method="resetCreateForm"
    alpine-close-method="closeCreateModal"
    lock-when="exerciseCreateSubmitting"
    dialog-id="add-admin-exercise"
>
    <form
        id="admin-exercise-create-form"
        x-on:submit.prevent="
            if (exerciseCreateSubmitting) return;
            if (! $el.reportValidity()) return;
            exerciseCreateSubmitting = true;
            $wire.createExercise().finally(() => { exerciseCreateSubmitting = false });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="exerciseCreateSubmitting">
            @include('filament.admin.pages.partials.admin-exercise-form-fields', [
                'wirePrefix' => 'createData',
                'idPrefix' => 'admin-exercise-create',
                'mode' => 'create',
                'filterOptions' => $adminExerciseFilterOptions,
                'createrTherapists' => $adminExerciseCreaterTherapists,
                'limits' => $this->adminExerciseFormLimits(),
            ])
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="exerciseCreateSubmitting"
                x-on:click="closeCreateModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="exerciseCreateSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="exerciseCreateSubmitting"
                    idle-label="Create exercise"
                    busy-label="Creating…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
