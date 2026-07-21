@php
    use App\Domains\Exercises\Support\ExerciseBodyAreas;
    use App\Domains\Exercises\Support\ExerciseDifficultyLevels;
    use App\Domains\Exercises\Support\ExerciseTargetMuscles;

    $adminExerciseDetailsAlpinePayload = [
        'exercise' => $this->exercise,
        'exerciseId' => $this->exerciseId,
        'filterOptions' => $this->adminExerciseFilterOptions,
        'exercisesIndexUrl' => \App\Filament\Admin\Pages\Exercises::getUrl(panel: 'admin'),
        'sessionUsageJsonUrl' => $this->exerciseId
            ? route('admin.api.exercises.session-usage', ['exercise' => $this->exerciseId])
            : '',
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
    $documentsCount = (int) ($e['documents_count'] ?? 0);
    $canDelete = (bool) ($e['can_delete'] ?? false);
    $deleteDisabledTitle = 'Cannot delete: this exercise is used in one or more workout sessions';
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Admin/Pages/exercises.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/subscription-plans.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/plan-details.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Admin/Pages/admin-exercise-details.css') }}" rel="stylesheet">
    @endpush

    <div
        class="admin-exercise-details"
        x-data="Object.assign(adminExerciseDetailsPage(@js($adminExerciseDetailsAlpinePayload)), {
            uploadDocumentModalOpen: false,
            documentUploadSubmitting: false,
            openUploadDocumentModal() { this.uploadDocumentModalOpen = true; $wire.resetUploadDocumentForm(); },
            closeUploadDocumentModal() { if (!this.documentUploadSubmitting) { this.uploadDocumentModalOpen = false; $wire.resetUploadDocumentForm(); } },
            submitUploadDocument(formEl) {
                if (this.documentUploadSubmitting || !formEl.reportValidity()) return;
                this.documentUploadSubmitting = true;
                $wire.uploadExerciseDocument().finally(() => { this.documentUploadSubmitting = false; });
            },
        })"
        x-on:close-edit-exercise-details-modal.window="closeEditModal()"
        x-on:close-delete-exercise-details-modal.window="deleteModalOpen = false"
        x-on:admin-exercise-details-updated.window="if ($event.detail.exercise) { exercise = $event.detail.exercise }"
        x-on:close-upload-exercise-document-modal.window="uploadDocumentModalOpen = false; documentUploadSubmitting = false"
        x-effect="document.body.style.overflow = (editModalOpen || deleteModalOpen || uploadDocumentModalOpen) ? 'hidden' : ''"
    >
            <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

            <x-ui.admin-page-header subtitle="Review classification, library status, and session usage for this exercise.">
                <x-slot:heading>
                    <span x-text="valueOrDash(exercise.name)">{{ $val($e['name'] ?? $this->exerciseName) }}</span>
                </x-slot:heading>

                <x-slot:meta>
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
                </x-slot:meta>

                <x-slot:actions>
                    <div class="plan-details-page__header-actions admin-page-actions" aria-label="Exercise actions">
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                            x-on:click="editModalOpen = true"
                        >
                            <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Edit</span>
                        </button>
                        <button
                            type="button"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
                            @disabled(! $canDelete)
                            @if (! $canDelete) title="{{ $deleteDisabledTitle }}" @endif
                            x-bind:disabled="!exercise.can_delete"
                            x-bind:aria-disabled="exercise.can_delete ? 'false' : 'true'"
                            x-bind:title="exercise.can_delete ? 'Delete this exercise' : @js($deleteDisabledTitle)"
                            x-on:click="exercise.can_delete && (deleteModalOpen = true)"
                        >
                            <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Delete</span>
                        </button>
                    </div>
                </x-slot:actions>
            </x-ui.admin-page-header>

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
                            <dt>Attachments</dt>
                            <dd>{{ number_format($documentsCount) }}</dd>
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
                    <h3 class="admin-exercise-details__card-title">Video</h3>
                    @if (filled($e['video_url'] ?? null))
                        <a href="{{ $e['video_url'] }}" target="_blank" rel="noopener noreferrer" class="text-primary-600 hover:underline">{{ $e['video_url'] }}</a>
                    @else
                        <p class="admin-exercise-details__body">{{ $dash }}</p>
                    @endif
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

            <section class="admin-exercise-details__card admin-exercise-details__card--full">
                <div class="admin-exercise-details__sessions-head">
                    <div>
                        <h3 class="admin-exercise-details__card-title">Attachments</h3>
                        <p class="admin-exercise-details__sessions-intro">Images, PDFs, and documents. Maximum 5 per exercise.</p>
                    </div>
                    @if (count($documents) < 5)
                        <button type="button" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue" x-on:click="openUploadDocumentModal()">Upload attachment</button>
                    @endif
                </div>
                @if ($documents === [])
                    <p class="admin-exercise-details__body">No attachments yet.</p>
                @else
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($documents as $document)
                            <article class="rounded-xl border border-gray-200 p-4" wire:key="admin-exercise-document-{{ $document['id'] }}">
                                @if ($document['is_image'])
                                    <img src="{{ $document['url'] }}" alt="{{ $document['file_name'] }}" class="mb-3 h-36 w-full rounded-lg object-cover" loading="lazy" />
                                @endif
                                <a href="{{ $document['url'] }}" target="_blank" rel="noopener noreferrer" class="font-medium text-primary-600 hover:underline">{{ $document['file_name'] }}</a>
                                <p class="text-sm text-gray-500">{{ strtoupper($document['category']) }} @if($document['file_size']) · {{ $document['file_size'] }} @endif</p>
                                <button type="button" class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red mt-3" wire:click="deleteExerciseDocument({{ $document['id'] }})" wire:confirm="Delete this attachment?">Delete</button>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="admin-exercise-details__card admin-exercise-details__card--full admin-exercise-details__sessions-section" aria-label="Session exercise usage" wire:ignore>
                <div class="admin-exercise-details__sessions-head">
                    <div>
                        <h3 class="admin-exercise-details__card-title">Session usage</h3>
                        <p class="admin-exercise-details__sessions-intro">
                            Workout sessions where this exercise is assigned. Results load in pages of up to 50 rows.
                        </p>
                    </div>
                </div>

                @include('filament.admin.pages.partials.exercise-details-session-usage')
            </section>


        @include('filament.admin.pages.partials.edit-exercise-details-modal')
        @include('filament.admin.pages.partials.delete-exercise-details-confirm')

        <x-form-modal
            title="Upload attachment"
            subtitle="Add a PDF, JPEG, PNG, or WebP file."
            alpine-show="uploadDocumentModalOpen"
            alpine-close-method="closeUploadDocumentModal"
            lock-when="documentUploadSubmitting"
            dialog-id="admin-upload-exercise-document"
        >
            <form x-on:submit.prevent="submitUploadDocument($el)">
                <fieldset class="tm-form-body" x-bind:disabled="documentUploadSubmitting">
                    <div class="tm-field">
                        <label for="admin-exercise-document-category" class="tm-label">Category</label>
                        <select id="admin-exercise-document-category" wire:model="uploadCategory" class="tm-input" required>
                            <option value="image">Image</option>
                            <option value="pdf">PDF</option>
                            <option value="document">Document</option>
                        </select>
                    </div>
                    <div class="tm-field">
                        <x-loading.upload-progress>
                            <label for="admin-exercise-document-file" class="tm-label">File</label>
                            <input id="admin-exercise-document-file" type="file" wire:model="uploadDocument" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" class="tm-input tm-input--file" required />
                            @error('uploadDocument') <span class="tm-error">{{ $message }}</span> @enderror
                        </x-loading.upload-progress>
                    </div>
                </fieldset>
                <div class="tm-footer">
                    <button type="button" class="tm-btn tm-btn--cancel" x-on:click="closeUploadDocumentModal()">Cancel</button>
                    <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="documentUploadSubmitting">Upload</button>
                </div>
            </form>
        </x-form-modal>
    </div>

</x-filament::page>
