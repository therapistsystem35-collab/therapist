<x-filament::page>
    @include('filament.physio.partials.exercises-js')
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/exercises.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/exercises.css')) }}" rel="stylesheet">
    @endpush

    <div
        class="exercises-page"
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
                    refreshLibraryFromJson() {},
                    selectMode: false,
                    selectedCount: 0,
                    visibilitySubmitting: false,
                    bulkConfirm: { open: false, isActive: false, loading: false, submitting: false, defaultCount: 0, customCount: 0, total: 0, libraryModeChanged: false },
                    filterScopeDescription: '',
                    isSelected() { return false; },
                    toggleSelected() {},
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
                    init() {
                        console.warn('[TheraLink] physioExercisesPage missing on boot — hard refresh if the library looks empty.');
                    },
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
                <button
                    type="button"
                    class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                    x-on:click="openCreateExerciseModal()"
                >
                    <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                    <span class="pcd-btn__label">New exercise</span>
                </button>
            </div>
        </header>

        @include('filament.physio.pages.partials.exercises-stats-filters')

        <div class="exercise-cards-container tl-loading-section-anchor tl-loading-section-anchor--min">
            <x-loading.section-overlay
                alpine-show="loadingList"
                variant="spinner"
                message="Loading exercises…"
            />

            <div class="exercise-grid" x-show="!loadingList && filteredExercises.length > 0" x-cloak>
            <template x-for="exercise in visibleFilteredExercises" :key="exercise.id">
                <div
                    class="exercise-card"
                    x-bind:data-exercise-id="exercise.id"
                    x-bind:class="{
                        'exercise-card--default-library': exercise.is_default,
                        'exercise-card--inactive-own': !exercise.is_default && !exercise.is_active,
                        'exercises-page__card--inactive': !exercise.is_active,
                        'exercises-page__card--selected': selectMode && isSelected(exercise),
                    }"
                >
                    <div class="exercise-card-image" x-bind:class="{ 'exercise-card-image--has-cover': !!exercise.cover_url }">
                        <label
                            class="exercises-page__card-check"
                            x-show="selectMode && exercise.can_toggle_active"
                            x-cloak
                        >
                            <input
                                type="checkbox"
                                x-bind:checked="isSelected(exercise)"
                                x-on:change="toggleSelected(exercise)"
                                x-bind:aria-label="'Select ' + exercise.name"
                            />
                        </label>
                        <span class="exercise-card-watermark exercise-card-watermark--inactive" x-show="!exercise.is_active" x-cloak>Inactive</span>
                        <template x-if="exercise.cover_url">
                            <x-ui.animated-cover
                                wrapper-class="exercise-card-cover-wrap"
                                src-expr="exercise.cover_url"
                                alt-expr="exercise.name"
                            />
                        </template>
                        <template x-if="!exercise.cover_url">
                            <div class="exercise-card-image-placeholder" aria-hidden="true">
                                <div class="exercise-card-image-icon">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M12 2a2.5 2.5 0 1 1 0 5a2.5 2.5 0 0 1 0-5Zm-4 18v-5.5l-2 1.5l-1.2-1.6l4.4-3.3A2 2 0 0 1 10.4 10h3.2a2 2 0 0 1 1.2.4l4.4 3.3l-1.2 1.6l-2-1.5V20h-2v-5h-4v5H8Z" />
                                    </svg>
                                </div>
                                <span>Exercise Demo</span>
                            </div>
                        </template>
                    </div>

                    <div class="exercise-card-content">
                        <div class="exercise-card-top">
                            <h2 class="exercise-name" x-text="exercise.name"></h2>
                            <button
                                type="button"
                                class="exercise-card-pin-btn"
                                x-show="exercise.can_pin"
                                x-cloak
                                x-bind:class="{ 'exercise-card-pin-btn--active': exercise.is_pinned }"
                                x-bind:disabled="pinSubmitting || (!exercise.is_pinned && pinsAtLimit)"
                                x-bind:title="pinButtonTitle(exercise)"
                                x-bind:aria-label="exercise.is_pinned ? 'Unpin exercise' : 'Pin exercise'"
                                x-bind:aria-pressed="exercise.is_pinned ? 'true' : 'false'"
                                x-on:click.stop="toggleExercisePin(exercise)"
                            >
                                <template x-if="exercise.is_pinned">
                                    <span class="exercise-card-pin-btn__icon-wrap">
                                        <x-physio.push-pin class="exercise-card-pin-btn__icon" />
                                    </span>
                                </template>
                                <template x-if="!exercise.is_pinned">
                                    <span class="exercise-card-pin-btn__icon-wrap">
                                        <x-physio.push-pin class="exercise-card-pin-btn__icon exercise-card-pin-btn__icon--outline" />
                                    </span>
                                </template>
                            </button>
                        </div>

                        <div class="exercise-tags">
                            <span class="exercise-tag exercise-tag--inactive" x-show="!exercise.is_active" x-cloak>Inactive</span>
                            <button type="button" class="exercise-tag subtle-tag exercise-tag--button" x-show="exercise.target_munscle" x-on:click="applyTargetMuscleFilter(exercise.target_munscle)" x-text="formatTargetMuscleLabel(exercise.target_munscle)"></button>
                            <span class="exercise-tag subtle-tag" x-show="exercise.difficulety_klevel" x-text="formatDifficultyLabel(exercise.difficulety_klevel)"></span>
                        </div>
                    </div>

                    <div class="exercise-card-actions">
                        <button
                            type="button"
                            x-show="exercise.can_edit"
                            x-cloak
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                            title="Edit exercise"
                            x-on:click="openEditModal(exercise)"
                        >
                            <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Edit</span>
                        </button>
                        <button
                            type="button"
                            x-show="exercise.is_default && exercise.can_toggle_active"
                            x-cloak
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact exercises-page__active-toggle"
                            x-bind:class="{ 'exercises-page__active-toggle--activate': !exercise.is_active }"
                            x-bind:title="activeToggleTitle(exercise)"
                            x-bind:aria-pressed="exercise.is_active ? 'true' : 'false'"
                            x-bind:disabled="visibilitySubmitting"
                            x-on:click="toggleExerciseActive(exercise)"
                        >
                            <span class="pcd-btn__label" x-text="activeToggleLabel(exercise)"></span>
                        </button>
                        <a
                            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                            x-bind:class="{ 'exercise-card-actions__full': !exercise.can_edit && !exercise.is_default }"
                            x-bind:href="`{{ \App\Filament\Physio\Pages\ExerciseDetails::getUrl(panel: 'physio') }}?exercise=${exercise.id}`"
                        >
                            <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">View</span>
                        </a>
                    </div>
                </div>
            </template>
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
        </div>{{-- /wire:ignore library island --}}

        <div wire:ignore>
            @include('filament.physio.pages.partials.create-exercise-modal')
        </div>

        {{-- Not wire:ignore: the edit form renders the stored legacy select options server-side. --}}
        @include('filament.physio.pages.partials.exercise-form-modal')
    </div>
</x-filament::page>
