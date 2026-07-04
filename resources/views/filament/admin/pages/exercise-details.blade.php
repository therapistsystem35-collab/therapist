@php
    use App\Domains\Exercises\Support\ExerciseBodyAreas;
    use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
    use App\Domains\Exercises\Support\ExerciseTargetMuscles;

    $adminExerciseDetailsAlpinePayload = [
        'exercise' => $this->exercise,
        'exerciseId' => $this->exerciseId,
        'filterOptions' => $this->adminExerciseFilterOptions,
        'exercisesIndexUrl' => \App\Filament\Admin\Pages\Exercises::getUrl(panel: 'admin'),
    ];

    /** @var array<string, mixed> $e */
    $e = $this->exercise;
    $dash = '—';

    $val = static function (mixed $v) use ($dash): string {
        if ($v === null) {
            return $dash;
        }
        $s = trim((string) $v);

        return $s !== '' ? $s : $dash;
    };

    $formatDate = static function (mixed $v) use ($dash): string {
        if ($v === null || $v === '') {
            return $dash;
        }
        try {
            return \Illuminate\Support\Carbon::parse((string) $v)->format('M j, Y · H:i');
        } catch (\Throwable) {
            return $dash;
        }
    };

    $isActive = (bool) ($e['is_active'] ?? false);
    $isDefault = (bool) ($e['is_default'] ?? false);
    $imagesCount = (int) ($e['images_count'] ?? 0);
    $canDelete = (bool) ($e['can_delete'] ?? false);
    $deleteDisabledTitle = 'Cannot delete: this exercise is used in one or more workout sessions';
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Admin/Pages/admin-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/exercises.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Admin/Pages/admin-exercise-details.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    <div
        class="admin-exercise-details"
        x-data="adminExerciseDetailsPage(@js($adminExerciseDetailsAlpinePayload))"
        x-on:close-edit-exercise-details-modal.window="closeEditModal()"
        x-on:close-delete-exercise-details-modal.window="deleteModalOpen = false"
        x-on:admin-exercise-details-updated.window="if ($event.detail.exercise) { exercise = $event.detail.exercise }"
        x-effect="document.body.style.overflow = (editModalOpen || deleteModalOpen) ? 'hidden' : ''"
    >
            <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

            <header class="admin-exercise-details__header">
                <div class="admin-exercise-details__header-main">
                    <p class="admin-exercise-details__eyebrow">Exercise</p>
                    <h2 class="admin-exercise-details__title" x-text="valueOrDash(exercise.name)">{{ $val($e['name'] ?? $this->exerciseName) }}</h2>
                </div>
                <div class="admin-exercise-details__header-side">
                    <div class="admin-exercise-details__header-badges">
                        <span
                            class="admin-exercise-details__badge {{ $isActive ? 'admin-exercise-details__badge--success' : 'admin-exercise-details__badge--muted' }}"
                            x-bind:class="exercise.is_active ? 'admin-exercise-details__badge--success' : 'admin-exercise-details__badge--muted'"
                            x-text="exercise.is_active ? 'Active' : 'Inactive'"
                        >{{ $isActive ? 'Active' : 'Inactive' }}</span>
                        <span
                            class="admin-exercise-details__badge {{ $isDefault ? 'admin-exercise-details__badge--neutral' : 'admin-exercise-details__badge--outline' }}"
                            x-bind:class="exercise.is_default ? 'admin-exercise-details__badge--neutral' : 'admin-exercise-details__badge--outline'"
                            x-text="exercise.is_default ? 'Default library' : 'Custom'"
                        >{{ $isDefault ? 'Default library' : 'Custom' }}</span>
                    </div>
                    <div class="admin-exercise-details__header-actions">
                        <button
                            type="button"
                            class="admin-exercise-details__action-btn admin-exercise-details__action-btn--edit"
                            x-on:click="editModalOpen = true"
                        >
                            <svg class="admin-exercise-details__action-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                            </svg>
                            <span>Edit</span>
                        </button>
                        <button
                            type="button"
                            class="admin-exercise-details__action-btn admin-exercise-details__action-btn--delete {{ $canDelete ? 'admin-exercise-details__action-btn--delete-enabled' : '' }}"
                            @disabled(! $canDelete)
                            @if (! $canDelete) title="{{ $deleteDisabledTitle }}" @endif
                            x-bind:class="{ 'admin-exercise-details__action-btn--delete-enabled': exercise.can_delete }"
                            x-bind:disabled="!exercise.can_delete"
                            x-bind:aria-disabled="exercise.can_delete ? 'false' : 'true'"
                            x-bind:title="exercise.can_delete ? 'Delete this exercise' : @js($deleteDisabledTitle)"
                            x-on:click="exercise.can_delete && (deleteModalOpen = true)"
                        >
                            <svg class="admin-exercise-details__action-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                            </svg>
                            <span>Delete</span>
                        </button>
                    </div>
                </div>
            </header>

            <div class="admin-exercise-details__grid">
                <section class="admin-exercise-details__card">
                    <h3 class="admin-exercise-details__card-title">Classification</h3>
                    <dl class="admin-exercise-details__dl">
                        <div class="admin-exercise-details__row">
                            <dt>Body area</dt>
                            <dd x-text="valueOrDash(formatBodyAreaLabel(exercise.body_area))">{{ $val(isset($e['body_area']) && is_string($e['body_area']) ? ExerciseBodyAreas::label($e['body_area']) : null) }}</dd>
                        </div>
                        <div class="admin-exercise-details__row">
                            <dt>Difficulty</dt>
                            <dd x-text="valueOrDash(formatDifficultyLabel(exercise.difficulety_klevel))">{{ $val(isset($e['difficulety_klevel']) && is_string($e['difficulety_klevel']) ? ExerciseDifficultyLevels::label($e['difficulety_klevel']) : null) }}</dd>
                        </div>
                        <div class="admin-exercise-details__row">
                            <dt>Target muscle</dt>
                            <dd x-text="valueOrDash(formatTargetMuscleLabel(exercise.target_munscle))">{{ $val(isset($e['target_munscle']) && is_string($e['target_munscle']) ? ExerciseTargetMuscles::label($e['target_munscle']) : null) }}</dd>
                        </div>
                        <div class="admin-exercise-details__row">
                            <dt>Equipment</dt>
                            <dd x-text="valueOrDash(exercise.equipment_needed)">{{ $val($e['equipment_needed'] ?? null) }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="admin-exercise-details__card">
                    <h3 class="admin-exercise-details__card-title">Library status</h3>
                    <dl class="admin-exercise-details__dl">
                        <div class="admin-exercise-details__row">
                            <dt>Status</dt>
                            <dd x-text="statusLabel">{{ $isActive ? 'Active — available for assignment' : 'Inactive — hidden from active use' }}</dd>
                        </div>
                        <div class="admin-exercise-details__row">
                            <dt>Library type</dt>
                            <dd x-text="libraryTypeLabel">{{ $isDefault ? 'Default (built-in stock entry)' : 'Custom entry' }}</dd>
                        </div>
                        <div class="admin-exercise-details__row">
                            <dt>Images attached</dt>
                            <dd x-text="formatImagesCount()">{{ number_format($imagesCount) }}</dd>
                        </div>
                        <div class="admin-exercise-details__row">
                            <dt>Exercise ID</dt>
                            <dd>#{{ (int) $this->exerciseId }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="admin-exercise-details__card admin-exercise-details__card--wide">
                    <h3 class="admin-exercise-details__card-title">Description</h3>
                    <p class="admin-exercise-details__body" x-text="valueOrDash(exercise.desc)">{{ $val($e['desc'] ?? null) }}</p>
                </section>

                <section class="admin-exercise-details__card admin-exercise-details__card--full">
                    <h3 class="admin-exercise-details__card-title">Instructions</h3>
                    <p class="admin-exercise-details__body admin-exercise-details__body--pre" x-text="valueOrDash(exercise.instructions)">{{ $val($e['instructions'] ?? null) }}</p>
                </section>

                <section class="admin-exercise-details__card admin-exercise-details__card--full">
                    <h3 class="admin-exercise-details__card-title">Audit</h3>
                    <dl class="admin-exercise-details__dl admin-exercise-details__dl--inline">
                        <div class="admin-exercise-details__row">
                            <dt>Created</dt>
                            <dd x-text="formatTimestamp(exercise.created_at)">{{ $formatDate($e['created_at'] ?? null) }}</dd>
                        </div>
                        <div class="admin-exercise-details__row">
                            <dt>Last updated</dt>
                            <dd x-text="formatTimestamp(exercise.updated_at)">{{ $formatDate($e['updated_at'] ?? null) }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <section class="admin-exercise-details__card admin-exercise-details__card--full admin-exercise-details__sessions-section" aria-label="Session exercise usage">
                <div class="admin-exercise-details__sessions-head">
                    <div>
                        <h3 class="admin-exercise-details__card-title">Session usage</h3>
                        <p class="admin-exercise-details__sessions-intro">
                            Workout sessions where this exercise is assigned. Results load in pages of up to 50 rows.
                        </p>
                    </div>
                    <p class="admin-exercise-details__sessions-count" x-show="!sessionUsage.loading" x-cloak>
                        <strong x-text="formatCount(sessionUsage.stats.total)"></strong>
                        <span x-text="sessionUsage.stats.total === 1 ? 'matching record' : 'matching records'"></span>
                    </p>
                </div>

                @include('filament.admin.pages.partials.exercise-details-session-usage')


        @include('filament.admin.pages.partials.edit-exercise-details-modal')
        @include('filament.admin.pages.partials.delete-exercise-details-confirm')
    </div>

    <script src="{{ asset('js/filament/admin/admin-exercise-details.js') }}"></script>
</x-filament::page>
