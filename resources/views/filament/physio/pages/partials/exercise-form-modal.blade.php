<div
    class="modal-backdrop"
    x-cloak
    x-show="showModal"
    x-transition.opacity
    x-on:click.self="!saving && closeModal()"
    x-on:keydown.escape.window="!saving && closeModal()"
>
    <div class="exercise-modal" x-show="showModal" x-transition.scale.origin.top>
        <div class="modal-header">
            <div>
                <p class="modal-eyebrow">Exercise Library</p>
                <h3 x-text="editingId ? 'Edit Exercise' : 'New Exercise'"></h3>
                <p x-text="detailsMode ? 'Update this exercise in your therapist library.' : 'Create and organize exercises for your therapist library.'"></p>
            </div>
            <button type="button" class="icon-close-btn" x-bind:disabled="saving" x-on:click="!saving && closeModal()">×</button>
        </div>

        <form class="exercise-form" x-on:submit.prevent="saveExercise()">
            <div class="form-grid two-columns">
                <div class="field-group full-width" x-bind:class="{ 'has-field-error': fieldErrors.name }">
                    <div class="field-label-row">
                        <label for="exercise-name">Name</label>
                        <span class="field-hint">Required · DB <code>name</code> · max 255</span>
                    </div>
                    <input
                        id="exercise-name"
                        name="name"
                        type="text"
                        maxlength="255"
                        x-model="form.name"
                        x-on:input="clearFieldError('name')"
                        x-bind:aria-invalid="fieldErrors.name ? 'true' : 'false'"
                        placeholder="Exercise name"
                    >
                    <p class="field-error" x-show="fieldErrors.name" x-text="fieldErrors.name"></p>
                </div>

                <div class="field-group full-width" x-bind:class="{ 'has-field-error': fieldErrors.desc }">
                    <div class="field-label-row">
                        <label for="exercise-desc">Description</label>
                        <span class="field-hint">Optional · DB <code>desc</code> · max 5000</span>
                    </div>
                    <textarea
                        id="exercise-desc"
                        name="desc"
                        rows="3"
                        maxlength="5000"
                        x-model="form.desc"
                        x-on:input="clearFieldError('desc')"
                        x-bind:aria-invalid="fieldErrors.desc ? 'true' : 'false'"
                        placeholder="Short description"
                    ></textarea>
                    <p class="field-error" x-show="fieldErrors.desc" x-text="fieldErrors.desc"></p>
                </div>

                <div class="field-group" x-bind:class="{ 'has-field-error': fieldErrors.target_munscle }">
                    <div class="field-label-row">
                        <label for="exercise-target-munscle">Target muscle</label>
                        <span class="field-hint">DB <code>target_munscle</code> · choose or Not specified</span>
                    </div>
                    <select
                        id="exercise-target-munscle"
                        name="target_munscle"
                        x-model="form.target_munscle"
                        x-on:change="clearFieldError('target_munscle')"
                        x-bind:aria-invalid="fieldErrors.target_munscle ? 'true' : 'false'"
                    >
                        <option value="Not specified">Not specified</option>
                        @foreach ($this->getTargetMuscleOptions() as $targetMuscleOption)
                            <option value="{{ $targetMuscleOption['value'] }}">{{ $targetMuscleOption['label'] }}</option>
                        @endforeach
                    </select>
                    <p class="field-error" x-show="fieldErrors.target_munscle" x-text="fieldErrors.target_munscle"></p>
                </div>

                <div class="field-group" x-bind:class="{ 'has-field-error': fieldErrors.equipment_needed }">
                    <div class="field-label-row">
                        <label for="exercise-equipment-needed">Equipment</label>
                        <span class="field-hint">Optional · DB <code>equipment_needed</code> · max 255</span>
                    </div>
                    <input
                        id="exercise-equipment-needed"
                        name="equipment_needed"
                        type="text"
                        maxlength="255"
                        x-model="form.equipment_needed"
                        x-on:input="clearFieldError('equipment_needed')"
                        x-bind:aria-invalid="fieldErrors.equipment_needed ? 'true' : 'false'"
                        placeholder="e.g. Resistance band"
                    >
                    <p class="field-error" x-show="fieldErrors.equipment_needed" x-text="fieldErrors.equipment_needed"></p>
                </div>

                <div class="field-group" x-bind:class="{ 'has-field-error': fieldErrors.body_area }">
                    <div class="field-label-row">
                        <label for="exercise-body-area">Body area</label>
                        <span class="field-hint">DB <code>body_area</code> · choose or Not specified</span>
                    </div>
                    <select
                        id="exercise-body-area"
                        name="body_area"
                        x-model="form.body_area"
                        x-on:change="clearFieldError('body_area')"
                        x-bind:aria-invalid="fieldErrors.body_area ? 'true' : 'false'"
                    >
                        <option value="Not specified">Not specified</option>
                        @foreach ($this->getBodyAreaOptions() as $bodyAreaOption)
                            <option value="{{ $bodyAreaOption['value'] }}">{{ $bodyAreaOption['label'] }}</option>
                        @endforeach
                    </select>
                    <p class="field-error" x-show="fieldErrors.body_area" x-text="fieldErrors.body_area"></p>
                </div>

                <div class="field-group" x-bind:class="{ 'has-field-error': fieldErrors.difficulety_klevel }">
                    <div class="field-label-row">
                        <label for="exercise-difficulety-klevel">Difficulty</label>
                        <span class="field-hint">DB <code>difficulety_klevel</code> · choose or Not specified</span>
                    </div>
                    <select
                        id="exercise-difficulety-klevel"
                        name="difficulety_klevel"
                        x-model="form.difficulety_klevel"
                        x-on:change="clearFieldError('difficulety_klevel')"
                        x-bind:aria-invalid="fieldErrors.difficulety_klevel ? 'true' : 'false'"
                    >
                        <option value="Not specified">Not specified</option>
                        @foreach ($this->getDifficultyLevelOptions() as $difficultyOption)
                            <option value="{{ $difficultyOption['value'] }}">{{ $difficultyOption['label'] }}</option>
                        @endforeach
                    </select>
                    <p class="field-error" x-show="fieldErrors.difficulety_klevel" x-text="fieldErrors.difficulety_klevel"></p>
                </div>

                <div class="field-group full-width" x-bind:class="{ 'has-field-error': fieldErrors.instructions }">
                    <div class="field-label-row">
                        <label for="exercise-instructions">Instructions</label>
                        <span class="field-hint">Optional · DB <code>instructions</code> · max 65000</span>
                    </div>
                    <textarea
                        id="exercise-instructions"
                        name="instructions"
                        rows="5"
                        maxlength="65000"
                        x-model="form.instructions"
                        x-on:input="clearFieldError('instructions')"
                        x-bind:aria-invalid="fieldErrors.instructions ? 'true' : 'false'"
                        placeholder="Therapist instructions"
                    ></textarea>
                    <p class="field-error" x-show="fieldErrors.instructions" x-text="fieldErrors.instructions"></p>
                </div>

                <div class="field-group full-width exercise-form-toggle-row">
                    <div class="field-label-row">
                        <label for="exercise-is-active">Status</label>
                        <span class="field-hint">Your custom exercise · <code>is_active</code> · inactive entries stay in your library</span>
                    </div>
                    <label class="exercise-toggle" for="exercise-is-active">
                        <input
                            id="exercise-is-active"
                            type="checkbox"
                            name="is_active"
                            x-model="form.is_active"
                        />
                        <span class="exercise-toggle-track" aria-hidden="true"></span>
                        <span class="exercise-toggle-label" x-text="form.is_active ? 'Active' : 'Inactive'"></span>
                    </label>
                </div>
            </div>

            <div class="modal-actions">
                <button type="button" class="secondary-btn" x-bind:disabled="saving" x-on:click="!saving && closeModal()">Cancel</button>
                <button type="submit" class="primary-btn" x-bind:disabled="saving" x-bind:aria-busy="saving">
                    <span class="tl-loading-busy-label" x-show="!saving" x-text="editingId ? 'Save Changes' : 'Create Exercise'"></span>
                    <span class="tl-loading-busy-label" x-show="saving" x-cloak>Saving…</span>
                </button>
            </div>
        </form>
    </div>
</div>
