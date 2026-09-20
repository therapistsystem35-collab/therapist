<x-filament::page>
    <div
        class="tm-settings-page"
        x-data="{
            importAllSubmitting: false,
            importRangeModalOpen: false,
            importRangeSubmitting: false,
            backfillImagesSubmitting: false,
            wipeAllConfirmOpen: false,
            wipeAllSubmitting: false,
            wipeFilteredConfirmOpen: false,
            wipeFilteredSubmitting: false,
            wipeAllCount: 0,
            wipeFilteredCount: 0,
            deleteByNameModalOpen: false,
            deleteByNameSubmitting: false,

            openImportRangeModal() {
                this.importRangeModalOpen = true;
            },
            closeImportRangeModal() {
                if (this.importRangeSubmitting) {
                    return;
                }
                this.importRangeModalOpen = false;
                $wire.resetImportRangeForm();
            },
            submitImportAll() {
                if (this.importAllSubmitting) {
                    return;
                }
                this.importAllSubmitting = true;
                $wire.importExerciseLibrary()
                    .catch(() => {})
                    .finally(() => {
                        this.importAllSubmitting = false;
                    });
            },
            submitImportRange(formEl) {
                if (this.importRangeSubmitting) {
                    return;
                }
                if (formEl && ! formEl.reportValidity()) {
                    return;
                }
                this.importRangeSubmitting = true;
                $wire.importExerciseLibraryRange()
                    .catch(() => {})
                    .finally(() => {
                        this.importRangeSubmitting = false;
                    });
            },
            submitBackfillImages() {
                if (this.backfillImagesSubmitting) {
                    return;
                }
                this.backfillImagesSubmitting = true;
                $wire.backfillExerciseLibraryImages()
                    .catch(() => {})
                    .finally(() => {
                        this.backfillImagesSubmitting = false;
                    });
            },
            openWipeAllConfirm() {
                this.wipeAllSubmitting = false;
                $wire.previewWipeAllCount().then((count) => {
                    this.wipeAllCount = Number(count) || 0;
                    this.wipeAllConfirmOpen = true;
                }).catch(() => {
                    this.wipeAllCount = 0;
                    this.wipeAllConfirmOpen = true;
                });
            },
            closeWipeAllConfirm() {
                if (this.wipeAllSubmitting) {
                    return;
                }
                this.wipeAllConfirmOpen = false;
            },
            confirmWipeAll() {
                if (this.wipeAllSubmitting) {
                    return;
                }
                this.wipeAllSubmitting = true;
                $wire.wipeAllExercises()
                    .catch(() => {})
                    .finally(() => {
                        this.wipeAllSubmitting = false;
                    });
            },
            openWipeFilteredConfirm() {
                this.wipeFilteredSubmitting = false;
                $wire.previewWipeFilteredCount().then((count) => {
                    this.wipeFilteredCount = Number(count) || 0;
                    this.wipeFilteredConfirmOpen = true;
                }).catch(() => {
                    this.wipeFilteredCount = 0;
                    this.wipeFilteredConfirmOpen = true;
                });
            },
            closeWipeFilteredConfirm() {
                if (this.wipeFilteredSubmitting) {
                    return;
                }
                this.wipeFilteredConfirmOpen = false;
            },
            confirmWipeFiltered() {
                if (this.wipeFilteredSubmitting) {
                    return;
                }
                this.wipeFilteredSubmitting = true;
                $wire.wipeFilteredExercises()
                    .catch(() => {})
                    .finally(() => {
                        this.wipeFilteredSubmitting = false;
                    });
            },
            openDeleteByNameModal() {
                $wire.resetDeleteByNameForm();
                this.deleteByNameModalOpen = true;
            },
            closeDeleteByNameModal() {
                if (this.deleteByNameSubmitting) {
                    return;
                }
                this.deleteByNameModalOpen = false;
                $wire.resetDeleteByNameForm();
            },
            submitDeleteByName(formEl) {
                if (this.deleteByNameSubmitting) {
                    return;
                }
                if (formEl && ! formEl.reportValidity()) {
                    return;
                }
                this.deleteByNameSubmitting = true;
                $wire.deleteExerciseByName()
                    .catch(() => {})
                    .finally(() => {
                        this.deleteByNameSubmitting = false;
                    });
            },
        }"
        x-on:close-admin-exercise-import-range-modal.window="importRangeModalOpen = false"
        x-on:close-admin-exercise-wipe-all-modal.window="wipeAllConfirmOpen = false; wipeAllSubmitting = false"
        x-on:close-admin-exercise-wipe-filtered-modal.window="wipeFilteredConfirmOpen = false; wipeFilteredSubmitting = false"
        x-on:close-admin-exercise-delete-by-name-modal.window="deleteByNameModalOpen = false; deleteByNameSubmitting = false"
        x-effect="document.body.style.overflow = (importRangeModalOpen || wipeAllConfirmOpen || wipeFilteredConfirmOpen || deleteByNameModalOpen) ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="Exercise library import"
            subtitle="Queue Excel library imports, attach missing covers, or wipe library rows. Progress updates while this page is open."
        />

        @php
            $exerciseQueueActive = (bool) ($exerciseLibraryQueueProgress['active'] ?? false);
            $exerciseQueuePercent = (int) ($exerciseLibraryQueueProgress['percent'] ?? 0);
            $exerciseQueueProcessed = (int) ($exerciseLibraryQueueProgress['processed'] ?? 0);
            $exerciseQueueTotal = (int) ($exerciseLibraryQueueProgress['total'] ?? 0);
            $exerciseQueueLabel = (string) ($exerciseLibraryQueueProgress['label'] ?? '');
            $busy = $exerciseQueueActive;
        @endphp

        @if ($exerciseQueueActive)
            <div
                class="tm-exercise-import-queue-progress"
                wire:key="exercise-library-queue-progress"
                wire:poll.5s.keep-alive="refreshExerciseLibraryQueueProgress"
                role="status"
                aria-live="polite"
                aria-label="{{ $exerciseQueueLabel }} progress"
            >
                <div class="tm-exercise-import-queue-progress__meta">
                    <span class="tm-exercise-import-queue-progress__label">{{ $exerciseQueueLabel }}</span>
                    <span class="tm-exercise-import-queue-progress__stats">
                        <strong class="tm-exercise-import-queue-progress__percent">{{ $exerciseQueuePercent }}%</strong>
                        @if ($exerciseQueueTotal > 0)
                            — {{ $exerciseQueueProcessed }}/{{ $exerciseQueueTotal }} jobs
                        @endif
                    </span>
                </div>
                <div class="tm-exercise-import-queue-progress__track">
                    <div
                        class="tm-exercise-import-queue-progress__fill tm-exercise-import-queue-progress__fill--active"
                        style="width: {{ $exerciseQueuePercent }}%;"
                    ></div>
                </div>
            </div>
        @endif

        <section class="tm-settings-grid" aria-label="Exercise library import">
            <div class="tm-settings-column">
                <article class="tm-settings-card">
                    <header class="tm-settings-card__head">
                        <h2 class="tm-settings-card__title">Import actions</h2>
                    </header>

                    <div class="tm-settings-card__body">
                        <p class="tm-settings-card__subtitle">
                            Import Admin Library exercises from
                            <code>public/data/exercises/exercises.xlsx</code>
                            and attach matching animated WebP covers. Already imported Excel ids are skipped.
                            Use Attach missing images if covers failed during a prior import.
                        </p>

                        <div class="tm-settings-card__actions">
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
                                x-bind:disabled="importAllSubmitting || importRangeSubmitting || backfillImagesSubmitting || {{ $busy ? 'true' : 'false' }}"
                                x-on:click="submitImportAll()"
                            >
                                <x-loading.busy-button
                                    alpine-busy="importAllSubmitting"
                                    idle-label="Import all"
                                    busy-label="Queuing…"
                                />
                            </button>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                x-bind:disabled="importAllSubmitting || importRangeSubmitting || backfillImagesSubmitting || {{ $busy ? 'true' : 'false' }}"
                                x-on:click="openImportRangeModal()"
                            >
                                <span class="pcd-btn__label">Import range</span>
                            </button>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                x-bind:disabled="importAllSubmitting || importRangeSubmitting || backfillImagesSubmitting || {{ $busy ? 'true' : 'false' }}"
                                x-on:click="submitBackfillImages()"
                            >
                                <x-loading.busy-button
                                    alpine-busy="backfillImagesSubmitting"
                                    idle-label="Attach missing images"
                                    busy-label="Queuing…"
                                />
                            </button>
                        </div>
                    </div>
                </article>

                <article class="tm-settings-card">
                    <header class="tm-settings-card__head">
                        <h2 class="tm-settings-card__title">Delete library</h2>
                    </header>

                    <div class="tm-settings-card__body">
                        <p class="tm-settings-card__subtitle">
                            Remove exercises and their attachments from the database and object storage.
                            Exercises linked to workout sessions are always skipped.
                        </p>

                        <div class="tm-grid">
                            <div class="tm-field">
                                <label for="wipe-active-status" class="tm-label">Status</label>
                                <select
                                    id="wipe-active-status"
                                    class="tm-input"
                                    wire:model.live="formWipeFilters.active_status"
                                >
                                    <option value="">Any</option>
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                            <div class="tm-field">
                                <label for="wipe-body-area" class="tm-label">Body area</label>
                                <select
                                    id="wipe-body-area"
                                    class="tm-input"
                                    wire:model.live="formWipeFilters.body_area"
                                >
                                    <option value="">Any</option>
                                    @foreach ($this->wipeBodyAreaOptions() as $bodyArea)
                                        <option value="{{ $bodyArea }}">{{ \App\Domains\Exercises\Support\ExerciseBodyAreas::label($bodyArea) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="tm-field">
                                <label for="wipe-target-muscle" class="tm-label">Target muscle</label>
                                <select
                                    id="wipe-target-muscle"
                                    class="tm-input"
                                    wire:model.live="formWipeFilters.target_muscle"
                                >
                                    <option value="">Any</option>
                                    @foreach ($this->wipeTargetMuscleOptions() as $muscle)
                                        <option value="{{ $muscle }}">{{ $muscle }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="tm-settings-card__actions">
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
                                x-bind:disabled="{{ $busy ? 'true' : 'false' }}"
                                x-on:click="openWipeAllConfirm()"
                            >
                                <span class="pcd-btn__label">Wipe all</span>
                            </button>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit"
                                x-bind:disabled="{{ $busy ? 'true' : 'false' }}"
                                x-on:click="openWipeFilteredConfirm()"
                            >
                                <span class="pcd-btn__label">Wipe matching filters</span>
                            </button>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                x-bind:disabled="{{ $busy ? 'true' : 'false' }}"
                                x-on:click="openDeleteByNameModal()"
                            >
                                <span class="pcd-btn__label">Delete by name</span>
                            </button>
                        </div>
                    </div>
                </article>
            </div>
        </section>

        <x-form-modal
            title="Import exercise range"
            subtitle="Use Excel exerciseId values (not backend ids). Matching WebP covers are attached automatically."
            alpine-show="importRangeModalOpen"
            wire-reset-method="resetImportRangeForm"
            alpine-close-method="closeImportRangeModal"
            lock-when="importRangeSubmitting"
            dialog-id="admin-exercise-import-range"
        >
            <form
                id="admin-exercise-import-range-form"
                x-on:submit.prevent="submitImportRange($el)"
            >
                <fieldset class="tm-form-body" x-bind:disabled="importRangeSubmitting">
                    <div class="tm-grid">
                        <div class="tm-field">
                            <label for="admin-import-from-source-id" class="tm-label">
                                From exercise id <span class="tm-required">*</span>
                            </label>
                            <input
                                id="admin-import-from-source-id"
                                type="number"
                                min="1"
                                step="1"
                                required
                                inputmode="numeric"
                                class="tm-input @error('formImportRange.from_source_id') is-invalid @enderror"
                                wire:model.blur="formImportRange.from_source_id"
                            />
                            @error('formImportRange.from_source_id')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="tm-field">
                            <label for="admin-import-to-source-id" class="tm-label">
                                To exercise id <span class="tm-required">*</span>
                            </label>
                            <input
                                id="admin-import-to-source-id"
                                type="number"
                                min="1"
                                step="1"
                                required
                                inputmode="numeric"
                                class="tm-input @error('formImportRange.to_source_id') is-invalid @enderror"
                                wire:model.blur="formImportRange.to_source_id"
                            />
                            @error('formImportRange.to_source_id')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </fieldset>

                <div class="tm-footer">
                    <button
                        type="button"
                        class="tm-btn tm-btn--cancel"
                        x-bind:disabled="importRangeSubmitting"
                        x-on:click="closeImportRangeModal()"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="tm-btn tm-btn--primary"
                        x-bind:disabled="importRangeSubmitting"
                    >
                        <x-loading.busy-button
                            alpine-busy="importRangeSubmitting"
                            idle-label="Queue import"
                            busy-label="Queuing…"
                        />
                    </button>
                </div>
            </form>
        </x-form-modal>

        <x-confirm-modal
            title="Wipe all exercises?"
            alpine-show="wipeAllConfirmOpen"
            alpine-close-method="closeWipeAllConfirm"
            lock-when="wipeAllSubmitting"
            dialog-id="admin-exercise-wipe-all"
            variant="alert"
        >
            <p class="tm-confirm-text">
                Queue deletion of
                <strong x-text="wipeAllCount"></strong>
                exercise(s) that are not linked to sessions, including their images in storage.
                This cannot be undone.
            </p>
            <x-slot:footer>
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="wipeAllSubmitting"
                    x-on:click="closeWipeAllConfirm()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--danger"
                    x-bind:disabled="wipeAllSubmitting"
                    x-on:click="confirmWipeAll()"
                >
                    <x-loading.busy-button
                        alpine-busy="wipeAllSubmitting"
                        idle-label="Wipe all"
                        busy-label="Queuing…"
                    />
                </button>
            </x-slot:footer>
        </x-confirm-modal>

        <x-confirm-modal
            title="Wipe matching exercises?"
            alpine-show="wipeFilteredConfirmOpen"
            alpine-close-method="closeWipeFilteredConfirm"
            lock-when="wipeFilteredSubmitting"
            dialog-id="admin-exercise-wipe-filtered"
            variant="alert"
        >
            <p class="tm-confirm-text">
                Queue deletion of
                <strong x-text="wipeFilteredCount"></strong>
                exercise(s) matching your status / body area / target muscle filters
                (session-linked rows stay). Attachments are removed from storage.
            </p>
            <x-slot:footer>
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="wipeFilteredSubmitting"
                    x-on:click="closeWipeFilteredConfirm()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--danger"
                    x-bind:disabled="wipeFilteredSubmitting"
                    x-on:click="confirmWipeFiltered()"
                >
                    <x-loading.busy-button
                        alpine-busy="wipeFilteredSubmitting"
                        idle-label="Wipe matching"
                        busy-label="Queuing…"
                    />
                </button>
            </x-slot:footer>
        </x-confirm-modal>

        <x-form-modal
            title="Delete exercise by name"
            subtitle="Search and pick one exercise. Session-linked exercises are not listed."
            alpine-show="deleteByNameModalOpen"
            wire-reset-method="resetDeleteByNameForm"
            alpine-close-method="closeDeleteByNameModal"
            lock-when="deleteByNameSubmitting"
            dialog-id="admin-exercise-delete-by-name"
        >
            <form x-on:submit.prevent="submitDeleteByName($el)">
                <fieldset class="tm-form-body" x-bind:disabled="deleteByNameSubmitting">
                    <div class="tm-field tm-field--full">
                        <label for="admin-delete-by-name-search" class="tm-label">Search</label>
                        <input
                            id="admin-delete-by-name-search"
                            type="search"
                            class="tm-input"
                            placeholder="Type at least 2 characters…"
                            autocomplete="off"
                            wire:model.live.debounce.300ms="deleteByNameSearch"
                        />
                    </div>
                    <div class="tm-field tm-field--full">
                        <label for="admin-delete-by-name-select" class="tm-label">
                            Exercise <span class="tm-required">*</span>
                        </label>
                        <select
                            id="admin-delete-by-name-select"
                            class="tm-input @error('deleteByNameExerciseId') is-invalid @enderror"
                            required
                            wire:model="deleteByNameExerciseId"
                        >
                            <option value="">— Select exercise —</option>
                            @foreach ($deleteByNameOptions as $option)
                                <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                            @endforeach
                        </select>
                        @error('deleteByNameExerciseId')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </fieldset>

                <div class="tm-footer">
                    <button
                        type="button"
                        class="tm-btn tm-btn--cancel"
                        x-bind:disabled="deleteByNameSubmitting"
                        x-on:click="closeDeleteByNameModal()"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="tm-btn tm-btn--danger"
                        x-bind:disabled="deleteByNameSubmitting"
                    >
                        <x-loading.busy-button
                            alpine-busy="deleteByNameSubmitting"
                            idle-label="Delete exercise"
                            busy-label="Deleting…"
                        />
                    </button>
                </div>
            </form>
        </x-form-modal>
    </div>
</x-filament::page>
