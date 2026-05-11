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

        <div class="filter-bar">
            <div class="filter-search">
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z" />
                </svg>
                <input type="text" placeholder="Search exercises" x-model="search">
            </div>

            <select class="filter-select" x-model="selectedBodyPart">
                <option value="">Body Part</option>
                <option value="Shoulder">Shoulder</option>
                <option value="Core">Core</option>
                <option value="Knee">Knee</option>
                <option value="Hip">Hip</option>
                <option value="Back">Back</option>
                <option value="Ankle">Ankle</option>
            </select>

            <select class="filter-select" x-model="selectedDifficulty">
                <option value="">Difficulty</option>
                <option value="Beginner">Beginner</option>
                <option value="Intermediate">Intermediate</option>
                <option value="Advanced">Advanced</option>
            </select>

            <select class="filter-select" x-model="selectedType">
                <option value="">Type</option>
                <option value="Mobility">Mobility</option>
                <option value="Strength">Strength</option>
                <option value="Rehab">Rehab</option>
                <option value="Balance">Balance</option>
            </select>
        </div>

        <p class="exercises-loading" x-show="loadingList" x-cloak role="status">Loading exercises…</p>

        <div class="exercise-grid" x-show="!loadingList">
            <template x-for="exercise in filteredExercises" :key="exercise.id">
                <div class="exercise-card">
                    <div class="exercise-card-image" :style="`background: ${imageAccent(exercise.bodyPart)}`">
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
                            <p class="exercise-description" x-text="exercise.description"></p>
                        </div>

                        <div class="exercise-tags">
                            <span class="exercise-tag" x-text="exercise.bodyPart"></span>
                            <span class="exercise-tag difficulty-tag" x-text="exercise.difficulty"></span>
                            <span class="exercise-tag subtle-tag" x-text="exercise.type"></span>
                        </div>

                        <div class="exercise-meta">
                            <div>
                                <span class="meta-label">Duration</span>
                                <span class="meta-value" x-text="exercise.duration"></span>
                            </div>
                            <div>
                                <span class="meta-label">Sets</span>
                                <span class="meta-value" x-text="exercise.sets"></span>
                            </div>
                            <div>
                                <span class="meta-label">Reps</span>
                                <span class="meta-value" x-text="exercise.reps"></span>
                            </div>
                        </div>
                    </div>

                    <div class="exercise-card-actions">
                        <button
                            type="button"
                            class="assign-btn"
                            disabled
                            aria-disabled="true"
                            title="Assign is not available yet"
                        >
                            Assign
                        </button>
                        <button type="button" class="edit-btn" x-on:click="openEditModal(exercise)">
                            Edit
                        </button>
                    </div>
                </div>
            </template>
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
                        <div class="field-group full-width">
                            <label for="exercise-name">Name</label>
                            <input id="exercise-name" type="text" x-model="form.name" placeholder="Enter exercise name">
                        </div>

                        <div class="field-group full-width">
                            <label for="exercise-description">Description</label>
                            <textarea id="exercise-description" rows="3" x-model="form.description" placeholder="Write a short description"></textarea>
                        </div>

                        <div class="field-group">
                            <label for="exercise-target-muscle">Target muscle (optional)</label>
                            <input id="exercise-target-muscle" type="text" x-model="form.targetMuscle" placeholder="e.g. Rotator cuff">
                        </div>

                        <div class="field-group">
                            <label for="exercise-equipment">Equipment (optional)</label>
                            <input id="exercise-equipment" type="text" x-model="form.equipmentNeeded" placeholder="e.g. Resistance band">
                        </div>

                        <div class="field-group">
                            <label for="exercise-body-part">Body Part</label>
                            <select id="exercise-body-part" x-model="form.bodyPart">
                                <option value="Shoulder">Shoulder</option>
                                <option value="Core">Core</option>
                                <option value="Knee">Knee</option>
                                <option value="Hip">Hip</option>
                                <option value="Back">Back</option>
                                <option value="Ankle">Ankle</option>
                            </select>
                        </div>

                        <div class="field-group">
                            <label for="exercise-difficulty">Difficulty</label>
                            <select id="exercise-difficulty" x-model="form.difficulty">
                                <option value="Beginner">Beginner</option>
                                <option value="Intermediate">Intermediate</option>
                                <option value="Advanced">Advanced</option>
                            </select>
                        </div>

                        <div class="field-group">
                            <label for="exercise-type">Type</label>
                            <select id="exercise-type" x-model="form.type">
                                <option value="Mobility">Mobility</option>
                                <option value="Strength">Strength</option>
                                <option value="Rehab">Rehab</option>
                                <option value="Balance">Balance</option>
                            </select>
                        </div>

                        <div class="field-group">
                            <label for="exercise-duration">Duration</label>
                            <input id="exercise-duration" type="text" x-model="form.duration" placeholder="e.g. 10 min">
                        </div>

                        <div class="field-group">
                            <label for="exercise-reps">Reps</label>
                            <input id="exercise-reps" type="text" x-model="form.reps" placeholder="e.g. 12">
                        </div>

                        <div class="field-group">
                            <label for="exercise-sets">Sets</label>
                            <input id="exercise-sets" type="text" x-model="form.sets" placeholder="e.g. 3">
                        </div>

                        <div class="field-group full-width">
                            <label for="exercise-instructions">Instructions</label>
                            <textarea id="exercise-instructions" rows="4" x-model="form.instructions" placeholder="Add therapist instructions"></textarea>
                        </div>

                        <div class="field-group full-width">
                            <label for="exercise-video-url">Video URL (optional)</label>
                            <input id="exercise-video-url" type="text" inputmode="url" autocomplete="off" x-model="form.videoUrl" placeholder="https://…">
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
