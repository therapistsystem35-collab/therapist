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
            <div class="tm-section">
                <p class="tm-section__title">Exercise details</p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="physio-edit-exercise-name" class="tm-label">Name <span class="tm-required">*</span></label>
                        <input id="physio-edit-exercise-name" type="text" required maxlength="255" class="tm-input" x-model="editDraft.name" />
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="physio-edit-exercise-desc" class="tm-label">Description</label>
                        <textarea id="physio-edit-exercise-desc" rows="3" maxlength="5000" class="tm-input" x-model="editDraft.desc"></textarea>
                    </div>

                    <div class="tm-field">
                        <label for="physio-edit-exercise-target" class="tm-label">Target muscle <span class="tm-required">*</span></label>
                        <select id="physio-edit-exercise-target" required class="tm-input" x-model="editDraft.target_munscle">
                            <option value="Not specified">Not specified</option>
                            @foreach ($this->getTargetMuscleOptions() as $targetMuscleOption)
                                <option value="{{ $targetMuscleOption['value'] }}">{{ $targetMuscleOption['label'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="tm-field">
                        <label for="physio-edit-exercise-equipment" class="tm-label">Equipment</label>
                        <input id="physio-edit-exercise-equipment" type="text" maxlength="255" class="tm-input" x-model="editDraft.equipment_needed" />
                    </div>

                    <div class="tm-field">
                        <label for="physio-edit-exercise-body" class="tm-label">Body area <span class="tm-required">*</span></label>
                        <select id="physio-edit-exercise-body" required class="tm-input" x-model="editDraft.body_area">
                            <option value="Not specified">Not specified</option>
                            @foreach ($this->getBodyAreaOptions() as $bodyAreaOption)
                                <option value="{{ $bodyAreaOption['value'] }}">{{ $bodyAreaOption['label'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="tm-field">
                        <label for="physio-edit-exercise-difficulty" class="tm-label">Difficulty <span class="tm-required">*</span></label>
                        <select id="physio-edit-exercise-difficulty" required class="tm-input" x-model="editDraft.difficulety_klevel">
                            <option value="Not specified">Not specified</option>
                            @foreach ($this->getDifficultyLevelOptions() as $difficultyOption)
                                <option value="{{ $difficultyOption['value'] }}">{{ $difficultyOption['label'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="physio-edit-exercise-instructions" class="tm-label">Instructions</label>
                        <textarea id="physio-edit-exercise-instructions" rows="5" maxlength="65000" class="tm-input" x-model="editDraft.instructions"></textarea>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label class="tm-label" for="physio-edit-exercise-active">Status</label>
                        <label class="exercise-toggle" for="physio-edit-exercise-active">
                            <input id="physio-edit-exercise-active" type="checkbox" x-model="editDraft.is_active" />
                            <span class="exercise-toggle-track" aria-hidden="true"></span>
                            <span class="exercise-toggle-label" x-text="editDraft.is_active ? 'Active' : 'Inactive'"></span>
                        </label>
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button type="button" class="tm-btn tm-btn--cancel" x-bind:disabled="editSubmitting" x-on:click="closeEditModalPatternA()">Cancel</button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="editSubmitting">
                <span x-show="! editSubmitting">Save changes</span>
                <span x-show="editSubmitting" x-cloak>Saving…</span>
            </button>
        </div>
    </form>
</x-form-modal>
