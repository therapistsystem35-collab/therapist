<x-filament::page>
    @include('filament.physio.partials.exercises-js')
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/exercises.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/exercises.css')) }}" rel="stylesheet">
    @endpush

    <div
        class="exercises-page exercises-library-page"
        x-data="Object.assign(
            (typeof window.physioExercisesPage === 'function'
                ? physioExercisesPage({
                    initialRows: @js($this->libraryRows),
                    initialMeta: @js($this->libraryMeta),
                    initialStats: @js($this->libraryStats),
                    libraryJsonUrl: @js(route('physio.api.exercises')),
                    bodyAreaPresets: @js($this->getBodyAreaOptions()),
                    targetMusclePresets: @js($this->getTargetMuscleOptions()),
                    targetMusclesByBodyArea: @js($this->targetMusclesByBodyArea),
                    difficultyLevelPresets: @js($this->getDifficultyLevelOptions()),
                    enableCreateExerciseDraft: true,
                })
                : {
                    exercises: @js($this->libraryRows),
                    loadingList: false,
                    loadingMore: false,
                    serverStats: @js($this->libraryStats),
                    meta: @js($this->libraryMeta),
                    selectedTargetMuscle: '',
                    selectedSort: 'name',
                    targetMusclesByBodyArea: @js($this->targetMusclesByBodyArea),
                    get filteredExercises() { return this.exercises || []; },
                    get visibleFilteredExercises() { return this.filteredExercises; },
                    get hasMoreFilteredExercises() { return !!(this.meta && this.meta.has_more); },
                    get matchedTotal() { return Number(this.meta?.total) || (this.exercises || []).length; },
                    get targetMuscleOptions() { return []; },
                    get activeFilterChips() { return []; },
                    get libraryStats() {
                        return this.serverStats || @js($this->libraryStats);
                    },
                    formatCount(n) {
                        try {
                            return new Intl.NumberFormat().format(Number(n) || 0);
                        } catch (e) {
                            return String(Number(n) || 0);
                        }
                    },
                    formatBodyAreaLabel(v) { return v || ''; },
                    formatTargetMuscleLabel(v) { return v || ''; },
                    formatDifficultyLabel(v) { return v || ''; },
                    filterMatchMeta() {
                        const total = Number(this.libraryStats?.total) || 0;
                        const matching = this.matchedTotal;
                        if (total === 0) return 'No exercises in library';
                        if (matching === total) return 'All exercises match';
                        return matching + ' of ' + total;
                    },
                    openCreateExerciseModal() {},
                    openEditModal() {},
                    loadMore() {},
                    clearFilters() {},
                    removeFilterChip() {},
                    applyTargetMuscleFilter() {},
                    hasActiveFilters() { return false; },
                    hasAdvancedFiltersExceptSource() { return false; },
                    refreshLibraryFromJson() {},
                    selectMode: false,
                    filtersPanelOpen: false,
                    libraryView: 'grid',
                    selectedCount: 0,
                    selectedHasActive() { return false; },
                    selectedHasInactive() { return false; },
                    visibilitySubmitting: false,
                    bulkConfirm: { open: false, isActive: false, loading: false, submitting: false, defaultCount: 0, customCount: 0, total: 0, libraryModeChanged: false },
                    filterScopeDescription: '',
                    isSelected() { return false; },
                    toggleSelected() {},
                    exerciseMeta() { return ''; },
                    difficultyDots() { return 0; },
                    toggleSelectMode() {},
                    selectAllOnScreen() {},
                    clearSelection() {},
                    setSelectedActive() {},
                    toggleExerciseActive() {},
                    activeToggleLabel() { return ''; },
                    activeToggleTitle() { return ''; },
                    openFilterBulkConfirm() {},
                    closeFilterBulkConfirm() {},
                    confirmFilterBulk() {},
                    pluralExercises(n) { return String(n); },
                    init() {},
                }),
            {
                createModalOpen: false,
                createSubmitting: false,
                createExerciseDraftRestored: false,
                createExerciseDraftNote: '',
                createExerciseDraftHadAttachments: false,
                editModalOpen: false,
                editSubmitting: false,
                editExerciseDraftRestored: false,
                editExerciseDraftNote: '',
            }
        )"
        x-on:close-create-exercise-modal.window="createModalOpen = false; typeof createExerciseDraftHandleSaved === 'function' && createExerciseDraftHandleSaved($wire)"
        x-on:close-edit-exercise-library-modal.window="closeEditModalFromServer()"
        x-on:exercise-created.window="refreshLibraryFromJson(false, false, true)"
        x-on:exercise-attachments-changed.window="refreshLibraryFromJson(true, false, true)"
        x-on:exercise-menu-pin="toggleExercisePinFromMenu($event.detail)"
        x-on:exercise-menu-active="toggleExerciseActiveFromMenu($event.detail)"
        x-on:exercise-pin-toggled.window="
            if ($event.detail && $event.detail.exerciseId != null && serverStats) {
                const id = Number($event.detail.exerciseId);
                const pinned = !!$event.detail.isPinned;
                const count = Number($event.detail.pinnedCount);
                const row = exercises.find((e) => Number(e.id) === id);
                if (row) { row.is_pinned = pinned; }
                if (!Number.isNaN(count)) { pinnedCount = count; }
            }
        "
        x-effect="window.theralinkBodyScrollLock?.syncOwner('exercises', (createModalOpen || editModalOpen))"
        x-init="
            document.querySelectorAll('body > .tl-modal-overlay.exercise-create-overlay, body > .tm-overlay.exercise-create-overlay').forEach((el) => el.remove());
            document.querySelectorAll('body > .tl-modal-overlay, body > .tm-overlay').forEach((overlay) => {
                if (overlay.querySelector('#create-physio-exercise-title, #physio-edit-exercise-library-title')) {
                    overlay.remove();
                }
            });
        "
    >
        <div wire:ignore class="exercises-page__library-island">
        <header class="exercises-page__header">
            <div class="exercises-page__header-row">
                <div class="exercises-page__header-copy">
                    <h1 class="exercises-page__title">Exercises</h1>
                    <p class="exercises-page__intro">Manage your exercise library and assign to patients.</p>
                </div>
                <div class="exercises-page__header-actions">
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                        x-on:click="openCreateExerciseModal()"
                    >
                        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">New exercise</span>
                    </button>
                    <div
                        class="exercises-page__menu"
                        x-data="{ menuOpen: false }"
                        x-on:keydown.escape.window="menuOpen = false"
                        x-on:click.outside="menuOpen = false"
                    >
                        <button
                            type="button"
                            class="exercises-page__menu-btn"
                            x-on:click="menuOpen = ! menuOpen"
                            x-bind:aria-expanded="menuOpen.toString()"
                            aria-haspopup="menu"
                            aria-label="Exercise actions"
                        >
                            <x-physio.icon name="dots-vertical" class="pcd-icon pcd-icon--md" aria-hidden="true" />
                        </button>
                        <div
                            class="exercises-page__menu-panel"
                            role="menu"
                            x-show="menuOpen"
                            x-cloak
                        >
                            <a
                                href="{{ \App\Filament\Physio\Pages\Settings::getUrl(panel: 'physio') }}?section=exercises"
                                class="exercises-page__menu-item"
                                role="menuitem"
                                wire:navigate
                                x-on:click="menuOpen = false"
                            >Manage library</a>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        @include('filament.physio.pages.partials.exercises-stats-filters')

        <div class="exercise-cards-container tl-loading-section-anchor tl-loading-section-anchor--min">
            <x-loading.section-overlay
                alpine-show="loadingList"
                variant="spinner"
                message="Loading exercises…"
            />

            <div class="exercise-grid" x-show="!loadingList && filteredExercises.length > 0 && libraryView === 'grid'" x-cloak>
            <template x-for="exercise in visibleFilteredExercises" :key="exercise.id">
                <div
                    class="exercise-card"
                    x-bind:data-exercise-id="exercise.id"
                    x-bind:class="{
                        'exercise-card--default-library': exercise.is_default,
                        'exercise-card--inactive-own': !exercise.is_default && !exercise.is_active,
                        'exercises-page__card--inactive': !exercise.is_active,
                        'exercises-page__card--selected': isSelected(exercise),
                    }"
                >
                    <div class="exercise-card-image" x-bind:class="{ 'exercise-card-image--has-cover': !!exercise.cover_url }">
                        <label
                            class="exercises-page__card-check exercise-card__check"
                            x-show="exercise.can_toggle_active"
                            x-cloak
                        >
                            <input
                                class="exercise-card__check-input"
                                type="checkbox"
                                x-bind:checked="isSelected(exercise)"
                                x-on:change="toggleSelected(exercise)"
                                x-bind:aria-label="'Select ' + exercise.name"
                            />
                            <span class="exercise-card__check-face" aria-hidden="true"></span>
                        </label>
                        <span
                            class="exercise-card__badge"
                            x-bind:class="exercise.is_default ? 'exercise-card__badge--library' : 'exercise-card__badge--mine'"
                            x-text="exercise.is_default ? 'Library' : 'Mine'"
                        ></span>
                        <template x-if="exercise.cover_url">
                            <x-ui.animated-cover
                                wrapper-class="exercise-card-cover-wrap"
                                src-expr="exercise.cover_url"
                                alt-expr="exercise.name"
                            />
                        </template>
                        <span class="exercise-card__play" x-show="!exercise.cover_url" x-cloak aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M9.2 7.4v9.2l8.2-4.6-8.2-4.6z" />
                            </svg>
                        </span>
                    </div>

                    <div class="exercise-card-content">
                        <h2 class="exercise-name" x-text="exercise.name"></h2>
                        <p class="exercise-card__meta" x-show="exercise.target_munscle || exercise.body_area" x-cloak>
                            <button
                                type="button"
                                class="exercise-card__meta-btn"
                                x-show="exercise.target_munscle"
                                x-on:click="applyTargetMuscleFilter(exercise.target_munscle)"
                                x-text="formatTargetMuscleLabel(exercise.target_munscle)"
                            ></button>
                            <span x-show="exercise.target_munscle && exercise.body_area" aria-hidden="true"> · </span>
                            <span x-show="exercise.body_area" x-text="formatBodyAreaLabel(exercise.body_area)"></span>
                        </p>
                        <div class="exercise-card__level" x-show="exercise.difficulety_klevel || !exercise.is_active" x-cloak>
                            <span class="exercise-card__dots" x-show="exercise.difficulety_klevel" aria-hidden="true">
                                <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 1 }"></span>
                                <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 2 }"></span>
                                <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 3 }"></span>
                                <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 4 }"></span>
                                <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 5 }"></span>
                            </span>
                            <span class="exercise-card__level-label" x-show="exercise.difficulety_klevel" x-text="formatDifficultyLabel(exercise.difficulety_klevel)"></span>
                            <span class="exercise-card__inactive" x-show="!exercise.is_active">Inactive</span>
                        </div>
                    </div>

                    <div class="exercise-card__footer">
                        <button
                            type="button"
                            class="exercise-card__action"
                            x-show="exercise.can_edit"
                            x-cloak
                            x-on:click="openEditModal(exercise)"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            class="exercise-card__action"
                            x-show="!exercise.can_edit && exercise.is_default && exercise.can_toggle_active"
                            x-cloak
                            x-bind:disabled="visibilitySubmitting"
                            x-bind:title="activeToggleTitle(exercise)"
                            x-bind:aria-pressed="exercise.is_active ? 'true' : 'false'"
                            x-on:click="toggleExerciseActive(exercise)"
                            x-text="activeToggleLabel(exercise)"
                        ></button>
                        <a
                            class="exercise-card__icon-btn"
                            x-bind:href="`{{ \App\Filament\Physio\Pages\ExerciseDetails::getUrl(panel: 'physio') }}?exercise=${exercise.id}`"
                            x-bind:aria-label="'View ' + exercise.name"
                            title="View"
                        >
                            <x-physio.icon name="eye" class="exercise-card__icon" aria-hidden="true" />
                        </a>
                        <div
                            class="exercise-card__more"
                            x-show="exercise.can_pin || (exercise.can_edit && exercise.can_toggle_active)"
                            x-cloak
                        >
                            <x-laralcn.dropdown-menu align="end" class="exercise-card__menu">
                                <x-slot:trigger>
                                    <button type="button" class="exercise-card__icon-btn" aria-label="Exercise actions">
                                        <svg class="exercise-card__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                            <circle cx="5" cy="12" r="1.6" />
                                            <circle cx="12" cy="12" r="1.6" />
                                            <circle cx="19" cy="12" r="1.6" />
                                        </svg>
                                    </button>
                                </x-slot:trigger>
                                <button
                                    type="button"
                                    role="menuitem"
                                    class="exercise-card__menu-item"
                                    x-show="exercise.can_pin"
                                    x-cloak
                                    x-bind:disabled="pinSubmitting || (!exercise.is_pinned && pinsAtLimit)"
                                    x-bind:title="pinButtonTitle(exercise)"
                                    x-on:click.stop="open = false; $dispatch('exercise-menu-pin', { id: exercise.id })"
                                >
                                    <span x-text="exercise.is_pinned ? 'Unpin' : 'Pin'"></span>
                                </button>
                                <button
                                    type="button"
                                    role="menuitem"
                                    class="exercise-card__menu-item"
                                    x-show="exercise.can_edit && exercise.can_toggle_active"
                                    x-cloak
                                    x-bind:disabled="visibilitySubmitting"
                                    x-bind:title="activeToggleTitle(exercise)"
                                    x-on:click.stop="open = false; $dispatch('exercise-menu-active', { id: exercise.id })"
                                >
                                    <span x-text="activeToggleLabel(exercise)"></span>
                                </button>
                            </x-laralcn.dropdown-menu>
                        </div>
                    </div>
                </div>
            </template>
            </div>

            <div class="exercise-table-wrap" x-show="!loadingList && filteredExercises.length > 0 && libraryView === 'table'" x-cloak>
                <table class="exercise-table">
                    <thead>
                        <tr>
                            <th class="exercise-table__check-col" scope="col"><span class="sr-only">Select</span></th>
                            <th scope="col">Exercise</th>
                            <th scope="col">Target muscle</th>
                            <th scope="col">Difficulty</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <template x-for="exercise in visibleFilteredExercises" :key="'row-' + exercise.id">
                        <tr
                            x-bind:class="{
                                'exercises-page__card--inactive': !exercise.is_active,
                                'exercises-page__card--selected': isSelected(exercise),
                            }"
                        >
                            <td class="exercise-table__check-col">
                                <label class="exercise-table__check exercise-card__check" x-show="exercise.can_toggle_active" x-cloak>
                                    <input
                                        class="exercise-card__check-input"
                                        type="checkbox"
                                        x-bind:checked="isSelected(exercise)"
                                        x-on:change="toggleSelected(exercise)"
                                        x-bind:aria-label="'Select ' + exercise.name"
                                    />
                                    <span class="exercise-card__check-face" aria-hidden="true"></span>
                                </label>
                            </td>
                            <td>
                                <div class="exercise-table__name">
                                    <span class="exercise-table__thumb" x-bind:class="{ 'exercise-card-image--has-cover': !!exercise.cover_url }">
                                        <template x-if="exercise.cover_url">
                                            <x-ui.animated-cover
                                                wrapper-class="exercise-card-cover-wrap"
                                                src-expr="exercise.cover_url"
                                                alt-expr="exercise.name"
                                            />
                                        </template>
                                        <span class="exercise-card__play exercise-table__play" x-show="!exercise.cover_url" x-cloak aria-hidden="true">
                                            <svg viewBox="0 0 24 24">
                                                <path d="M9.2 7.4v9.2l8.2-4.6-8.2-4.6z" />
                                            </svg>
                                        </span>
                                    </span>
                                    <span class="exercise-table__title" x-text="exercise.name"></span>
                                </div>
                            </td>
                            <td>
                                <button
                                    type="button"
                                    class="exercise-card__meta-btn"
                                    x-show="exercise.target_munscle"
                                    x-cloak
                                    x-on:click="applyTargetMuscleFilter(exercise.target_munscle)"
                                    x-text="formatTargetMuscleLabel(exercise.target_munscle)"
                                ></button>
                                <span x-show="!exercise.target_munscle">—</span>
                            </td>
                            <td>
                                <span class="exercise-table__level" x-show="exercise.difficulety_klevel" x-cloak>
                                    <span class="exercise-card__dots" aria-hidden="true">
                                        <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 1 }"></span>
                                        <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 2 }"></span>
                                        <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 3 }"></span>
                                        <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 4 }"></span>
                                        <span class="exercise-card__dot" x-bind:class="{ 'is-on': difficultyDots(exercise) >= 5 }"></span>
                                    </span>
                                    <span x-text="formatDifficultyLabel(exercise.difficulety_klevel)"></span>
                                </span>
                                <span x-show="!exercise.difficulety_klevel">—</span>
                            </td>
                            <td x-text="exercise.is_active ? 'Active' : 'Inactive'"></td>
                            <td>
                                <div class="exercise-card__footer exercise-table__actions">
                                    <button
                                        type="button"
                                        class="exercise-card__action"
                                        x-show="exercise.can_edit"
                                        x-cloak
                                        x-on:click="openEditModal(exercise)"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        class="exercise-card__action"
                                        x-show="!exercise.can_edit && exercise.is_default && exercise.can_toggle_active"
                                        x-cloak
                                        x-bind:disabled="visibilitySubmitting"
                                        x-bind:title="activeToggleTitle(exercise)"
                                        x-bind:aria-pressed="exercise.is_active ? 'true' : 'false'"
                                        x-on:click="toggleExerciseActive(exercise)"
                                        x-text="activeToggleLabel(exercise)"
                                    ></button>
                                    <a
                                        class="exercise-card__icon-btn"
                                        x-bind:href="`{{ \App\Filament\Physio\Pages\ExerciseDetails::getUrl(panel: 'physio') }}?exercise=${exercise.id}`"
                                        x-bind:aria-label="'View ' + exercise.name"
                                        title="View"
                                    >
                                        <x-physio.icon name="eye" class="exercise-card__icon" aria-hidden="true" />
                                    </a>
                                    <div
                                        class="exercise-card__more"
                                        x-show="exercise.can_pin || (exercise.can_edit && exercise.can_toggle_active)"
                                        x-cloak
                                    >
                                        <x-laralcn.dropdown-menu align="end" class="exercise-card__menu">
                                            <x-slot:trigger>
                                                <button type="button" class="exercise-card__icon-btn" aria-label="Exercise actions">
                                                    <svg class="exercise-card__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                        <circle cx="5" cy="12" r="1.6" />
                                                        <circle cx="12" cy="12" r="1.6" />
                                                        <circle cx="19" cy="12" r="1.6" />
                                                    </svg>
                                                </button>
                                            </x-slot:trigger>
                                            <button
                                                type="button"
                                                role="menuitem"
                                                class="exercise-card__menu-item"
                                                x-show="exercise.can_pin"
                                                x-cloak
                                                x-bind:disabled="pinSubmitting || (!exercise.is_pinned && pinsAtLimit)"
                                                x-bind:title="pinButtonTitle(exercise)"
                                                x-on:click.stop="open = false; $dispatch('exercise-menu-pin', { id: exercise.id })"
                                            >
                                                <span x-text="exercise.is_pinned ? 'Unpin' : 'Pin'"></span>
                                            </button>
                                            <button
                                                type="button"
                                                role="menuitem"
                                                class="exercise-card__menu-item"
                                                x-show="exercise.can_edit && exercise.can_toggle_active"
                                                x-cloak
                                                x-bind:disabled="visibilitySubmitting"
                                                x-bind:title="activeToggleTitle(exercise)"
                                                x-on:click.stop="open = false; $dispatch('exercise-menu-active', { id: exercise.id })"
                                            >
                                                <span x-text="activeToggleLabel(exercise)"></span>
                                            </button>
                                        </x-laralcn.dropdown-menu>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>

            <div
                x-ref="exerciseScrollSentinel"
                class="exercise-load-more__sentinel"
                x-show="!loadingList && hasMoreFilteredExercises"
                x-cloak
                aria-hidden="true"
            ></div>

            <div class="exercise-load-more exercise-load-more--loading" x-show="loadingMore" x-cloak>
                <span class="exercise-load-more__spinner" aria-hidden="true"></span>
                <span class="sr-only">Loading more exercises</span>
            </div>

            <div class="exercise-load-more" x-show="!loadingList && hasMoreFilteredExercises" x-cloak>
                <button
                    type="button"
                    class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                    x-bind:disabled="loadingMore"
                    x-on:click="loadMore()"
                >
                    <span class="pcd-btn__label" x-text="loadingMore ? 'Loading…' : 'Load more'"></span>
                </button>
            </div>

            <x-ui.empty-state
                title="No exercises found"
                description="Try changing your search or filters to see more exercises."
                icon="queue-list"
                x-show="!loadingList && filteredExercises.length === 0 && libraryStats.total > 0"
                x-cloak
            >
                <x-slot:actions>
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                        x-show="hasActiveFilters()"
                        x-on:click="clearFilters()"
                        x-cloak
                    >
                        <span class="pcd-btn__label">Reset filters</span>
                    </button>
                </x-slot:actions>
            </x-ui.empty-state>
            <x-ui.empty-state
                title="No exercises found"
                description="Create your first exercise using the New Exercise button."
                icon="queue-list"
                x-show="!loadingList && filteredExercises.length === 0 && libraryStats.total === 0"
                x-cloak
            />
        </div>
            @include('filament.physio.pages.partials.exercises-bulk-confirm')

            <div class="exercises-selection-actions" x-show="selectedCount > 0" x-cloak role="toolbar" aria-label="Selected exercises">
                <button
                    type="button"
                    class="exercises-selection-actions__btn"
                    x-show="selectedHasInactive()"
                    x-cloak
                    x-bind:disabled="visibilitySubmitting"
                    title="Activate selected"
                    aria-label="Activate selected"
                    x-on:click="setSelectedActive(true)"
                >
                    <x-physio.icon name="check" class="exercises-selection-actions__icon" aria-hidden="true" />
                    <span>Activate</span>
                </button>
                <button
                    type="button"
                    class="exercises-selection-actions__btn exercises-selection-actions__btn--off"
                    x-show="selectedHasActive()"
                    x-cloak
                    x-bind:disabled="visibilitySubmitting"
                    title="Deactivate selected"
                    aria-label="Deactivate selected"
                    x-on:click="setSelectedActive(false)"
                >
                    <x-physio.icon name="x-mark" class="exercises-selection-actions__icon" aria-hidden="true" />
                    <span>Deactivate</span>
                </button>
            </div>
        </div>{{-- /wire:ignore library island --}}

        <div wire:ignore>
            @include('filament.physio.pages.partials.create-exercise-modal')
        </div>

        {{-- Not wire:ignore: the edit form renders the stored legacy select options server-side. --}}
        @include('filament.physio.pages.partials.exercise-form-modal')
    </div>
</x-filament::page>
