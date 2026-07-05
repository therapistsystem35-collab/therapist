@php
    use App\Domains\Exercises\Support\ExerciseBodyAreas;
    use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
    use App\Domains\Exercises\Support\ExerciseTargetMuscles;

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
    $canEdit = ! empty($e['can_edit']);
    $canDelete = ! empty($e['can_delete']);
@endphp

<x-filament::page>
    <link href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Physio/Pages/exercises.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/Physio/Pages/exercise-details.css') }}" rel="stylesheet">
    <link href="{{ asset('css/filament/form-modal.css') }}" rel="stylesheet">

    <div
        class="exercise-details-page exercise-details-page--with-usage exercises-page"
        x-data="Object.assign(
            physioExercisesPage({
                initialRows: [@js($e)],
                bodyAreaPresets: @js($this->getBodyAreaOptions()),
                targetMusclePresets: @js($this->getTargetMuscleOptions()),
                difficultyLevelPresets: @js($this->getDifficultyLevelOptions()),
                detailsMode: true,
                detailExerciseId: @js($this->exerciseId),
                exercisesIndexUrl: @js(\App\Filament\Physio\Pages\Exercises::getUrl(panel: 'physio')),
                sessionUsageRows: @js($this->sessionUsageRows),
            }),
            {
                editModalOpen: false,
                editSubmitting: false,
                deleteModalOpen: false,
                deleteSubmitting: false,
                openEditModalPatternA() {
                    var exercise = (this.exercises && this.exercises[0]) ? this.exercises[0] : null;
                    if (!exercise || !exercise.can_edit) return;
                    $wire.resetEditForm();
                    this.editModalOpen = true;
                },
                closeEditModalPatternA() {
                    if (this.editSubmitting) return;
                    this.editModalOpen = false;
                    $wire.resetEditForm();
                },
                openDeleteModalPatternA() {
                    if (this.deleteSubmitting) return;
                    this.deleteModalOpen = true;
                },
                closeDeleteModalPatternA() {
                    if (this.deleteSubmitting) return;
                    this.deleteModalOpen = false;
                },
                async confirmDeleteExercisePatternA() {
                    if (this.deleteSubmitting) return;
                    this.deleteSubmitting = true;
                    try {
                        var result = await $wire.deleteExercise();
                        if (result && result.ok) {
                            if (result.redirect) {
                                window.location.href = result.redirect;
                                return;
                            }
                            this.deleteModalOpen = false;
                            window.location.reload();
                            return;
                        }
                        this.showToast(result && result.error ? result.error : 'Could not delete exercise.');
                    } catch (e) {
                        this.showToast(e && e.message ? e.message : 'Could not delete exercise.');
                    } finally {
                        this.deleteSubmitting = false;
                    }
                },
                async submitEditModalPatternA(formEl) {
                    if (this.editSubmitting) return;
                    if (!formEl || !formEl.reportValidity()) return;
                    this.editSubmitting = true;
                    $wire.updateExerciseFromForm().finally(() => { this.editSubmitting = false; });
                },
            }
        )"
        x-on:close-edit-exercise-modal.window="editModalOpen = false"
        x-effect="document.body.style.overflow = (editModalOpen || deleteModalOpen) ? 'hidden' : ''"
    >
        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        <header class="exercise-details-header">
            <div class="exercise-details-header-top">
                <p class="exercise-details-eyebrow">Exercise library</p>
                @if ($canEdit || $canDelete)
                    <div class="exercise-details-header-actions">
                        @if ($canEdit)
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!"
                                x-on:click="openEditModalPatternA()"
                            >
                                <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Edit</span>
                            </button>
                        @endif
                        @if ($canDelete)
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit w-full! md:w-auto!"
                                x-on:click="openDeleteModalPatternA()"
                            >
                                <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Delete</span>
                            </button>
                        @endif
                    </div>
                @endif
            </div>
            <div class="exercise-details-title-row">
                <h1 class="exercise-details-title">{{ $val($e['name'] ?? null) }}</h1>
                @if (! empty($e['is_default']))
                    <span class="exercise-details-library-badge exercise-details-library-badge--default">Default library</span>
                @elseif (empty($e['is_active']))
                    <span class="exercise-details-library-badge exercise-details-library-badge--inactive">Inactive</span>
                @endif
            </div>
        </header>

        <div class="exercise-details-grid">
            <section class="exercise-details-card">
                <h2 class="exercise-details-card-title">Summary</h2>
                <dl class="exercise-details-dl">
                    <div class="exercise-details-row">
                        <dt>Body area</dt>
                        <dd>{{ $val(isset($e['body_area']) && is_string($e['body_area']) ? ExerciseBodyAreas::label($e['body_area']) : null) }}</dd>
                    </div>
                    <div class="exercise-details-row">
                        <dt>Difficulty</dt>
                        <dd>{{ $val(isset($e['difficulety_klevel']) && is_string($e['difficulety_klevel']) ? ExerciseDifficultyLevels::label($e['difficulety_klevel']) : null) }}</dd>
                    </div>
                    <div class="exercise-details-row">
                        <dt>Target muscle</dt>
                        <dd>{{ $val(isset($e['target_munscle']) && is_string($e['target_munscle']) ? ExerciseTargetMuscles::label($e['target_munscle']) : null) }}</dd>
                    </div>
                    <div class="exercise-details-row">
                        <dt>Equipment</dt>
                        <dd>{{ $val($e['equipment_needed'] ?? null) }}</dd>
                    </div>
                </dl>
            </section>

            <section class="exercise-details-card exercise-details-card--wide">
                <h2 class="exercise-details-card-title">Description</h2>
                <p class="exercise-details-body">{{ $val($e['desc'] ?? null) }}</p>
            </section>

            <section class="exercise-details-card exercise-details-card--full">
                <h2 class="exercise-details-card-title">Instructions</h2>
                <p class="exercise-details-body exercise-details-body--pre">{{ $val($e['instructions'] ?? null) }}</p>
            </section>
        </div>

        <section class="exercise-details-session-usage" aria-labelledby="physio-session-usage-heading">
            <header class="exercise-details-session-usage__header">
                <h2 id="physio-session-usage-heading" class="exercise-details-session-usage__title">Session usage</h2>
                <p class="exercise-details-session-usage__lead">
                    Workout session records for this exercise across your patients (injury therapist matches your account).
                </p>
            </header>
            @include('filament.physio.pages.partials.physio-exercise-details-session-usage')
        </section>

        <div class="toast" x-show="toastVisible" x-transition.opacity.duration.200ms x-cloak>
            <span x-text="toastMessage"></span>
        </div>

        @include('filament.physio.pages.partials.exercise-details-edit-modal')
        @include('filament.physio.pages.partials.exercise-delete-confirm-modal')
    </div>
</x-filament::page>
