@php
    use App\Domains\Exercises\Support\ExerciseBodyAreas;
    use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
    use App\Domains\Exercises\Support\ExerciseTargetMuscles;

    $adminExerciseDetailsAlpinePayload = [
        'exercise' => $this->exercise,
        'exerciseId' => $this->exerciseId,
        'filterOptions' => $this->adminExerciseFilterOptions,
        'createrTherapists' => $this->adminExerciseCreaterTherapists,
        'currentUserId' => auth()->id(),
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

    <div
        class="admin-page-shell"
        x-data="adminExerciseDetailsPage(@js($adminExerciseDetailsAlpinePayload))"
        x-on:keydown.escape.window="closeAnyExerciseModal()"
    >
        <div class="admin-page-shell__card admin-exercise-details">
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
                            x-on:click="openEditModal()"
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
                            x-on:click="exercise.can_delete && openDeleteModal()"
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

            </section>
        </div>

        {{-- Edit exercise modal --}}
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
                aria-labelledby="admin-exercise-details-edit-title"
                x-on:click.stop
            >
                <div class="exercises-page__modal-loading" x-show="savingEdit" x-cloak aria-live="polite">
                    <span class="exercises-page__modal-loading-spinner" aria-hidden="true"></span>
                    <span>Saving…</span>
                </div>

                <div class="exercises-page__modal-head">
                    <h2 id="admin-exercise-details-edit-title" class="exercises-page__modal-title">
                        Edit exercise
                        <span class="exercises-page__modal-title-id" x-show="exercise.id" x-cloak>
                            <span class="exercises-page__modal-title-id-label">ID</span>
                            <span x-text="exercise.id"></span>
                        </span>
                    </h2>
                    <button
                        type="button"
                        class="exercises-page__modal-close"
                        x-bind:disabled="savingEdit"
                        x-on:click="closeEditModal()"
                        aria-label="Close"
                    >
                        أ—
                    </button>
                </div>

                <form class="exercises-page__modal-form" x-on:submit.prevent="submitEdit()" novalidate>
                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.name }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-details-edit-name" class="exercises-page__modal-label">
                                Name <span class="exercises-page__modal-required" aria-hidden="true">*</span>
                            </label>
                            <span class="exercises-page__modal-hint">Required · max <span x-text="LIMITS.nameMax"></span></span>
                        </div>
                        <input
                            id="admin-details-edit-name"
                            type="text"
                            class="exercises-page__modal-input"
                            name="edit_name"
                            autocomplete="off"
                            x-model="editForm.name"
                            x-bind:maxlength="LIMITS.nameMax"
                            x-on:input="clearEditFieldError('name')"
                            x-bind:aria-invalid="editFieldErrors.name ? 'true' : 'false'"
                            aria-describedby="admin-details-edit-name-error"
                        />
                        <p id="admin-details-edit-name-error" class="exercises-page__modal-error" x-show="editFieldErrors.name" x-cloak x-text="editFieldErrors.name"></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.desc }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-details-edit-desc" class="exercises-page__modal-label">Description</label>
                            <span class="exercises-page__modal-hint">
                                Optional · <span x-text="(editForm.desc || '').length"></span>/<span x-text="LIMITS.descMax"></span>
                            </span>
                        </div>
                        <textarea
                            id="admin-details-edit-desc"
                            class="exercises-page__modal-textarea"
                            name="edit_desc"
                            rows="3"
                            x-model="editForm.desc"
                            x-bind:maxlength="LIMITS.descMax"
                            x-on:input="clearEditFieldError('desc')"
                            x-bind:aria-invalid="editFieldErrors.desc ? 'true' : 'false'"
                            aria-describedby="admin-details-edit-desc-error"
                        ></textarea>
                        <p id="admin-details-edit-desc-error" class="exercises-page__modal-error" x-show="editFieldErrors.desc" x-cloak x-text="editFieldErrors.desc"></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.instructions }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-details-edit-instructions" class="exercises-page__modal-label">Instructions</label>
                            <span class="exercises-page__modal-hint">
                                Optional · <span x-text="(editForm.instructions || '').length"></span>/<span x-text="LIMITS.instructionsMax"></span>
                            </span>
                        </div>
                        <textarea
                            id="admin-details-edit-instructions"
                            class="exercises-page__modal-textarea"
                            name="edit_instructions"
                            rows="4"
                            x-model="editForm.instructions"
                            x-bind:maxlength="LIMITS.instructionsMax"
                            x-on:input="clearEditFieldError('instructions')"
                            x-bind:aria-invalid="editFieldErrors.instructions ? 'true' : 'false'"
                            aria-describedby="admin-details-edit-instructions-error"
                        ></textarea>
                        <p id="admin-details-edit-instructions-error" class="exercises-page__modal-error" x-show="editFieldErrors.instructions" x-cloak x-text="editFieldErrors.instructions"></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.target_munscle }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-details-edit-target-munscle" class="exercises-page__modal-label">Target muscle</label>
                            <span class="exercises-page__modal-hint">Optional · choose or Not specified</span>
                        </div>
                        <select
                            id="admin-details-edit-target-munscle"
                            class="exercises-page__modal-select"
                            name="edit_target_munscle"
                            x-model="editForm.target_munscle"
                            x-on:change="clearEditFieldError('target_munscle')"
                            x-bind:aria-invalid="editFieldErrors.target_munscle ? 'true' : 'false'"
                            aria-describedby="admin-details-edit-target-munscle-error"
                        >
                            <option value="Not specified">Not specified</option>
                            <template x-for="opt in targetMuscles" :key="'details-edit-muscle-' + opt">
                                <option x-bind:value="opt" x-text="formatTargetMuscleLabel(opt)"></option>
                            </template>
                        </select>
                        <p id="admin-details-edit-target-munscle-error" class="exercises-page__modal-error" x-show="editFieldErrors.target_munscle" x-cloak x-text="editFieldErrors.target_munscle"></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.body_area }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-details-edit-body-area" class="exercises-page__modal-label">Body area</label>
                            <span class="exercises-page__modal-hint">Optional · choose or Not specified</span>
                        </div>
                        <select
                            id="admin-details-edit-body-area"
                            class="exercises-page__modal-select"
                            name="edit_body_area"
                            x-model="editForm.body_area"
                            x-on:change="clearEditFieldError('body_area')"
                            x-bind:aria-invalid="editFieldErrors.body_area ? 'true' : 'false'"
                            aria-describedby="admin-details-edit-body-area-error"
                        >
                            <option value="Not specified">Not specified</option>
                            <template x-for="opt in bodyAreas" :key="'details-edit-area-' + opt">
                                <option x-bind:value="opt" x-text="formatBodyAreaLabel(opt)"></option>
                            </template>
                        </select>
                        <p id="admin-details-edit-body-area-error" class="exercises-page__modal-error" x-show="editFieldErrors.body_area" x-cloak x-text="editFieldErrors.body_area"></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.difficulety_klevel }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-details-edit-difficulety-klevel" class="exercises-page__modal-label">Difficulty level</label>
                            <span class="exercises-page__modal-hint">Optional · choose or Not specified</span>
                        </div>
                        <select
                            id="admin-details-edit-difficulety-klevel"
                            class="exercises-page__modal-select"
                            name="edit_difficulety_klevel"
                            x-model="editForm.difficulety_klevel"
                            x-on:change="clearEditFieldError('difficulety_klevel')"
                            x-bind:aria-invalid="editFieldErrors.difficulety_klevel ? 'true' : 'false'"
                            aria-describedby="admin-details-edit-difficulety-klevel-error"
                        >
                            <option value="Not specified">Not specified</option>
                            <template x-for="opt in difficulties" :key="'details-edit-diff-' + opt">
                                <option x-bind:value="opt" x-text="formatDifficultyLabel(opt)"></option>
                            </template>
                        </select>
                        <p id="admin-details-edit-difficulety-klevel-error" class="exercises-page__modal-error" x-show="editFieldErrors.difficulety_klevel" x-cloak x-text="editFieldErrors.difficulety_klevel"></p>
                    </div>

                    <div class="exercises-page__modal-field" x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.equipment_needed }">
                        <div class="exercises-page__modal-label-row">
                            <label for="admin-details-edit-equipment-needed" class="exercises-page__modal-label">Equipment needed</label>
                            <span class="exercises-page__modal-hint">
                                Optional · <span x-text="(editForm.equipment_needed || '').length"></span>/<span x-text="LIMITS.equipmentMax"></span>
                            </span>
                        </div>
                        <input
                            id="admin-details-edit-equipment-needed"
                            type="text"
                            class="exercises-page__modal-input"
                            name="edit_equipment_needed"
                            autocomplete="off"
                            x-model="editForm.equipment_needed"
                            x-bind:maxlength="LIMITS.equipmentMax"
                            x-on:input="clearEditFieldError('equipment_needed')"
                            x-bind:aria-invalid="editFieldErrors.equipment_needed ? 'true' : 'false'"
                            aria-describedby="admin-details-edit-equipment-needed-error"
                        />
                        <p id="admin-details-edit-equipment-needed-error" class="exercises-page__modal-error" x-show="editFieldErrors.equipment_needed" x-cloak x-text="editFieldErrors.equipment_needed"></p>
                    </div>

                    <div
                        class="exercises-page__modal-field"
                        x-bind:class="{ 'exercises-page__modal-field--invalid': editFieldErrors.creater_therapist_user_id || editFieldErrors.creater_me_user_id }"
                    >
                        <div class="exercises-page__modal-label-row">
                            <span class="exercises-page__modal-label">Creater</span>
                            <span class="exercises-page__modal-hint">Who owns this exercise record</span>
                        </div>
                        <div class="exercises-page__modal-radio-stack" role="radiogroup" aria-label="Creater">
                            <label class="exercises-page__modal-radio">
                                <input type="radio" name="details_edit_creater_type" value="none" x-model="editForm.creater_type" x-on:change="onEditCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">No creater</span>
                            </label>
                            <label class="exercises-page__modal-radio">
                                <input type="radio" name="details_edit_creater_type" value="me" x-model="editForm.creater_type" x-on:change="onEditCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">Me</span>
                                <span class="exercises-page__modal-radio-hint">Uses your logged-in user</span>
                            </label>
                            <label class="exercises-page__modal-radio">
                                <input type="radio" name="details_edit_creater_type" value="therapist" x-model="editForm.creater_type" x-on:change="onEditCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">Therapist</span>
                                <span class="exercises-page__modal-radio-hint">Pick a therapist account</span>
                            </label>
                            <label class="exercises-page__modal-radio" x-show="editForm.creater_other_label">
                                <input type="radio" name="details_edit_creater_type" value="other" x-model="editForm.creater_type" x-on:change="onEditCreaterTypeChange()" />
                                <span class="exercises-page__modal-radio-text">Keep current link</span>
                                <span class="exercises-page__modal-radio-hint" x-text="editForm.creater_other_label"></span>
                            </label>
                        </div>
                        <div class="exercises-page__modal-field exercises-page__modal-field--nested" x-show="editForm.creater_type === 'therapist'" x-cloak>
                            <label for="admin-details-edit-creater-therapist" class="exercises-page__modal-label">Therapist</label>
                            <select
                                id="admin-details-edit-creater-therapist"
                                class="exercises-page__modal-select"
                                name="edit_creater_therapist_user_id"
                                x-model="editForm.creater_therapist_user_id"
                                x-on:change="clearEditFieldError('creater_therapist_user_id')"
                                x-bind:aria-invalid="editFieldErrors.creater_therapist_user_id ? 'true' : 'false'"
                                aria-describedby="admin-details-edit-creater-therapist-error"
                            >
                                <option value="">Select a therapist…</option>
                                <template x-for="t in createrTherapists" :key="'details-edit-creater-t-' + t.user_id">
                                    <option x-bind:value="String(t.user_id)" x-text="t.label"></option>
                                </template>
                            </select>
                            <p
                                id="admin-details-edit-creater-therapist-error"
                                class="exercises-page__modal-error"
                                x-show="editFieldErrors.creater_therapist_user_id"
                                x-cloak
                                x-text="editFieldErrors.creater_therapist_user_id"
                            ></p>
                        </div>
                        <p class="exercises-page__modal-error" x-show="editFieldErrors.creater_me_user_id" x-cloak x-text="editFieldErrors.creater_me_user_id"></p>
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

        {{-- Delete confirmation --}}
        <div
            class="exercises-page__modal-backdrop"
            x-show="showDeleteModal"
            x-cloak
            x-transition.opacity.duration.200ms
            x-on:click.self="!savingDelete && closeDeleteModal()"
            role="presentation"
        >
            <div
                class="exercises-page__modal exercises-page__modal--confirm"
                role="dialog"
                aria-modal="true"
                aria-labelledby="admin-exercise-details-delete-title"
                x-bind:aria-busy="savingDelete ? 'true' : 'false'"
                x-on:click.stop
            >
                <div class="exercises-page__modal-loading" x-show="savingDelete" x-cloak aria-live="polite">
                    <span class="exercises-page__modal-loading-spinner" aria-hidden="true"></span>
                    <span>Deleting…</span>
                </div>

                <div class="exercises-page__modal-head">
                    <h2 id="admin-exercise-details-delete-title" class="exercises-page__modal-title">Delete exercise?</h2>
                    <button
                        type="button"
                        class="exercises-page__modal-close"
                        x-bind:disabled="savingDelete"
                        x-on:click="closeDeleteModal()"
                        aria-label="Close"
                    >
                        أ—
                    </button>
                </div>

                <div class="exercises-page__modal-body">
                    <p class="admin-exercise-details__delete-modal-lead">
                        This will permanently remove
                        <strong x-text="exercise.name || 'this exercise'"></strong>.
                        This cannot be undone.
                    </p>
                    <p class="admin-exercise-details__delete-modal-hint">
                        Deletion is only allowed when the exercise is not linked to any workout session.
                    </p>
                </div>

                <div class="exercises-page__modal-foot">
                    <button
                        type="button"
                        class="exercises-page__btn-secondary"
                        x-bind:disabled="savingDelete"
                        x-on:click="closeDeleteModal()"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="exercises-page__modal-submit exercises-page__modal-submit--danger exercises-page__modal-submit--enabled"
                        x-bind:disabled="savingDelete"
                        x-on:click="submitDelete()"
                    >
                        <span x-show="!savingDelete">Delete exercise</span>
                        <span x-show="savingDelete" x-cloak>Deleting…</span>
                    </button>
                </div>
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

    <script src="{{ asset('js/filament/admin/admin-exercise-details.js') }}"></script>
</x-filament::page>
