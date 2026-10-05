@php
    $editExerciseFormSyncMap = [
        '#physio-library-edit-name' => 'editData.name',
        '#physio-library-edit-desc' => 'editData.desc',
        '#physio-library-edit-target' => 'editData.target_munscle',
        '#physio-library-edit-equipment' => 'editData.equipment_needed',
        '#physio-library-edit-body' => 'editData.body_area',
        '#physio-library-edit-difficulty' => 'editData.difficulety_klevel',
        '#physio-library-edit-instructions' => 'editData.instructions',
        '#physio-library-edit-video-url' => 'editData.video_url',
        '#physio-library-edit-active' => 'editData.is_active',
    ];
@endphp
<x-form-modal
    title="Edit exercise"
    subtitle="Update this exercise in your therapist library."
    alpine-show="editModalOpen"
    alpine-close-method="(window.theralinkSyncMappedFormToWire?.($wire, $el.querySelector('form')), editExerciseDraftAccidentalClose($wire))"
    lock-when="editSubmitting"
    dialog-id="physio-edit-exercise-library"
>
    <form
        data-wire-sync-map="{{ json_encode($editExerciseFormSyncMap, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) }}"
        x-on:submit.prevent="submitEditExercise($el)"
    >
        <x-modal-draft-restored prefix="editExercise" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="editSubmitting"
            x-on:input.debounce.400ms="editExerciseDraftQueueSave($wire)"
            x-on:change="editExerciseDraftQueueSave($wire)"
        >
            @include('filament.physio.pages.partials.exercise-form-fields', [
                'wirePrefix' => 'editData',
                'idPrefix' => 'physio-library-edit',
                'legacy' => $this->editLegacy,
            ])

            @include('filament.physio.pages.partials.exercise-form-attachments', [
                'wireProperty' => 'editDocuments',
                'idPrefix' => 'physio-library-edit',
                'existing' => $this->editExistingDocuments,
                'removeAction' => 'removeEditDocument',
            ])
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
