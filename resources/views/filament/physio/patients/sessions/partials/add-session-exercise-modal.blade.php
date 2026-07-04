<x-form-modal
    title="Add exercise"
    subtitle="Assign an exercise to this session."
    alpine-show="createExerciseModalOpen"
    wire-reset-method="resetCreateExerciseForm"
    lock-when="createExerciseSubmitting"
    dialog-id="add-session-exercise"
>
    <form
        x-on:submit.prevent="
            if (createExerciseSubmitting) return;
            if (! $el.reportValidity()) return;
            createExerciseSubmitting = true;
            $wire.saveExercise().finally(() => { createExerciseSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="createExerciseSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Exercise details</p>
                <p class="tm-hint">At least one of sets, reps, or duration is required.</p>

                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="session-exercise-select" class="tm-label">
                            Exercise <span class="tm-required">*</span>
                        </label>
                        <select
                            id="session-exercise-select"
                            required
                            wire:model.blur="exerciseForm_exercise_id"
                            class="tm-input @error('exerciseForm_exercise_id') is-invalid @enderror"
                        >
                            <option value="">— Select exercise —</option>
                            @foreach ($availableExercisesForCreate as $availEx)
                                <option value="{{ $availEx->id }}">{{ $availEx->name }}</option>
                            @endforeach
                        </select>
                        @error('exerciseForm_exercise_id')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-exercise-sets" class="tm-label">Sets</label>
                        <input
                            id="session-exercise-sets"
                            type="number"
                            min="1"
                            max="20"
                            wire:model.blur="exerciseForm_sets"
                            class="tm-input @error('exerciseForm_sets') is-invalid @enderror"
                            placeholder="e.g. 3"
                        />
                        @error('exerciseForm_sets')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-exercise-reps" class="tm-label">Reps</label>
                        <input
                            id="session-exercise-reps"
                            type="number"
                            min="1"
                            max="500"
                            wire:model.blur="exerciseForm_reps"
                            class="tm-input @error('exerciseForm_reps') is-invalid @enderror"
                            placeholder="e.g. 12"
                        />
                        @error('exerciseForm_reps')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-exercise-duration" class="tm-label">Duration (sec)</label>
                        <input
                            id="session-exercise-duration"
                            type="number"
                            min="1"
                            max="86400"
                            wire:model.blur="exerciseForm_duration_seconds"
                            class="tm-input @error('exerciseForm_duration_seconds') is-invalid @enderror"
                            placeholder="e.g. 60"
                        />
                        @error('exerciseForm_duration_seconds')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-exercise-weight" class="tm-label">Weight (kg)</label>
                        <input
                            id="session-exercise-weight"
                            type="number"
                            min="0"
                            max="1000"
                            step="0.5"
                            wire:model.blur="exerciseForm_weight"
                            class="tm-input @error('exerciseForm_weight') is-invalid @enderror"
                            placeholder="e.g. 5"
                        />
                        @error('exerciseForm_weight')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="session-exercise-equipment" class="tm-label">Equipment</label>
                        <input
                            id="session-exercise-equipment"
                            type="text"
                            maxlength="255"
                            wire:model.blur="exerciseForm_equipment"
                            class="tm-input @error('exerciseForm_equipment') is-invalid @enderror"
                            placeholder="e.g. Resistance band"
                        />
                        @error('exerciseForm_equipment')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="session-exercise-notes" class="tm-label">Notes</label>
                        <textarea
                            id="session-exercise-notes"
                            rows="3"
                            maxlength="1000"
                            wire:model.blur="exerciseForm_notes"
                            class="tm-input @error('exerciseForm_notes') is-invalid @enderror"
                            placeholder="Session-specific notes for this exercise…"
                        ></textarea>
                        @error('exerciseForm_notes')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="createExerciseSubmitting"
                x-on:click="if (!createExerciseSubmitting) { createExerciseModalOpen = false; $wire.resetCreateExerciseForm(); }"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="createExerciseSubmitting">
                <x-loading.busy-button alpine-busy="createExerciseSubmitting" idle-label="Add exercise" busy-label="Adding…" />
            </button>
        </div>
    </form>
</x-form-modal>
