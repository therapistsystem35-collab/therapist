@php
    $adminExercisesAlpinePayload = [
        'exercises' => $exerciseCardRows,
        'filterOptions' => $adminExerciseFilterOptions,
        'stats' => $adminExerciseStats,
        'exerciseDetailUrlSample' => \App\Filament\Admin\Pages\ExerciseDetails::getUrl(['exercise_id' => 1], panel: 'admin'),
        'createrTherapists' => $adminExerciseCreaterTherapists,
        'currentUserId' => auth()->id() !== null ? (int) auth()->id() : null,
    ];
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/exercises.css') }}" rel="stylesheet">

    <div
        class="admin-page-shell"
        x-data="adminExercisesPage(@js($adminExercisesAlpinePayload))"
        x-on:keydown.escape.window="closeAnyExerciseModal()"
    >
        <div class="admin-page-shell__card exercises-page">
            <header class="exercises-page__header">
                <div class="exercises-page__header-row">
                    <div class="exercises-page__header-copy">
                        <h1 class="exercises-page__title">Exercises</h1>
                        <p class="exercises-page__intro">
                            Platform-wide exercise library overview. Filters apply only in the browser and do not reload the page.
                        </p>
                    </div>
                    <button type="button" class="exercises-page__btn-add" x-on:click="openCreateModal()">
                        Add exercise
                    </button>
                </div>
            </header>

            <section class="exercises-page__stats" aria-label="Exercise library statistics">
                <article class="exercises-page__stat-card">
                    <p class="exercises-page__stat-label">Total exercises</p>
                    <p class="exercises-page__stat-value" x-text="formatCount(stats.total)"></p>
                    <p class="exercises-page__stat-meta">All records in the library</p>
                </article>
                <article class="exercises-page__stat-card">
                    <p class="exercises-page__stat-label">Active</p>
                    <p class="exercises-page__stat-value" x-text="formatCount(stats.active)"></p>
                    <p class="exercises-page__stat-meta">Available for assignment</p>
                </article>
                <article class="exercises-page__stat-card">
                    <p class="exercises-page__stat-label">Inactive</p>
                    <p class="exercises-page__stat-value" x-text="formatCount(stats.inactive)"></p>
                    <p class="exercises-page__stat-meta">Hidden from active use</p>
                </article>
                <article class="exercises-page__stat-card">
                    <p class="exercises-page__stat-label">Default library</p>
                    <p class="exercises-page__stat-value" x-text="formatCount(stats.default_library)"></p>
                    <p class="exercises-page__stat-meta">Marked as default stock</p>
                </article>
                <article class="exercises-page__stat-card">
                    <p class="exercises-page__stat-label">With images</p>
                    <p class="exercises-page__stat-value" x-text="formatCount(stats.with_images)"></p>
                    <p class="exercises-page__stat-meta">At least one media asset</p>
                </article>
            </section>

            <div class="exercises-page__filters" aria-label="Filter exercises">
                <div class="exercises-page__filter-search">
                    <svg class="exercises-page__filter-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <path
                            fill="currentColor"
                            d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z"
                        />
                    </svg>
                    <input
                        type="search"
                        class="exercises-page__filter-input"
                        placeholder="Search name, area, muscle, equipment…"
                        x-model.debounce.300ms="search"
                        autocomplete="off"
                    />
                </div>

                <div class="exercises-page__filter-row">
                    <label class="exercises-page__filter-field">
                        <span class="exercises-page__filter-label">Body area</span>
                        <select class="exercises-page__filter-select" x-model="bodyArea">
                            <option value="">All areas</option>
                            <template x-for="area in bodyAreas" :key="area">
                                <option x-bind:value="area" x-text="formatBodyAreaLabel(area)"></option>
                            </template>
                        </select>
                    </label>

                    <label class="exercises-page__filter-field">
                        <span class="exercises-page__filter-label">Difficulty</span>
                        <select class="exercises-page__filter-select" x-model="difficulty">
                            <option value="">All levels</option>
                            <template x-for="d in difficulties" :key="d">
                                <option x-bind:value="d" x-text="formatDifficultyLabel(d)"></option>
                            </template>
                        </select>
                    </label>

                    <label class="exercises-page__filter-field">
                        <span class="exercises-page__filter-label">Status</span>
                        <select class="exercises-page__filter-select" x-model="activeFilter">
                            <option value="all">Active + inactive</option>
                            <option value="active">Active only</option>
                            <option value="inactive">Inactive only</option>
                        </select>
                    </label>

                    <label class="exercises-page__filter-field">
                        <span class="exercises-page__filter-label">Library type</span>
                        <select class="exercises-page__filter-select" x-model="defaultFilter">
                            <option value="all">All types</option>
                            <option value="default">Default library</option>
                            <option value="custom">Non-default</option>
                        </select>
                    </label>

                    <div class="exercises-page__filter-actions">
                        <button type="button" class="exercises-page__btn-secondary" x-on:click="clearFilters()">
                            Clear filters
                        </button>
                    </div>
                </div>

                <p class="exercises-page__filter-summary" x-cloak>
                    Showing
                    <strong x-text="visibleFilteredExercises.length"></strong>
                    displayed ·
                    <strong x-text="filteredExercises.length"></strong>
                    match filters ·
                    <strong x-text="formatCount(exercises.length)"></strong>
                    total in library
                </p>
            </div>

            <div class="exercises-page__cards-wrap" x-show="filteredExercises.length > 0" x-cloak>
                <ul class="exercises-page__card-grid">
                    <template x-for="ex in visibleFilteredExercises" :key="ex.id">
                        <li class="exercises-page__card">
                            <div class="exercises-page__card-top">
                                <div class="exercises-page__card-title-wrap">
                                    <h2 class="exercises-page__card-title" x-text="ex.name"></h2>
                                </div>
                                <div class="exercises-page__card-badges">
                                    <span
                                        class="exercises-page__badge"
                                        x-bind:class="ex.is_active ? 'exercises-page__badge--success' : 'exercises-page__badge--muted'"
                                        x-text="ex.is_active ? 'Active' : 'Inactive'"
                                    ></span>
                                    <span
                                        class="exercises-page__badge"
                                        x-bind:class="ex.is_default ? 'exercises-page__badge--neutral' : 'exercises-page__badge--outline'"
                                        x-text="ex.is_default ? 'Default' : 'Custom'"
                                    ></span>
                                </div>
                            </div>

                            <ul class="exercises-page__card-tags" x-show="ex.body_area || ex.difficulety_klevel || ex.target_munscle">
                                <li class="exercises-page__tag" x-show="ex.body_area" x-text="formatBodyAreaLabel(ex.body_area)"></li>
                                <li class="exercises-page__tag exercises-page__tag--accent" x-show="ex.difficulety_klevel" x-text="formatDifficultyLabel(ex.difficulety_klevel)"></li>
                                <li class="exercises-page__tag exercises-page__tag--subtle" x-show="ex.target_munscle" x-text="formatTargetMuscleLabel(ex.target_munscle)"></li>
                            </ul>

                            <p class="exercises-page__card-desc" x-show="ex.desc" x-text="ex.desc"></p>

                            <dl class="exercises-page__card-meta">
                                <div class="exercises-page__meta-row" x-show="ex.equipment_needed">
                                    <dt>Equipment</dt>
                                    <dd x-text="ex.equipment_needed"></dd>
                                </div>
                                <div class="exercises-page__meta-row">
                                    <dt>Images</dt>
                                    <dd x-text="ex.images_count"></dd>
                                </div>
                            </dl>

                            <div class="exercises-page__card-actions">
                                <a
                                    class="exercises-page__card-action-btn exercises-page__card-action-btn--view exercises-page__card-action-btn--enabled"
                                    :href="exerciseDetailHref(ex.id)"
                                >
                                    View
                                </a>
                                <button
                                    type="button"
                                    class="exercises-page__card-action-btn exercises-page__card-action-btn--edit exercises-page__card-action-btn--enabled"
                                    x-on:click="openEditModal(ex)"
                                >
                                    Edit
                                </button>
                            </div>
                        </li>
                    </template>
                </ul>

                <div class="exercises-page__load-more" x-show="hasMoreFilteredCards" x-cloak>
                    <button type="button" class="exercises-page__load-more-btn" x-on:click="loadMoreCards()">
                        Load more
                    </button>
                </div>
            </div>

            <div class="exercises-page__empty" x-show="filteredExercises.length === 0" x-cloak>
                <h2 class="exercises-page__empty-title">No exercises match</h2>
                <p class="exercises-page__empty-text">
                    <span x-show="exercises.length > 0">Try clearing filters or changing your search.</span>
                    <span x-show="exercises.length === 0">There are no exercises in the database yet.</span>
                </p>
                <button type="button" class="exercises-page__btn-secondary" x-on:click="clearFilters()" x-show="exercises.length > 0">
                    Reset filters
                </button>
            </div>
        </div>

        {{-- Create exercise --}}
        <div
            class="exercises-page__modal-backdrop"
            x-show="showCreateModal"
            x-cloak
            x-transition.opacity.duration.200ms
            x-on:click.self="!savingCreate && closeCreateModal()"
            role="presentation"
        >
            <div
                class="exercises-page__modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="admin-exercise-create-title"
                x-on:click.stop
            >
                <div class="exercises-page__modal-loading" x-show="savingCreate" x-cloak aria-live="polite">
                    <span class="exercises-page__modal-loading-spinner" aria-hidden="true"></span>
                    <span>Saving…</span>
                </div>

                <div class="exercises-page__modal-head">
                    <h2 id="admin-exercise-create-title" class="exercises-page__modal-title">Add exercise</h2>
                    <button
                        type="button"
                        class="exercises-page__modal-close"
                        x-bind:disabled="savingCreate"
                        x-on:click="closeCreateModal()"
                        aria-label="Close"
                    >
                        ×
                    </button>
                </div>

                <form class="exercises-page__modal-form" x-on:submit.prevent="submitCreate()" novalidate>
                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': createFieldErrors.name }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-create-name" class="exercises-page__modal-label">
                                Name <span class="exercises-page__modal-required" aria-hidden="true">*</span>
                            </label>
                            <span class="exercises-page__modal-hint">Required · max <span x-text="LIMITS.nameMax"></span></span>
                        </div>
                        <input
                            id="admin-exercise-create-name"
                            type="text"
                            class="exercises-page__modal-input"
                            name="name"
                            autocomplete="off"
                            x-model="createForm.name"
                            x-bind:maxlength="LIMITS.nameMax"
                            x-on:input="clearCreateFieldError('name')"
                            x-bind:aria-invalid="createFieldErrors.name ? 'true' : 'false'"
                            aria-describedby="admin-exercise-create-name-error"
                        />
                        <p
                            id="admin-exercise-create-name-error"
                            class="exercises-page__modal-error"
                            x-show="createFieldErrors.name"
                            x-cloak
                            x-text="createFieldErrors.name"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': createFieldErrors.desc }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-create-desc" class="exercises-page__modal-label">Description</label>
                            <span class="exercises-page__modal-hint">
                                Optional · <span x-text="(createForm.desc || '').length"></span>/<span x-text="LIMITS.descMax"></span>
                            </span>
                        </div>
                        <textarea
                            id="admin-exercise-create-desc"
                            class="exercises-page__modal-textarea"
                            name="desc"
                            rows="3"
                            x-model="createForm.desc"
                            x-bind:maxlength="LIMITS.descMax"
                            x-on:input="clearCreateFieldError('desc')"
                            x-bind:aria-invalid="createFieldErrors.desc ? 'true' : 'false'"
                            aria-describedby="admin-exercise-create-desc-error"
                        ></textarea>
                        <p
                            id="admin-exercise-create-desc-error"
                            class="exercises-page__modal-error"
                            x-show="createFieldErrors.desc"
                            x-cloak
                            x-text="createFieldErrors.desc"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': createFieldErrors.instructions }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-create-instructions" class="exercises-page__modal-label">Instructions</label>
                            <span class="exercises-page__modal-hint">
                                Optional · <span x-text="(createForm.instructions || '').length"></span>/<span x-text="LIMITS.instructionsMax"></span>
                            </span>
                        </div>
                        <textarea
                            id="admin-exercise-create-instructions"
                            class="exercises-page__modal-textarea"
                            name="instructions"
                            rows="4"
                            x-model="createForm.instructions"
                            x-bind:maxlength="LIMITS.instructionsMax"
                            x-on:input="clearCreateFieldError('instructions')"
                            x-bind:aria-invalid="createFieldErrors.instructions ? 'true' : 'false'"
                            aria-describedby="admin-exercise-create-instructions-error"
                        ></textarea>
                        <p
                            id="admin-exercise-create-instructions-error"
                            class="exercises-page__modal-error"
                            x-show="createFieldErrors.instructions"
                            x-cloak
                            x-text="createFieldErrors.instructions"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': createFieldErrors.target_munscle }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-create-target-munscle" class="exercises-page__modal-label">Target muscle</label>
                            <span class="exercises-page__modal-hint">Optional · choose or Not specified</span>
                        </div>
                        <select
                            id="admin-exercise-create-target-munscle"
                            class="exercises-page__modal-select"
                            name="target_munscle"
                            x-model="createForm.target_munscle"
                            x-on:change="clearCreateFieldError('target_munscle')"
                            x-bind:aria-invalid="createFieldErrors.target_munscle ? 'true' : 'false'"
                            aria-describedby="admin-exercise-create-target-munscle-error"
                        >
                            <option value="Not specified">Not specified</option>
                            <template x-for="opt in targetMuscles" :key="'create-muscle-' + opt">
                                <option x-bind:value="opt" x-text="formatTargetMuscleLabel(opt)"></option>
                            </template>
                        </select>
                        <p
                            id="admin-exercise-create-target-munscle-error"
                            class="exercises-page__modal-error"
                            x-show="createFieldErrors.target_munscle"
                            x-cloak
                            x-text="createFieldErrors.target_munscle"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': createFieldErrors.body_area }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-create-body-area" class="exercises-page__modal-label">Body area</label>
                            <span class="exercises-page__modal-hint">Optional · choose or Not specified</span>
                        </div>
                        <select
                            id="admin-exercise-create-body-area"
                            class="exercises-page__modal-select"
                            name="body_area"
                            x-model="createForm.body_area"
                            x-on:change="clearCreateFieldError('body_area')"
                            x-bind:aria-invalid="createFieldErrors.body_area ? 'true' : 'false'"
                            aria-describedby="admin-exercise-create-body-area-error"
                        >
                            <option value="Not specified">Not specified</option>
                            <template x-for="opt in bodyAreas" :key="'create-area-' + opt">
                                <option x-bind:value="opt" x-text="formatBodyAreaLabel(opt)"></option>
                            </template>
                        </select>
                        <p
                            id="admin-exercise-create-body-area-error"
                            class="exercises-page__modal-error"
                            x-show="createFieldErrors.body_area"
                            x-cloak
                            x-text="createFieldErrors.body_area"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': createFieldErrors.difficulety_klevel }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-create-difficulety-klevel" class="exercises-page__modal-label">Difficulty level</label>
                            <span class="exercises-page__modal-hint">Optional · choose or Not specified</span>
                        </div>
                        <select
                            id="admin-exercise-create-difficulety-klevel"
                            class="exercises-page__modal-select"
                            name="difficulety_klevel"
                            x-model="createForm.difficulety_klevel"
                            x-on:change="clearCreateFieldError('difficulety_klevel')"
                            x-bind:aria-invalid="createFieldErrors.difficulety_klevel ? 'true' : 'false'"
                            aria-describedby="admin-exercise-create-difficulety-klevel-error"
                        >
                            <option value="Not specified">Not specified</option>
                            <template x-for="opt in difficulties" :key="'create-diff-' + opt">
                                <option x-bind:value="opt" x-text="formatDifficultyLabel(opt)"></option>
                            </template>
                        </select>
                        <p
                            id="admin-exercise-create-difficulety-klevel-error"
                            class="exercises-page__modal-error"
                            x-show="createFieldErrors.difficulety_klevel"
                            x-cloak
                            x-text="createFieldErrors.difficulety_klevel"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': createFieldErrors.equipment_needed }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-create-equipment-needed" class="exercises-page__modal-label">Equipment needed</label>
                            <span class="exercises-page__modal-hint">
                                Optional · <span x-text="(createForm.equipment_needed || '').length"></span>/<span x-text="LIMITS.equipmentMax"></span>
                            </span>
                        </div>
                        <input
                            id="admin-exercise-create-equipment-needed"
                            type="text"
                            class="exercises-page__modal-input"
                            name="equipment_needed"
                            autocomplete="off"
                            x-model="createForm.equipment_needed"
                            x-bind:maxlength="LIMITS.equipmentMax"
                            x-on:input="clearCreateFieldError('equipment_needed')"
                            x-bind:aria-invalid="createFieldErrors.equipment_needed ? 'true' : 'false'"
                            aria-describedby="admin-exercise-create-equipment-needed-error"
                        />
                        <p
                            id="admin-exercise-create-equipment-needed-error"
                            class="exercises-page__modal-error"
                            x-show="createFieldErrors.equipment_needed"
                            x-cloak
                            x-text="createFieldErrors.equipment_needed"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': createFieldErrors.creater_therapist_user_id }">
                        <div class="exercises-page__modal-label-row">
                            <span class="exercises-page__modal-label">Creater</span>
                            <span class="exercises-page__modal-hint">Who created this exercise record</span>
                        </div>
                        <div class="exercises-page__modal-radio-stack" role="radiogroup" aria-label="Creater">
                            <label class="exercises-page__modal-radio">
                                <input type="radio" name="creater_type" value="none" x-model="createForm.creater_type" x-on:change="onCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">No creater</span>
                            </label>
                            <label class="exercises-page__modal-radio">
                                <input type="radio" name="creater_type" value="me" x-model="createForm.creater_type" x-on:change="onCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">Me</span>
                                <span class="exercises-page__modal-radio-hint">Uses your logged-in user</span>
                            </label>
                            <label class="exercises-page__modal-radio">
                                <input type="radio" name="creater_type" value="therapist" x-model="createForm.creater_type" x-on:change="onCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">Therapist</span>
                                <span class="exercises-page__modal-radio-hint">Pick a therapist account</span>
                            </label>
                        </div>
                        <div class="exercises-page__modal-field exercises-page__modal-field--nested" x-show="createForm.creater_type === 'therapist'" x-cloak>
                            <label for="admin-exercise-create-creater-therapist" class="exercises-page__modal-label">Therapist</label>
                            <select
                                id="admin-exercise-create-creater-therapist"
                                class="exercises-page__modal-select"
                                name="creater_therapist_user_id"
                                x-model="createForm.creater_therapist_user_id"
                                x-on:change="clearCreateFieldError('creater_therapist_user_id')"
                                x-bind:aria-invalid="createFieldErrors.creater_therapist_user_id ? 'true' : 'false'"
                                aria-describedby="admin-exercise-create-creater-therapist-error"
                            >
                                <option value="">Select a therapist…</option>
                                <template x-for="t in createrTherapists" :key="'creater-t-' + t.user_id">
                                    <option x-bind:value="String(t.user_id)" x-text="t.label"></option>
                                </template>
                            </select>
                            <p
                                id="admin-exercise-create-creater-therapist-error"
                                class="exercises-page__modal-error"
                                x-show="createFieldErrors.creater_therapist_user_id"
                                x-cloak
                                x-text="createFieldErrors.creater_therapist_user_id"
                            ></p>
                        </div>
                    </div>

                    <div class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Visibility and library</span>
                        <div class="exercises-page__modal-check-row">
                            <label class="exercises-page__modal-check">
                                <input type="checkbox" name="is_active" x-model="createForm.is_active" />
                                <span class="exercises-page__modal-check-text">Active</span>
                                <span class="exercises-page__modal-check-hint">Exercise is available for use when enabled.</span>
                            </label>
                            <label class="exercises-page__modal-check" x-bind:class="{ 'exercises-page__modal-check--disabled': createForm.creater_type === 'therapist' }">
                                <input
                                    type="checkbox"
                                    name="is_default"
                                    x-model="createForm.is_default"
                                    x-bind:disabled="createForm.creater_type === 'therapist'"
                                />
                                <span class="exercises-page__modal-check-text">Default library</span>
                                <span class="exercises-page__modal-check-hint">Treat as built-in / stock library entry. Not available when creater is a therapist.</span>
                            </label>
                        </div>
                    </div>

                    <div class="exercises-page__modal-foot">
                        <button type="button" class="exercises-page__btn-secondary" x-bind:disabled="savingCreate" x-on:click="closeCreateModal()">
                            Cancel
                        </button>
                        <button type="submit" class="exercises-page__modal-submit exercises-page__modal-submit--enabled" x-bind:disabled="savingCreate">
                            <span x-show="!savingCreate">Create exercise</span>
                            <span x-show="savingCreate" x-cloak>Saving…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Edit exercise --}}
        <div
            class="exercises-page__modal-backdrop"
            x-show="showEditModal"
            x-cloak
            x-transition.opacity.duration.200ms
            x-on:click.self="!savingEdit && closeEditModal()"
            role="presentation"
        >
            <div
                class="exercises-page__modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="admin-exercise-edit-title"
                x-on:click.stop
            >
                <div class="exercises-page__modal-loading" x-show="savingEdit" x-cloak aria-live="polite">
                    <span class="exercises-page__modal-loading-spinner" aria-hidden="true"></span>
                    <span>Saving…</span>
                </div>

                <div class="exercises-page__modal-head">
                    <h2 id="admin-exercise-edit-title" class="exercises-page__modal-title">
                        Edit exercise
                        <span class="exercises-page__modal-title-id" x-show="editingExerciseId !== null" x-cloak>
                            <span class="exercises-page__modal-title-id-label">ID</span>
                            <span x-text="editingExerciseId"></span>
                        </span>
                    </h2>
                    <button
                        type="button"
                        class="exercises-page__modal-close"
                        x-bind:disabled="savingEdit"
                        x-on:click="closeEditModal()"
                        aria-label="Close"
                    >
                        ×
                    </button>
                </div>

                <form class="exercises-page__modal-form" x-on:submit.prevent="submitEdit()" novalidate>
                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.name }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-edit-name" class="exercises-page__modal-label">
                                Name <span class="exercises-page__modal-required" aria-hidden="true">*</span>
                            </label>
                            <span class="exercises-page__modal-hint">Required · max <span x-text="LIMITS.nameMax"></span></span>
                        </div>
                        <input
                            id="admin-exercise-edit-name"
                            type="text"
                            class="exercises-page__modal-input"
                            name="edit_name"
                            autocomplete="off"
                            x-model="editForm.name"
                            x-bind:maxlength="LIMITS.nameMax"
                            x-on:input="clearEditFieldError('name')"
                            x-bind:aria-invalid="editFieldErrors.name ? 'true' : 'false'"
                            aria-describedby="admin-exercise-edit-name-error"
                        />
                        <p
                            id="admin-exercise-edit-name-error"
                            class="exercises-page__modal-error"
                            x-show="editFieldErrors.name"
                            x-cloak
                            x-text="editFieldErrors.name"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.desc }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-edit-desc" class="exercises-page__modal-label">Description</label>
                            <span class="exercises-page__modal-hint">
                                Optional · <span x-text="(editForm.desc || '').length"></span>/<span x-text="LIMITS.descMax"></span>
                            </span>
                        </div>
                        <textarea
                            id="admin-exercise-edit-desc"
                            class="exercises-page__modal-textarea"
                            name="edit_desc"
                            rows="3"
                            x-model="editForm.desc"
                            x-bind:maxlength="LIMITS.descMax"
                            x-on:input="clearEditFieldError('desc')"
                            x-bind:aria-invalid="editFieldErrors.desc ? 'true' : 'false'"
                            aria-describedby="admin-exercise-edit-desc-error"
                        ></textarea>
                        <p
                            id="admin-exercise-edit-desc-error"
                            class="exercises-page__modal-error"
                            x-show="editFieldErrors.desc"
                            x-cloak
                            x-text="editFieldErrors.desc"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.instructions }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-edit-instructions" class="exercises-page__modal-label">Instructions</label>
                            <span class="exercises-page__modal-hint">
                                Optional · <span x-text="(editForm.instructions || '').length"></span>/<span x-text="LIMITS.instructionsMax"></span>
                            </span>
                        </div>
                        <textarea
                            id="admin-exercise-edit-instructions"
                            class="exercises-page__modal-textarea"
                            name="edit_instructions"
                            rows="4"
                            x-model="editForm.instructions"
                            x-bind:maxlength="LIMITS.instructionsMax"
                            x-on:input="clearEditFieldError('instructions')"
                            x-bind:aria-invalid="editFieldErrors.instructions ? 'true' : 'false'"
                            aria-describedby="admin-exercise-edit-instructions-error"
                        ></textarea>
                        <p
                            id="admin-exercise-edit-instructions-error"
                            class="exercises-page__modal-error"
                            x-show="editFieldErrors.instructions"
                            x-cloak
                            x-text="editFieldErrors.instructions"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.target_munscle }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-edit-target-munscle" class="exercises-page__modal-label">Target muscle</label>
                            <span class="exercises-page__modal-hint">Optional · choose or Not specified</span>
                        </div>
                        <select
                            id="admin-exercise-edit-target-munscle"
                            class="exercises-page__modal-select"
                            name="edit_target_munscle"
                            x-model="editForm.target_munscle"
                            x-on:change="clearEditFieldError('target_munscle')"
                            x-bind:aria-invalid="editFieldErrors.target_munscle ? 'true' : 'false'"
                            aria-describedby="admin-exercise-edit-target-munscle-error"
                        >
                            <option value="Not specified">Not specified</option>
                            <template x-for="opt in targetMuscles" :key="'edit-muscle-' + opt">
                                <option x-bind:value="opt" x-text="formatTargetMuscleLabel(opt)"></option>
                            </template>
                        </select>
                        <p
                            id="admin-exercise-edit-target-munscle-error"
                            class="exercises-page__modal-error"
                            x-show="editFieldErrors.target_munscle"
                            x-cloak
                            x-text="editFieldErrors.target_munscle"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.body_area }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-edit-body-area" class="exercises-page__modal-label">Body area</label>
                            <span class="exercises-page__modal-hint">Optional · choose or Not specified</span>
                        </div>
                        <select
                            id="admin-exercise-edit-body-area"
                            class="exercises-page__modal-select"
                            name="edit_body_area"
                            x-model="editForm.body_area"
                            x-on:change="clearEditFieldError('body_area')"
                            x-bind:aria-invalid="editFieldErrors.body_area ? 'true' : 'false'"
                            aria-describedby="admin-exercise-edit-body-area-error"
                        >
                            <option value="Not specified">Not specified</option>
                            <template x-for="opt in bodyAreas" :key="'edit-area-' + opt">
                                <option x-bind:value="opt" x-text="formatBodyAreaLabel(opt)"></option>
                            </template>
                        </select>
                        <p
                            id="admin-exercise-edit-body-area-error"
                            class="exercises-page__modal-error"
                            x-show="editFieldErrors.body_area"
                            x-cloak
                            x-text="editFieldErrors.body_area"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.difficulety_klevel }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-edit-difficulety-klevel" class="exercises-page__modal-label">Difficulty level</label>
                            <span class="exercises-page__modal-hint">Optional · choose or Not specified</span>
                        </div>
                        <select
                            id="admin-exercise-edit-difficulety-klevel"
                            class="exercises-page__modal-select"
                            name="edit_difficulety_klevel"
                            x-model="editForm.difficulety_klevel"
                            x-on:change="clearEditFieldError('difficulety_klevel')"
                            x-bind:aria-invalid="editFieldErrors.difficulety_klevel ? 'true' : 'false'"
                            aria-describedby="admin-exercise-edit-difficulety-klevel-error"
                        >
                            <option value="Not specified">Not specified</option>
                            <template x-for="opt in difficulties" :key="'edit-diff-' + opt">
                                <option x-bind:value="opt" x-text="formatDifficultyLabel(opt)"></option>
                            </template>
                        </select>
                        <p
                            id="admin-exercise-edit-difficulety-klevel-error"
                            class="exercises-page__modal-error"
                            x-show="editFieldErrors.difficulety_klevel"
                            x-cloak
                            x-text="editFieldErrors.difficulety_klevel"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.equipment_needed }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-exercise-edit-equipment-needed" class="exercises-page__modal-label">Equipment needed</label>
                            <span class="exercises-page__modal-hint">
                                Optional · <span x-text="(editForm.equipment_needed || '').length"></span>/<span x-text="LIMITS.equipmentMax"></span>
                            </span>
                        </div>
                        <input
                            id="admin-exercise-edit-equipment-needed"
                            type="text"
                            class="exercises-page__modal-input"
                            name="edit_equipment_needed"
                            autocomplete="off"
                            x-model="editForm.equipment_needed"
                            x-bind:maxlength="LIMITS.equipmentMax"
                            x-on:input="clearEditFieldError('equipment_needed')"
                            x-bind:aria-invalid="editFieldErrors.equipment_needed ? 'true' : 'false'"
                            aria-describedby="admin-exercise-edit-equipment-needed-error"
                        />
                        <p
                            id="admin-exercise-edit-equipment-needed-error"
                            class="exercises-page__modal-error"
                            x-show="editFieldErrors.equipment_needed"
                            x-cloak
                            x-text="editFieldErrors.equipment_needed"
                        ></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.creater_therapist_user_id }">
                        <div class="exercises-page__modal-label-row">
                            <span class="exercises-page__modal-label">Creater</span>
                            <span class="exercises-page__modal-hint">Who owns this exercise record</span>
                        </div>
                        <div class="exercises-page__modal-radio-stack" role="radiogroup" aria-label="Creater">
                            <label class="exercises-page__modal-radio">
                                <input type="radio" name="edit_creater_type" value="none" x-model="editForm.creater_type" x-on:change="onEditCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">No creater</span>
                            </label>
                            <label class="exercises-page__modal-radio">
                                <input type="radio" name="edit_creater_type" value="me" x-model="editForm.creater_type" x-on:change="onEditCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">Me</span>
                                <span class="exercises-page__modal-radio-hint">Uses your logged-in user</span>
                            </label>
                            <label class="exercises-page__modal-radio">
                                <input type="radio" name="edit_creater_type" value="therapist" x-model="editForm.creater_type" x-on:change="onEditCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">Therapist</span>
                                <span class="exercises-page__modal-radio-hint">Pick a therapist account</span>
                            </label>
                            <label class="exercises-page__modal-radio" x-show="editForm.creater_other_label">
                                <input type="radio" name="edit_creater_type" value="other" x-model="editForm.creater_type" x-on:change="onEditCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">Keep current link</span>
                                <span class="exercises-page__modal-radio-hint" x-text="editForm.creater_other_label"></span>
                            </label>
                        </div>
                        <div class="exercises-page__modal-field exercises-page__modal-field--nested" x-show="editForm.creater_type === 'therapist'" x-cloak>
                            <label for="admin-exercise-edit-creater-therapist" class="exercises-page__modal-label">Therapist</label>
                            <select
                                id="admin-exercise-edit-creater-therapist"
                                class="exercises-page__modal-select"
                                name="edit_creater_therapist_user_id"
                                x-model="editForm.creater_therapist_user_id"
                                x-on:change="clearEditFieldError('creater_therapist_user_id')"
                                x-bind:aria-invalid="editFieldErrors.creater_therapist_user_id ? 'true' : 'false'"
                                aria-describedby="admin-exercise-edit-creater-therapist-error"
                            >
                                <option value="">Select a therapist…</option>
                                <template x-for="t in createrTherapists" :key="'edit-creater-t-' + t.user_id">
                                    <option x-bind:value="String(t.user_id)" x-text="t.label"></option>
                                </template>
                            </select>
                            <p
                                id="admin-exercise-edit-creater-therapist-error"
                                class="exercises-page__modal-error"
                                x-show="editFieldErrors.creater_therapist_user_id"
                                x-cloak
                                x-text="editFieldErrors.creater_therapist_user_id"
                            ></p>
                        </div>
                    </div>

                    <div class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Visibility and library</span>
                        <div class="exercises-page__modal-check-row">
                            <label class="exercises-page__modal-check">
                                <input type="checkbox" name="edit_is_active" x-model="editForm.is_active" />
                                <span class="exercises-page__modal-check-text">Active</span>
                                <span class="exercises-page__modal-check-hint">Exercise is available for use when enabled.</span>
                            </label>
                            <label class="exercises-page__modal-check" x-bind:class="{ 'exercises-page__modal-check--disabled': editForm.creater_type === 'therapist' }">
                                <input
                                    type="checkbox"
                                    name="edit_is_default"
                                    x-model="editForm.is_default"
                                    x-bind:disabled="editForm.creater_type === 'therapist'"
                                />
                                <span class="exercises-page__modal-check-text">Default library</span>
                                <span class="exercises-page__modal-check-hint">Treat as built-in / stock library entry. Not available when creater is a therapist.</span>
                            </label>
                        </div>
                    </div>

                    <div class="exercises-page__modal-foot">
                        <button type="button" class="exercises-page__btn-secondary" x-bind:disabled="savingEdit" x-on:click="closeEditModal()">
                            Cancel
                        </button>
                        <button type="submit" class="exercises-page__modal-submit exercises-page__modal-submit--enabled" x-bind:disabled="savingEdit">
                            <span x-show="!savingEdit">Save changes</span>
                            <span x-show="savingEdit" x-cloak>Saving…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div
            class="admin-exercises-toast"
            x-show="toastVisible"
            x-cloak
            x-transition.opacity.duration.200ms
            role="status"
            aria-live="polite"
            x-bind:class="toastTone === 'danger' ? 'admin-exercises-toast--danger' : 'admin-exercises-toast--success'"
        >
            <p class="admin-exercises-toast__text" x-text="toastMessage"></p>
        </div>
    </div>

    <script src="{{ asset('js/filament/admin/admin-exercises.js') }}"></script>
</x-filament::page>
