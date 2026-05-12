@php
    $adminExercisesAlpinePayload = [
        'exercises' => $exerciseCardRows,
        'filterOptions' => $adminExerciseFilterOptions,
        'stats' => $adminExerciseStats,
        'exerciseDetailUrlSample' => \App\Filament\Admin\Pages\ExerciseDetails::getUrl(['exercise_id' => 1], panel: 'admin'),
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
                                <option x-bind:value="area" x-text="area"></option>
                            </template>
                        </select>
                    </label>

                    <label class="exercises-page__filter-field">
                        <span class="exercises-page__filter-label">Difficulty</span>
                        <select class="exercises-page__filter-select" x-model="difficulty">
                            <option value="">All levels</option>
                            <template x-for="d in difficulties" :key="d">
                                <option x-bind:value="d" x-text="d"></option>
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
                                <li class="exercises-page__tag" x-show="ex.body_area" x-text="ex.body_area"></li>
                                <li class="exercises-page__tag exercises-page__tag--accent" x-show="ex.difficulety_klevel" x-text="ex.difficulety_klevel"></li>
                                <li class="exercises-page__tag exercises-page__tag--subtle" x-show="ex.target_munscle" x-text="ex.target_munscle"></li>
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

                <form class="exercises-page__modal-form" x-on:submit.prevent="submitCreate()">
                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Name <span class="exercises-page__modal-required">*</span></span>
                        <input type="text" class="exercises-page__modal-input" name="name" autocomplete="off" x-model="createForm.name" />
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Description</span>
                        <textarea class="exercises-page__modal-textarea" name="desc" rows="3" x-model="createForm.desc"></textarea>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Instructions</span>
                        <textarea class="exercises-page__modal-textarea" name="instructions" rows="4" x-model="createForm.instructions"></textarea>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Target muscle</span>
                        <select class="exercises-page__modal-select" name="target_munscle" x-model="createForm.target_munscle">
                            <option value="">Select target muscle</option>
                            <template x-for="opt in targetMuscles" :key="'create-muscle-' + opt">
                                <option x-bind:value="opt" x-text="opt"></option>
                            </template>
                        </select>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Body area</span>
                        <select class="exercises-page__modal-select" name="body_area" x-model="createForm.body_area">
                            <option value="">Select body area</option>
                            <template x-for="opt in bodyAreas" :key="'create-area-' + opt">
                                <option x-bind:value="opt" x-text="opt"></option>
                            </template>
                        </select>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Difficulty level</span>
                        <select class="exercises-page__modal-select" name="difficulety_klevel" x-model="createForm.difficulety_klevel">
                            <option value="">Select difficulty</option>
                            <template x-for="opt in difficulties" :key="'create-diff-' + opt">
                                <option x-bind:value="opt" x-text="opt"></option>
                            </template>
                        </select>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Equipment needed</span>
                        <input type="text" class="exercises-page__modal-input" name="equipment_needed" autocomplete="off" x-model="createForm.equipment_needed" />
                    </label>

                    <div class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Visibility and library</span>
                        <div class="exercises-page__modal-check-row">
                            <label class="exercises-page__modal-check">
                                <input type="checkbox" name="is_active" x-model="createForm.is_active" />
                                <span class="exercises-page__modal-check-text">Active</span>
                                <span class="exercises-page__modal-check-hint">Exercise is available for use when enabled.</span>
                            </label>
                            <label class="exercises-page__modal-check">
                                <input type="checkbox" name="is_default" x-model="createForm.is_default" />
                                <span class="exercises-page__modal-check-text">Default library</span>
                                <span class="exercises-page__modal-check-hint">Treat as built-in / stock library entry.</span>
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

                <form class="exercises-page__modal-form" x-on:submit.prevent="submitEdit()">
                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Name <span class="exercises-page__modal-required">*</span></span>
                        <input type="text" class="exercises-page__modal-input" name="edit_name" autocomplete="off" x-model="editForm.name" />
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Description</span>
                        <textarea class="exercises-page__modal-textarea" name="edit_desc" rows="3" x-model="editForm.desc"></textarea>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Instructions</span>
                        <textarea class="exercises-page__modal-textarea" name="edit_instructions" rows="4" x-model="editForm.instructions"></textarea>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Target muscle</span>
                        <select class="exercises-page__modal-select" name="edit_target_munscle" x-model="editForm.target_munscle">
                            <option value="">Select target muscle</option>
                            <template x-for="opt in targetMuscles" :key="'edit-muscle-' + opt">
                                <option x-bind:value="opt" x-text="opt"></option>
                            </template>
                        </select>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Body area</span>
                        <select class="exercises-page__modal-select" name="edit_body_area" x-model="editForm.body_area">
                            <option value="">Select body area</option>
                            <template x-for="opt in bodyAreas" :key="'edit-area-' + opt">
                                <option x-bind:value="opt" x-text="opt"></option>
                            </template>
                        </select>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Difficulty level</span>
                        <select class="exercises-page__modal-select" name="edit_difficulety_klevel" x-model="editForm.difficulety_klevel">
                            <option value="">Select difficulty</option>
                            <template x-for="opt in difficulties" :key="'edit-diff-' + opt">
                                <option x-bind:value="opt" x-text="opt"></option>
                            </template>
                        </select>
                    </label>

                    <label class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Equipment needed</span>
                        <input type="text" class="exercises-page__modal-input" name="edit_equipment_needed" autocomplete="off" x-model="editForm.equipment_needed" />
                    </label>

                    <div class="exercises-page__modal-field">
                        <span class="exercises-page__modal-label">Visibility and library</span>
                        <div class="exercises-page__modal-check-row">
                            <label class="exercises-page__modal-check">
                                <input type="checkbox" name="edit_is_active" x-model="editForm.is_active" />
                                <span class="exercises-page__modal-check-text">Active</span>
                                <span class="exercises-page__modal-check-hint">Exercise is available for use when enabled.</span>
                            </label>
                            <label class="exercises-page__modal-check">
                                <input type="checkbox" name="edit_is_default" x-model="editForm.is_default" />
                                <span class="exercises-page__modal-check-text">Default library</span>
                                <span class="exercises-page__modal-check-hint">Treat as built-in / stock library entry.</span>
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
