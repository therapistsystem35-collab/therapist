<x-form-modal
    title="Add exercise"
    subtitle="Assign an exercise to this session."
    alpine-show="createExerciseModalOpen"
    alpine-close-method="addExerciseDraftAccidentalClose($wire)"
    lock-when="createExerciseSubmitting"
    dialog-id="add-session-exercise"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (createExerciseSubmitting) return;
            if (! $el.reportValidity()) return;
            createExerciseSubmitting = true;
            $wire.saveExercise().finally(() => { createExerciseSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="addExercise" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="createExerciseSubmitting"
            x-on:input.debounce.400ms="addExerciseDraftQueueSave($wire)"
            x-on:change="addExerciseDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Exercise details</p>

                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="session-exercise-select" class="tm-label">
                            Exercise <span class="tm-required">*</span>
                        </label>
                        <div
                            class="at-template-combobox"
                            wire:key="session-exercise-combobox-{{ md5(json_encode($availableExercisesForCreate->pluck('id')->all())) }}"
                            x-data="{
                                open: false,
                                query: '',
                                searching: false,
                                selectedId: @entangle('exerciseForm_exercise_id').live,
                                options: @js($availableExercisesForCreate->map(fn ($exercise) => [
                                    'id' => (int) $exercise->id,
                                    'name' => (string) $exercise->name,
                                ])->values()->all()),
                                get selected() {
                                    return this.options.find((row) => Number(row.id) === Number(this.selectedId)) || null;
                                },
                                matches() {
                                    return this.options;
                                },
                                select(row) {
                                    this.selectedId = Number(row.id);
                                    this.open = false;
                                    this.query = '';
                                },
                                resetIfMissing() {
                                    if (this.selectedId === null || this.selected !== null) {
                                        return;
                                    }

                                    this.selectedId = null;
                                },
                                refreshOptions() {
                                    const q = this.query;
                                    this.searching = true;
                                    this.$wire.searchSessionExerciseOptions(q).then((rows) => {
                                        this.options = Array.isArray(rows) ? rows : [];
                                        this.searching = false;
                                        this.resetIfMissing();
                                    }).catch(() => {
                                        this.searching = false;
                                    });
                                },
                            }"
                            x-init="resetIfMissing()"
                            x-on:keydown.escape.window="open = false"
                            x-on:click.outside="open = false"
                        >
                            <input
                                id="session-exercise-select"
                                type="text"
                                class="sr-only"
                                tabindex="-1"
                                required
                                autocomplete="off"
                                x-bind:value="selectedId ? String(selectedId) : ''"
                                x-on:focus="open = true; $nextTick(() => $refs.exerciseQuery?.focus())"
                            >

                            <button
                                type="button"
                                class="at-template-combobox__trigger tm-input @error('exerciseForm_exercise_id') is-invalid @enderror"
                                x-bind:class="{ 'at-template-combobox__trigger--open': open }"
                                x-on:click="open = !open; if (open) { $nextTick(() => $refs.exerciseQuery?.focus()) }"
                                x-bind:aria-expanded="open.toString()"
                                aria-haspopup="listbox"
                                aria-labelledby="session-exercise-select"
                            >
                                <span
                                    class="at-template-combobox__value"
                                    x-bind:class="{ 'at-template-combobox__value--placeholder': selected === null }"
                                    x-text="selected ? selected.name : '— Select exercise —'"
                                ></span>
                                <x-ui.icon name="chevron-right" class="at-template-combobox__chevron" />
                            </button>

                            <div
                                class="at-template-combobox__panel"
                                x-show="open"
                                x-cloak
                                x-transition.opacity.duration.120ms
                                role="listbox"
                                aria-labelledby="session-exercise-select"
                            >
                                <div class="at-template-combobox__search">
                                    <input
                                        type="search"
                                        class="tm-input at-template-combobox__search-input"
                                        placeholder="Search exercises by name…"
                                        autocomplete="off"
                                        x-ref="exerciseQuery"
                                        x-model="query"
                                        x-on:input.debounce.300ms="refreshOptions()"
                                        x-on:keydown.escape.stop="open = false"
                                    />
                                </div>

                                <ul class="at-template-combobox__list">
                                    <template x-for="row in matches()" :key="row.id">
                                        <li>
                                            <button
                                                type="button"
                                                class="at-template-combobox__option"
                                                role="option"
                                                x-on:click="select(row)"
                                            >
                                                <span class="at-template-combobox__option-name" x-text="row.name"></span>
                                            </button>
                                        </li>
                                    </template>
                                </ul>

                                <p
                                    class="at-template-combobox__empty"
                                    x-show="!searching && matches().length === 0"
                                    x-cloak
                                >
                                    No exercises match that name.
                                </p>
                                <div class="px-3 pb-3" x-show="!searching && matches().length === 0" x-cloak>
                                    <button
                                        type="button"
                                        class="tm-btn tm-btn--ghost w-full"
                                        x-on:click="createExerciseModalOpen = false; openNewExerciseModal()"
                                    >
                                        Create exercise
                                    </button>
                                </div>
                            </div>
                        </div>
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
                x-on:click="if (!createExerciseSubmitting) addExerciseDraftCancel($wire)"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="createExerciseSubmitting">
                <x-loading.busy-button alpine-busy="createExerciseSubmitting" idle-label="Add exercise" busy-label="Adding…" />
            </button>
        </div>
    </form>
</x-form-modal>
