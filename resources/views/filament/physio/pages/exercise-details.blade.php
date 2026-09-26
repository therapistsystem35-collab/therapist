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
    @include('filament.physio.partials.exercises-js')
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/exercises.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Pages/exercises.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/exercise-details.css') }}" rel="stylesheet">
    @endpush

    <div
        class="exercise-details-page exercise-details-page--with-usage exercises-page"
        x-data="Object.assign(
            (typeof window.physioExercisesPage === 'function'
                ? physioExercisesPage({
                    initialRows: [@js($e)],
                    bodyAreaPresets: @js($this->getBodyAreaOptions()),
                    targetMusclePresets: @js($this->getTargetMuscleOptions()),
                    difficultyLevelPresets: @js($this->getDifficultyLevelOptions()),
                    detailsMode: true,
                    detailExerciseId: @js($this->exerciseId),
                    exercisesIndexUrl: @js(\App\Filament\Physio\Pages\Exercises::getUrl(panel: 'physio')),
                    sessionUsageJsonUrl: @js(
                        $this->exerciseId
                            ? route('physio.api.exercises.session-usage', ['exercise' => $this->exerciseId])
                            : ''
                    ),
                })
                : {
                    exercises: [@js($e)],
                    detailsMode: true,
                    editDraft: {},
                    openEditModal() {},
                    closeEditModalFromServer() {},
                    init() {},
                }),
            {
                editModalOpen: false,
                editSubmitting: false,
                editExerciseDraftRestored: false,
                editExerciseDraftNote: '',
                deleteModalOpen: false,
                deleteSubmitting: false,
                deleteAttachmentModalOpen: false,
                deleteAttachmentSubmitting: false,
                pendingDeleteAttachmentId: null,
                pendingDeleteAttachmentName: '',
                uploadImageModalOpen: false,
                imageUploadSubmitting: false,
                attachmentPreviewOpen: false,
                attachmentPreviewUrl: '',
                attachmentPreviewName: '',
                attachmentPreviewMeta: '',
                attachmentPreviewIsImage: false,
                overviewOpen: true,
                galleryOpen: true,
                sessionUsageOpen: true,
                openAttachmentPreview(payload) {
                    if (!payload || !payload.url) return;
                    this.attachmentPreviewUrl = String(payload.url || '');
                    this.attachmentPreviewName = String(payload.name || 'Attachment');
                    this.attachmentPreviewMeta = String(payload.meta || '');
                    this.attachmentPreviewIsImage = !!payload.isImage;
                    this.attachmentPreviewOpen = true;
                },
                closeAttachmentPreview() {
                    this.attachmentPreviewOpen = false;
                    this.attachmentPreviewUrl = '';
                    this.attachmentPreviewName = '';
                    this.attachmentPreviewMeta = '';
                    this.attachmentPreviewIsImage = false;
                },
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
                openDeleteAttachmentModal(id, name) {
                    if (this.deleteAttachmentSubmitting) return;
                    this.pendingDeleteAttachmentId = Number(id) || null;
                    this.pendingDeleteAttachmentName = name || 'this attachment';
                    this.deleteAttachmentModalOpen = true;
                },
                closeDeleteAttachmentModal() {
                    if (this.deleteAttachmentSubmitting) return;
                    this.deleteAttachmentModalOpen = false;
                    this.pendingDeleteAttachmentId = null;
                    this.pendingDeleteAttachmentName = '';
                },
                openUploadImageModalPatternA() {
                    if (this.imageUploadSubmitting) return;
                    $wire.resetUploadDocumentForm();
                    this.uploadImageModalOpen = true;
                },
                closeUploadImageModalPatternA() {
                    if (this.imageUploadSubmitting) return;
                    this.uploadImageModalOpen = false;
                    $wire.resetUploadDocumentForm();
                },
                async confirmDeleteExercisePatternA() {
                    if (this.deleteSubmitting) return;
                    this.deleteSubmitting = true;
                    try {
                        await $wire.deleteExerciseAndRedirect();
                    } finally {
                        this.deleteSubmitting = false;
                    }
                },
                async confirmDeleteAttachment() {
                    if (this.deleteAttachmentSubmitting || ! this.pendingDeleteAttachmentId) return;
                    this.deleteAttachmentSubmitting = true;
                    var attachmentId = this.pendingDeleteAttachmentId;
                    try {
                        await $wire.deleteExerciseDocument(attachmentId);
                        this.deleteAttachmentModalOpen = false;
                        this.pendingDeleteAttachmentId = null;
                        this.pendingDeleteAttachmentName = '';
                    } finally {
                        this.deleteAttachmentSubmitting = false;
                    }
                },
                async submitEditModalPatternA(formEl) {
                    if (this.editSubmitting) return;
                    if (!formEl || !formEl.reportValidity()) return;
                    this.editSubmitting = true;
                    $wire.updateExerciseFromForm().finally(() => { this.editSubmitting = false; });
                },
                async submitUploadImageModalPatternA(formEl) {
                    if (this.imageUploadSubmitting) return;
                    if (!formEl || !formEl.reportValidity()) return;
                    this.imageUploadSubmitting = true;
                    $wire.uploadExerciseDocument().finally(() => { this.imageUploadSubmitting = false; });
                },
            }
        )"
        x-on:close-edit-exercise-modal.window="editModalOpen = false"
        x-on:close-delete-exercise-modal.window="deleteModalOpen = false; deleteSubmitting = false"
        x-on:close-upload-exercise-image-modal.window="uploadImageModalOpen = false; imageUploadSubmitting = false"
        x-effect="window.theralinkBodyScrollLock?.syncOwner('exercise-details', (editModalOpen || deleteModalOpen || deleteAttachmentModalOpen || uploadImageModalOpen || attachmentPreviewOpen))"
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
                                class="exercise-details-edit-btn pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                                x-on:click="openEditModalPatternA()"
                            >
                                <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Edit</span>
                            </button>
                        @endif
                        @if ($canDelete)
                            <button
                                type="button"
                                class="exercise-details-delete-btn pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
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

        @php
            $bodyAreaLabel = isset($e['body_area']) && is_string($e['body_area'])
                ? ExerciseBodyAreas::label($e['body_area'])
                : null;
            $difficultyLabel = isset($e['difficulety_klevel']) && is_string($e['difficulety_klevel'])
                ? ExerciseDifficultyLevels::label($e['difficulety_klevel'])
                : null;
            $targetMuscleLabel = isset($e['target_munscle']) && is_string($e['target_munscle'])
                ? ExerciseTargetMuscles::label($e['target_munscle'])
                : null;
            $equipmentLabel = isset($e['equipment_needed']) ? trim((string) $e['equipment_needed']) : '';
            $descriptionText = isset($e['desc']) ? trim((string) $e['desc']) : '';
            $instructionsRaw = isset($e['instructions']) ? trim((string) $e['instructions']) : '';
            $instructionSteps = $instructionsRaw !== ''
                ? collect(preg_split('/\r\n|\r|\n+/', $instructionsRaw) ?: [])
                    ->map(static fn (string $line): string => trim($line))
                    ->map(static fn (string $line): string => preg_replace('/^\d+[\).\-\:\s]+/', '', $line) ?? $line)
                    ->filter(static fn (string $line): bool => $line !== '')
                    ->values()
                    ->all()
                : [];
        @endphp

        <section class="exercise-details-overview" aria-labelledby="exercise-overview-heading">
            <div class="exercise-details-section__head">
                <button
                    type="button"
                    class="exercise-details-section__toggle"
                    x-on:click="overviewOpen = !overviewOpen"
                    x-bind:aria-expanded="overviewOpen.toString()"
                    aria-controls="exercise-overview-body"
                >
                    <div class="exercise-details-overview__intro">
                        <h2 id="exercise-overview-heading" class="exercise-details-overview__title">Exercise overview</h2>
                        <p class="exercise-details-overview__lead">Key attributes, purpose, and how to perform this movement.</p>
                    </div>
                </button>
                <button
                    type="button"
                    class="exercise-details-section__chevron"
                    x-bind:class="{ 'exercise-details-section__chevron--open': overviewOpen }"
                    x-on:click="overviewOpen = !overviewOpen"
                    x-bind:aria-expanded="overviewOpen.toString()"
                    aria-controls="exercise-overview-body"
                    aria-label="Toggle exercise overview"
                >
                    <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
                </button>
            </div>

            <div
                id="exercise-overview-body"
                class="ed-section-collapse"
                x-bind:class="{ 'ed-section-collapse--open': overviewOpen }"
                x-bind:inert="!overviewOpen"
                role="region"
                aria-labelledby="exercise-overview-heading"
            >
                <div class="ed-section-collapse__inner">
                    <div class="exercise-details-section__body">
                        <ul class="exercise-details-meta" aria-label="Exercise attributes">
                            <li class="exercise-details-meta__item">
                                <span class="exercise-details-meta__icon" aria-hidden="true">
                                    <x-heroicon-o-map-pin class="size-4" />
                                </span>
                                <span class="exercise-details-meta__copy">
                                    <span class="exercise-details-meta__label">Body area</span>
                                    <span class="exercise-details-meta__value">{{ $val($bodyAreaLabel) }}</span>
                                </span>
                            </li>
                            <li class="exercise-details-meta__item">
                                <span class="exercise-details-meta__icon" aria-hidden="true">
                                    <x-heroicon-o-signal class="size-4" />
                                </span>
                                <span class="exercise-details-meta__copy">
                                    <span class="exercise-details-meta__label">Difficulty</span>
                                    <span class="exercise-details-meta__value">{{ $val($difficultyLabel) }}</span>
                                </span>
                            </li>
                            <li class="exercise-details-meta__item">
                                <span class="exercise-details-meta__icon" aria-hidden="true">
                                    <x-heroicon-o-bolt class="size-4" />
                                </span>
                                <span class="exercise-details-meta__copy">
                                    <span class="exercise-details-meta__label">Target muscle</span>
                                    <span class="exercise-details-meta__value">{{ $val($targetMuscleLabel) }}</span>
                                </span>
                            </li>
                            <li class="exercise-details-meta__item">
                                <span class="exercise-details-meta__icon" aria-hidden="true">
                                    <x-heroicon-o-wrench-screwdriver class="size-4" />
                                </span>
                                <span class="exercise-details-meta__copy">
                                    <span class="exercise-details-meta__label">Equipment</span>
                                    <span class="exercise-details-meta__value">{{ $equipmentLabel !== '' ? $equipmentLabel : $dash }}</span>
                                </span>
                            </li>
                        </ul>

                        <div class="exercise-details-overview__body">
                            @if (filled($e['video_url'] ?? null))
                                <article class="exercise-details-block">
                                    <h3 class="exercise-details-block__title">Video</h3>
                                    <a href="{{ $e['video_url'] }}" target="_blank" rel="noopener noreferrer" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue">
                                        Watch exercise video
                                    </a>
                                </article>
                            @endif
                            <article class="exercise-details-block">
                                <h3 class="exercise-details-block__title">Description</h3>
                                @if ($descriptionText !== '')
                                    <p class="exercise-details-block__text">{{ $descriptionText }}</p>
                                @else
                                    <p class="exercise-details-block__empty">No description provided.</p>
                                @endif
                            </article>

                            <article class="exercise-details-block exercise-details-block--flow">
                                <h3 class="exercise-details-block__title">Exercise flow</h3>
                                @if (count($instructionSteps) > 1)
                                    <ol class="exercise-details-flow">
                                        @foreach ($instructionSteps as $index => $step)
                                            <li class="exercise-details-flow__step" wire:key="exercise-flow-step-{{ $index }}">
                                                <span class="exercise-details-flow__index" aria-hidden="true">{{ $index + 1 }}</span>
                                                <p class="exercise-details-flow__text">{{ $step }}</p>
                                            </li>
                                        @endforeach
                                    </ol>
                                @elseif (count($instructionSteps) === 1)
                                    <p class="exercise-details-block__text exercise-details-block__text--pre">{{ $instructionSteps[0] }}</p>
                                @else
                                    <p class="exercise-details-block__empty">No instructions provided.</p>
                                @endif
                            </article>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        @include('filament.physio.pages.partials.exercise-details-gallery')

        <section class="exercise-details-session-usage" aria-labelledby="physio-session-usage-heading" wire:ignore>
            <div class="exercise-details-section__head exercise-details-section__head--flush">
                <button
                    type="button"
                    class="exercise-details-section__toggle"
                    x-on:click="sessionUsageOpen = !sessionUsageOpen"
                    x-bind:aria-expanded="sessionUsageOpen.toString()"
                    aria-controls="exercise-session-usage-body"
                >
                    <header class="exercise-details-session-usage__header">
                        <h2 id="physio-session-usage-heading" class="exercise-details-session-usage__title">Session usage</h2>
                        <p class="exercise-details-session-usage__lead">
                            Workout session records for this exercise across your patients (injury therapist matches your account).
                        </p>
                    </header>
                </button>
                <button
                    type="button"
                    class="exercise-details-section__chevron"
                    x-bind:class="{ 'exercise-details-section__chevron--open': sessionUsageOpen }"
                    x-on:click="sessionUsageOpen = !sessionUsageOpen"
                    x-bind:aria-expanded="sessionUsageOpen.toString()"
                    aria-controls="exercise-session-usage-body"
                    aria-label="Toggle session usage"
                >
                    <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
                </button>
            </div>

            <div
                id="exercise-session-usage-body"
                class="ed-section-collapse"
                x-bind:class="{ 'ed-section-collapse--open': sessionUsageOpen }"
                x-bind:inert="!sessionUsageOpen"
                role="region"
                aria-labelledby="physio-session-usage-heading"
            >
                <div class="ed-section-collapse__inner">
                    <div class="exercise-details-section__body">
                        @include('filament.physio.pages.partials.physio-exercise-details-session-usage')
                    </div>
                </div>
            </div>
        </section>

        @include('filament.physio.pages.partials.exercise-details-edit-modal')
        @include('filament.physio.pages.partials.exercise-delete-confirm-modal')
        @include('filament.physio.pages.partials.exercise-upload-image-modal')
        @include('filament.physio.pages.partials.exercise-attachment-preview-modal')
    </div>
</x-filament::page>
