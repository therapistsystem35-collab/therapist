@php
    $adminExercisesAlpinePayload = [
        'exercises' => $exerciseCardRows,
        'filterOptions' => $adminExerciseFilterOptions,
        'stats' => $adminExerciseStats,
        'meta' => $libraryMeta,
        'libraryJsonUrl' => route('admin.api.exercises'),
        'exerciseDetailUrlSample' => \App\Filament\Admin\Pages\ExerciseDetails::getUrl(['exercise_id' => 1], panel: 'admin'),
        'currentUserId' => auth()->id() !== null ? (int) auth()->id() : null,
        'therapistUserIds' => array_map(
            static fn (array $therapist): int => (int) ($therapist['user_id'] ?? 0),
            $adminExerciseCreaterTherapists,
        ),
    ];
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/exercises.css') }}?v={{ @filemtime(public_path('css/filament/Admin/Pages/exercises.css')) }}" rel="stylesheet">
    @endpush
    <div
        class="exercises-page"
        x-data="adminExercisesPage(@js($adminExercisesAlpinePayload))"
        x-on:close-add-admin-exercise-modal.window="closeCreateModalFromServer()"
        x-on:close-edit-admin-exercise-modal.window="closeEditModalFromServer()"
        x-on:admin-exercises-library-updated.window="applyLibraryUpdate($event.detail)"
        x-effect="document.body.style.overflow = (createModalOpen || editModalOpen) ? 'hidden' : ''"
    >
            <x-ui.admin-page-header
                title="Exercises"
                subtitle="Platform-wide exercise library. Filters and load-more fetch pages from the server."
            >
                <x-slot:actions>
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                        x-on:click="createModalOpen = true; $wire.resetCreateForm()"
                    >
                        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">Add exercise</span>
                    </button>
                </x-slot:actions>
            </x-ui.admin-page-header>

            <div wire:ignore class="exercises-page__library-island">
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
                    <p class="exercises-page__stat-meta">At least one image attachment</p>
                </article>
                <article class="exercises-page__stat-card">
                    <p class="exercises-page__stat-label">Without images</p>
                    <p class="exercises-page__stat-value" x-text="formatCount(stats.without_images)"></p>
                    <p class="exercises-page__stat-meta">No cover image yet</p>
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
                        x-model="search"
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
                        <span class="exercises-page__filter-label exercises-page__filter-label--spacer" aria-hidden="true">&nbsp;</span>
                        <button type="button" class="pcd-btn pcd-btn--secondary pcd-btn--section-edit" x-on:click="clearFilters()">
                            <span class="pcd-btn__label">Clear filters</span>
                        </button>
                    </div>
                </div>

                <p class="exercises-page__filter-summary" x-cloak>
                    Showing
                    <strong x-text="visibleFilteredExercises.length"></strong>
                    displayed ·
                    <strong x-text="formatCount(matchedTotal)"></strong>
                    match filters ·
                    <strong x-text="formatCount(stats.total)"></strong>
                    total in library
                </p>
            </div>

            {{-- Alpine owns the card list. --}}
            <div class="exercises-page__cards-wrap" x-show="filteredExercises.length > 0" x-cloak>
                <ul class="exercises-page__card-grid">
                    <template x-for="ex in visibleFilteredExercises" :key="'exercise-' + ex.id">
                        <li class="exercises-page__card">
                            <div
                                class="exercises-page__card-cover"
                                x-bind:class="{ 'exercises-page__card-cover--has-image': !!ex.cover_url }"
                            >
                                <template x-if="ex.cover_url">
                                    <x-ui.animated-cover
                                        wrapper-class="exercises-page__card-cover-wrap"
                                        src-expr="ex.cover_url"
                                        alt-expr="ex.name"
                                    />
                                </template>
                                <template x-if="!ex.cover_url">
                                    <div class="exercises-page__card-cover-placeholder" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M12 2a2.5 2.5 0 1 1 0 5a2.5 2.5 0 0 1 0-5Zm-4 18v-5.5l-2 1.5l-1.2-1.6l4.4-3.3A2 2 0 0 1 10.4 10h3.2a2 2 0 0 1 1.2.4l4.4 3.3l-1.2 1.6l-2-1.5V20h-2v-5h-4v5H8Z" />
                                        </svg>
                                        <span>No cover</span>
                                    </div>
                                </template>
                            </div>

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
                                    class="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact"
                                    :href="exerciseDetailHref(ex.id)"
                                >
                                    <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                    <span class="pcd-btn__label">View</span>
                                </a>
                                <button
                                    type="button"
                                    class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact"
                                    x-bind:disabled="editingCardId === ex.id"
                                    x-bind:aria-busy="editingCardId === ex.id ? 'true' : 'false'"
                                    x-on:click="
                                        if (typeof adminExerciseEditDebugEnabled === 'function' && adminExerciseEditDebugEnabled()) {
                                            adminExerciseEditLog('1', 'card Edit button clicked', null, { exerciseId: ex.id, name: ex.name, t: performance.now() });
                                        }
                                        openEditExerciseModal(ex);
                                    "
                                >
                                    <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" x-show="editingCardId !== ex.id" aria-hidden="true" />
                                    <span class="pcd-btn__label" x-show="editingCardId !== ex.id">Edit</span>
                                    <span class="pcd-btn__label" x-show="editingCardId === ex.id" x-cloak>Loading…</span>
                                </button>
                            </div>
                        </li>
                    </template>
                </ul>

                <div class="exercises-page__load-more" x-show="hasMoreFilteredCards" x-cloak>
                    <button
                        type="button"
                        class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                        x-bind:disabled="libraryLoading"
                        x-on:click="loadMoreCards()"
                    >
                        <span class="pcd-btn__label" x-text="libraryLoading ? 'Loading…' : 'Load more'"></span>
                    </button>
                </div>
            </div>

            <x-ui.empty-state
                title="No exercises match"
                description="Try clearing filters or changing your search."
                icon="queue-list"
                x-show="!libraryLoading && filteredExercises.length === 0 && stats.total > 0"
                x-cloak
            >
                <x-slot:actions>
                    <button type="button" class="pcd-btn pcd-btn--secondary pcd-btn--section-edit" x-on:click="clearFilters()" x-show="hasActiveClientFilters()">
                        <span class="pcd-btn__label">Reset filters</span>
                    </button>
                </x-slot:actions>
            </x-ui.empty-state>
            <x-ui.empty-state
                title="No exercises yet"
                description="There are no exercises in the database yet."
                icon="queue-list"
                x-show="!libraryLoading && filteredExercises.length === 0 && stats.total === 0"
                x-cloak
            />
            </div>{{-- /wire:ignore library island --}}

        @include('filament.admin.pages.partials.add-admin-exercise-modal')
        <div wire:ignore>
            @include('filament.admin.pages.partials.edit-admin-exercise-modal')
        </div>
    </div>
</x-filament::page>
