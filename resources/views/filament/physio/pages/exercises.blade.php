<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Pages/exercises.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    <div
        class="exercises-page"
        x-data="Object.assign(physioExercisesPage({
                initialRows: @js($this->libraryRows),
                libraryJsonUrl: @js(route('physio.api.exercises')),
                bodyAreaPresets: @js($this->getBodyAreaOptions()),
                targetMusclePresets: @js($this->getTargetMuscleOptions()),
                difficultyLevelPresets: @js($this->getDifficultyLevelOptions()),
            }), {
                createModalOpen: false,
                createSubmitting: false,
                editModalOpen: false,
                editSubmitting: false,
            })"
        x-on:close-create-exercise-modal.window="createModalOpen = false"
        x-on:close-edit-exercise-library-modal.window="closeEditModalFromServer()"
        x-on:exercise-created.window="if ($event.detail && $event.detail.exercise) { upsertExerciseRow($event.detail.exercise); }"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen || showDeleteModal) ? 'hidden' : ''"
    >
        <header class="exercises-page__header">
            <div class="exercises-page__header-row">
                <div class="exercises-page__header-copy">
                    <h1 class="exercises-page__title">Exercises</h1>
                    <p class="exercises-page__intro">Manage your exercise library and assign to patients.</p>
                </div>
                <button type="button" class="new-exercise-btn exercises-page__btn-add" x-on:click="createModalOpen = true; $wire.resetCreateForm()">
                    + New Exercise
                </button>
            </div>
        </header>

        @include('filament.physio.pages.partials.exercises-stats-filters')

        <div class="tl-loading-section-anchor tl-loading-section-anchor--min">
            <x-loading.section-overlay
                alpine-show="loadingList"
                variant="spinner"
                message="Loading exercises…"
            />

            <div class="exercise-cards-container" x-show="!loadingList && filteredExercises.length > 0" x-cloak>
            <div class="exercise-grid">
            <template x-for="exercise in visibleFilteredExercises" :key="exercise.id">
                <div
                    class="exercise-card"
                    x-bind:class="{
                        'exercise-card--default-library': exercise.is_default,
                        'exercise-card--inactive-own': !exercise.is_default && !exercise.is_active,
                    }"
                >
                    <div class="exercise-card-image">
                        <span class="exercise-card-watermark" x-show="exercise.is_default" x-cloak>Default</span>
                        <span class="exercise-card-watermark exercise-card-watermark--inactive" x-show="!exercise.is_default && !exercise.is_active" x-cloak>Inactive</span>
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
                            <span class="exercise-tag exercise-tag--default-library" x-show="exercise.is_default" x-cloak>Default library</span>
                            <span class="exercise-tag exercise-tag--inactive" x-show="!exercise.is_default && !exercise.is_active" x-cloak>Inactive</span>
                            <span class="exercise-tag" x-show="exercise.body_area" x-text="formatBodyAreaLabel(exercise.body_area)"></span>
                            <span class="exercise-tag difficulty-tag" x-show="exercise.difficulety_klevel" x-text="formatDifficultyLabel(exercise.difficulety_klevel)"></span>
                            <span class="exercise-tag subtle-tag" x-show="exercise.target_munscle" x-text="formatTargetMuscleLabel(exercise.target_munscle)"></span>
                        </div>
                    </div>

                    <div class="exercise-card-actions">
                        <a
                            class="exercise-card-btn exercise-card-btn--view"
                            x-bind:href="`{{ \App\Filament\Physio\Pages\ExerciseDetails::getUrl(panel: 'physio') }}?exercise=${exercise.id}`"
                        >
                            View
                        </a>
                        <button
                            type="button"
                            class="exercise-card-btn exercise-card-btn--edit"
                            x-bind:disabled="!exercise.can_edit"
                            x-bind:title="exercise.can_edit ? 'Edit exercise' : 'Default library exercises cannot be edited'"
                            x-bind:class="{ 'exercise-card-btn--edit-disabled': !exercise.can_edit }"
                            x-on:click="openEditModal(exercise)"
                        >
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
        </div>

        <div class="toast" x-show="toastVisible" x-transition.opacity.duration.200ms x-cloak>
            <span x-text="toastMessage"></span>
        </div>

        @include('filament.physio.pages.partials.create-exercise-modal')
        <div wire:ignore>
            @include('filament.physio.pages.partials.exercise-form-modal')
        </div>
    </div>
    <script src="{{ asset('js/filament/filament/exercises.js') }}"></script>
</x-filament::page>
