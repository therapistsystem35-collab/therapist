@php($legacyChoices = $this->legacyChoices())
<x-form-modal
    title="Edit exercise"
    subtitle="Update this exercise in your therapist library."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditModalPatternA"
    lock-when="editSubmitting"
    dialog-id="physio-edit-exercise-details"
>
    <form x-on:submit.prevent="submitEditModalPatternA($el)">
        <fieldset class="tm-form-body" x-bind:disabled="editSubmitting">
            @include('filament.physio.pages.partials.exercise-form-fields', [
                'wirePrefix' => 'editData',
                'idPrefix' => 'physio-edit-exercise',
                'legacy' => $legacyChoices,
            ])
        </fieldset>

        <div class="tm-footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="editSubmitting" x-on:click="closeEditModalPatternA()">Cancel</button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="editSubmitting">
                <x-loading.busy-button
                    alpine-busy="editSubmitting"
                    idle-label="Save changes"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
