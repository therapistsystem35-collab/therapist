<div class="tm-section">
    <p class="tm-section__title">Exercise details</p>
    <div class="tm-grid">
        <div class="tm-field tm-field--full">
            <label for="physio-library-edit-name" class="tm-label">
                Name <span class="tm-required">*</span>
            </label>
            <input
                id="physio-library-edit-name"
                name="name"
                type="text"
                class="tm-input"
                wire:model.blur="editData.name"
                required
                maxlength="255"
                autocomplete="off"
                placeholder="Exercise name"
                x-name-capitalize
            />
        </div>

        <div class="tm-field tm-field--full">
            <label for="physio-library-edit-desc" class="tm-label">Description</label>
            <textarea
                id="physio-library-edit-desc"
                name="desc"
                class="tm-input"
                wire:model.blur="editData.desc"
                rows="3"
                maxlength="5000"
                placeholder="Short description"
            ></textarea>
        </div>

        <div class="tm-field">
            <label for="physio-library-edit-target" class="tm-label">Target muscle</label>
            <select
                id="physio-library-edit-target"
                name="target_munscle"
                class="tm-input"
                wire:model.blur="editData.target_munscle"
            >
                <option value="Not specified">Not specified</option>
                @foreach ($this->getTargetMuscleOptions() as $targetMuscleOption)
                    <option value="{{ $targetMuscleOption['value'] }}">{{ $targetMuscleOption['label'] }}</option>
                @endforeach
                <template x-if="$wire.editLegacy.target_munscle">
                    <option x-bind:value="$wire.editLegacy.target_munscle" x-text="$wire.editLegacy.target_munscle"></option>
                </template>
            </select>
        </div>

        <div class="tm-field">
            <label for="physio-library-edit-equipment" class="tm-label">Equipment</label>
            <input
                id="physio-library-edit-equipment"
                name="equipment_needed"
                type="text"
                class="tm-input"
                wire:model.blur="editData.equipment_needed"
                maxlength="255"
                placeholder="e.g. Resistance band"
            />
        </div>

        <div class="tm-field">
            <label for="physio-library-edit-body" class="tm-label">Body area</label>
            <select
                id="physio-library-edit-body"
                name="body_area"
                class="tm-input"
                wire:model.blur="editData.body_area"
            >
                <option value="Not specified">Not specified</option>
                @foreach ($this->getBodyAreaOptions() as $bodyAreaOption)
                    <option value="{{ $bodyAreaOption['value'] }}">{{ $bodyAreaOption['label'] }}</option>
                @endforeach
                <template x-if="$wire.editLegacy.body_area">
                    <option x-bind:value="$wire.editLegacy.body_area" x-text="$wire.editLegacy.body_area"></option>
                </template>
            </select>
        </div>

        <div class="tm-field">
            <label for="physio-library-edit-difficulty" class="tm-label">Difficulty <span class="tm-required">*</span></label>
            <select
                id="physio-library-edit-difficulty"
                name="difficulety_klevel"
                class="tm-input"
                wire:model.blur="editData.difficulety_klevel"
                required
            >
                <option value="Not specified">Not specified</option>
                @foreach ($this->getDifficultyLevelOptions() as $difficultyOption)
                    <option value="{{ $difficultyOption['value'] }}">{{ $difficultyOption['label'] }}</option>
                @endforeach
                <template x-if="$wire.editLegacy.difficulety_klevel">
                    <option x-bind:value="$wire.editLegacy.difficulety_klevel" x-text="$wire.editLegacy.difficulety_klevel"></option>
                </template>
            </select>
        </div>

        <div class="tm-field tm-field--full">
            <label for="physio-library-edit-instructions" class="tm-label">Instructions</label>
            <textarea
                id="physio-library-edit-instructions"
                name="instructions"
                class="tm-input"
                wire:model.blur="editData.instructions"
                rows="5"
                maxlength="65000"
                placeholder="Therapist instructions"
            ></textarea>
        </div>

        <div class="tm-field tm-field--full">
            <label for="physio-library-edit-video-url" class="tm-label">Video URL</label>
            <input
                id="physio-library-edit-video-url"
                name="video_url"
                type="url"
                maxlength="2048"
                class="tm-input"
                wire:model.blur="editData.video_url"
                placeholder="https://…"
            />
        </div>

        <div class="tm-field tm-field--full">
            <label class="tm-label" for="physio-library-edit-active">Status</label>
            <label class="exercise-toggle" for="physio-library-edit-active">
                <input id="physio-library-edit-active" type="checkbox" wire:model.live="editData.is_active" />
                <span class="exercise-toggle-track" aria-hidden="true"></span>
                <span class="exercise-toggle-label" x-text="!!$wire.editData.is_active ? 'Active' : 'Inactive'"></span>
            </label>
        </div>
    </div>
</div>
