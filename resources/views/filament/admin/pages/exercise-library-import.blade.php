<x-filament::page>
    <div
        class="tm-settings-page"
        x-data="{
            importAllSubmitting: false,
            importRangeModalOpen: false,
            importRangeSubmitting: false,
            backfillImagesSubmitting: false,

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
        }"
        x-on:close-admin-exercise-import-range-modal.window="importRangeModalOpen = false"
        x-effect="document.body.style.overflow = importRangeModalOpen ? 'hidden' : ''"
    >
        <x-ui.admin-page-header
            title="Exercise library import"
            subtitle="Queue Excel library imports and attach missing animated WebP covers. Progress updates while this page is open."
        />

        @php
            $exerciseQueueActive = (bool) ($exerciseLibraryQueueProgress['active'] ?? false);
            $exerciseQueuePercent = (int) ($exerciseLibraryQueueProgress['percent'] ?? 0);
            $exerciseQueueProcessed = (int) ($exerciseLibraryQueueProgress['processed'] ?? 0);
            $exerciseQueueTotal = (int) ($exerciseLibraryQueueProgress['total'] ?? 0);
            $exerciseQueueLabel = (string) ($exerciseLibraryQueueProgress['label'] ?? '');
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
                                x-bind:disabled="importAllSubmitting || importRangeSubmitting || backfillImagesSubmitting || {{ $exerciseQueueActive ? 'true' : 'false' }}"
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
                                x-bind:disabled="importAllSubmitting || importRangeSubmitting || backfillImagesSubmitting || {{ $exerciseQueueActive ? 'true' : 'false' }}"
                                x-on:click="openImportRangeModal()"
                            >
                                <span class="pcd-btn__label">Import range</span>
                            </button>
                            <button
                                type="button"
                                class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
                                x-bind:disabled="importAllSubmitting || importRangeSubmitting || backfillImagesSubmitting || {{ $exerciseQueueActive ? 'true' : 'false' }}"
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
    </div>
</x-filament::page>
