<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/exercises.css') }}" rel="stylesheet">

    <div
        class="exercises-page"
        x-data="physioExercisesPage({
            initialRows: @js($this->libraryRows),
            libraryJsonUrl: @js(route('physio.api.exercises')),
        })"
    >
        <div class="exercises-header">
            <div class="exercises-actions">
                <button type="button" class="new-exercise-btn" x-on:click="openCreateModal()">
                    + New Exercise
                </button>
            </div>
        </div>

        <div class="exercises-stats" x-show="!loadingList" x-cloak aria-label="Library statistics">
            <div class="exercise-stat-card">
                <p class="exercise-stat-label">Total exercises</p>
                <p class="exercise-stat-value" x-text="libraryStats.total"></p>
            </div>
            <div class="exercise-stat-card">
                <p class="exercise-stat-label">With description</p>
                <p class="exercise-stat-value" x-text="libraryStats.withDescription"></p>
            </div>
            <div class="exercise-stat-card">
                <p class="exercise-stat-label">With instructions</p>
                <p class="exercise-stat-value" x-text="libraryStats.withInstructions"></p>
            </div>
            <div class="exercise-stat-card">
                <p class="exercise-stat-label">Body areas in use</p>
                <p class="exercise-stat-value" x-text="libraryStats.distinctBodyAreas"></p>
            </div>
        </div>

        <div class="filter-bar filter-bar-three">
            <div class="filter-search">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z" />
                </svg>
                <input type="text" placeholder="Search exercises" x-model="search">
            </div>

            <select class="filter-select" name="filter_body_area" x-model="selectedBodyArea">
                <option value="">Body area</option>
                <option value="Shoulder">Shoulder</option>
                <option value="Core">Core</option>
                <option value="Knee">Knee</option>
                <option value="Hip">Hip</option>
                <option value="Back">Back</option>
                <option value="Ankle">Ankle</option>
            </select>

            <select class="filter-select" name="filter_difficulety_klevel" x-model="selectedDifficulty">
                <option value="">Difficulty</option>
                <option value="Beginner">Beginner</option>
                <option value="Intermediate">Intermediate</option>
                <option value="Advanced">Advanced</option>
            </select>
        </div>

        <p class="exercises-loading" x-show="loadingList" x-cloak role="status">Loading exercises…</p>

        <div class="exercise-cards-container" x-show="!loadingList && filteredExercises.length > 0" x-cloak>
            <div class="exercise-grid">
            <template x-for="exercise in visibleFilteredExercises" :key="exercise.id">
                <div class="exercise-card">
                    <div class="exercise-card-image" :style="`background: ${imageAccent(exercise.body_area)}`">
                        <div class="exercise-card-image-icon">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M12 2a2.5 2.5 0 1 1 0 5a2.5 2.5 0 0 1 0-5Zm-4 18v-5.5l-2 1.5l-1.2-1.6l4.4-3.3A2 2 0 0 1 10.4 10h3.2a2 2 0 0 1 1.2.4l4.4 3.3l-1.2 1.6l-2-1.5V20h-2v-5h-4v5H8Z" />
                            </svg>
                        </div>
                        <span>Exercise Demo</span>
                    </div>

                    <div class="exercise-card-content">
                        <div class="exercise-card-top">
                            <h2 class="exercise-name" x-text="exercise.name"></h2>
                        </div>

                        <div class="exercise-tags">
                            <span class="exercise-tag" x-show="exercise.body_area" x-text="exercise.body_area"></span>
                            <span class="exercise-tag difficulty-tag" x-show="exercise.difficulety_klevel" x-text="exercise.difficulety_klevel"></span>
                            <span class="exercise-tag subtle-tag" x-show="exercise.target_munscle" x-text="exercise.target_munscle"></span>
                        </div>
                    </div>

                    <div class="exercise-card-actions">
                        <a
                            class="exercise-card-btn exercise-card-btn--view"
                            x-bind:href="`{{ \App\Filament\Physio\Pages\ExerciseDetails::getUrl(panel: 'physio') }}?exercise=${exercise.id}`"
                        >
                            View
                        </a>
                        <button type="button" class="exercise-card-btn exercise-card-btn--edit" x-on:click="openEditModal(exercise)">
                            Edit
                        </button>
                    </div>
                </div>
            </template>
            </div>

            <div class="exercise-load-more" x-show="hasMoreFilteredExercises" x-cloak>
                <button type="button" class="load-more-btn" x-on:click="loadMore()">
                    Load more
                </button>
            </div>
        </div>

        <div class="empty-state" x-show="!loadingList && filteredExercises.length === 0" x-cloak>
            <h3>No exercises found</h3>
            <p
                x-text="exercises.length > 0 ? 'Try changing your search or filters to see more exercises.' : 'Create your first exercise using the New Exercise button.'"
            ></p>
        </div>

        <div class="toast" x-show="toastVisible" x-transition.opacity.duration.200ms x-cloak>
            <span x-text="toastMessage"></span>
        </div>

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
                        <p>Create and organize exercises for your therapist library.</p>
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
                                <span class="field-hint">Optional · DB <code>target_munscle</code> · max 255</span>
                            </div>
                            <input
                                id="exercise-target-munscle"
                                name="target_munscle"
                                type="text"
                                maxlength="255"
                                x-model="form.target_munscle"
                                x-on:input="clearFieldError('target_munscle')"
                                x-bind:aria-invalid="fieldErrors.target_munscle ? 'true' : 'false'"
                                placeholder="e.g. Rotator cuff"
                            >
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
                                <option value="Shoulder">Shoulder</option>
                                <option value="Core">Core</option>
                                <option value="Knee">Knee</option>
                                <option value="Hip">Hip</option>
                                <option value="Back">Back</option>
                                <option value="Ankle">Ankle</option>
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
                                <option value="Beginner">Beginner</option>
                                <option value="Intermediate">Intermediate</option>
                                <option value="Advanced">Advanced</option>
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
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="secondary-btn" x-bind:disabled="saving" x-on:click="!saving && closeModal()">Cancel</button>
                        <button type="submit" class="primary-btn" x-bind:disabled="saving" x-bind:aria-busy="saving">
                            <span x-show="!saving" x-text="editingId ? 'Save Changes' : 'Create Exercise'"></span>
                            <span x-show="saving" x-cloak>Saving…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="{{ asset('js/filament/filament/exercises.js') }}"></script>
</x-filament::page>
