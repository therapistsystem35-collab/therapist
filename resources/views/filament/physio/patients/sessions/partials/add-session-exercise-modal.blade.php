<x-form-modal
    title="Add exercise"
    subtitle="Assign an exercise to this session."
    alpine-show="createExerciseModalOpen"
    alpine-close-method="addExerciseDraftAccidentalClose($wire)"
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
                    @php
                        $exercisePickerFilters = $this->exercisePickerFilterOptions;
                    @endphp
                    <div class="tm-field tm-field--full">
                        {{--
                            One Alpine root (wire:ignore) owns the "Find by" filters and the
                            combobox, so a filter change, the search box and the option list
                            share one request sequence. The @error block below stays outside
                            it so validation messages re-render.

                            The selection (selectedId + its label) is kept apart from the
                            option list: a search or filter result that does not contain the
                            selected exercise must never clear it.

                            Filters survive a successful save (the save closes the modal via
                            close-add-session-exercise-modal) so several exercises from one
                            area can be added in a row; any other close resets them.
                        --}}
                        <div
                            class="at-exercise-finder"
                            wire:ignore
                            x-data="{
                                open: false,
                                query: '',
                                searching: false,
                                searchTimer: null,
                                searchSeq: 0,
                                limit: @js(\App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal::EXERCISE_PICKER_LIMIT),
                                bodyArea: '',
                                targetMuscle: '',
                                keepFiltersOnClose: false,
                                filterOptions: @js($exercisePickerFilters->toArray()),
                                selectedId: @entangle('exerciseForm_exercise_id').live,
                                selectedLabel: null,
                                options: @js($this->exercisePickerRows()),
                                init() {
                                    this.syncSelectedLabel();
                                    this.$watch('selectedId', () => this.syncSelectedLabel());
                                    this.$watch('createExerciseModalOpen', (isOpen) => {
                                        if (isOpen) {
                                            return;
                                        }
                                        if (this.keepFiltersOnClose) {
                                            this.keepFiltersOnClose = false;

                                            return;
                                        }
                                        this.resetFiltersOnClose();
                                    });
                                },
                                get selected() {
                                    if (this.selectedId === null || this.selectedLabel === null) {
                                        return null;
                                    }

                                    return { id: Number(this.selectedId), name: this.selectedLabel };
                                },
                                get hasActiveFilters() {
                                    return this.bodyArea !== '' || this.targetMuscle !== '';
                                },
                                get muscleOptions() {
                                    if (this.bodyArea === '') {
                                        return this.filterOptions.muscles;
                                    }

                                    return this.filterOptions.musclesByBodyArea[this.bodyArea] || [];
                                },
                                get resultSummary() {
                                    const n = this.options.length;
                                    if (n === 0) {
                                        return 'No matching exercises';
                                    }
                                    if (n >= this.limit) {
                                        return 'First ' + this.limit + ' shown · narrow to see more';
                                    }

                                    return n === 1 ? '1 exercise' : n + ' exercises';
                                },
                                matches() {
                                    return this.options;
                                },
                                select(row) {
                                    this.cancelPendingSearch();
                                    this.selectedLabel = String(row.name);
                                    this.selectedId = Number(row.id);
                                    this.open = false;
                                    this.query = '';
                                },
                                setBodyArea(value) {
                                    this.bodyArea = value;
                                    if (! this.muscleOptions.some((option) => option.value === this.targetMuscle)) {
                                        this.targetMuscle = '';
                                    }
                                    this.applyFilters();
                                },
                                setTargetMuscle(value) {
                                    this.targetMuscle = value;
                                    this.applyFilters();
                                },
                                clearFilters() {
                                    this.bodyArea = '';
                                    this.targetMuscle = '';
                                    this.applyFilters();
                                },
                                applyFilters() {
                                    this.cancelPendingSearch();
                                    this.loadOptions(this.query);
                                    this.open = true;
                                },
                                resetFiltersOnClose() {
                                    if (! this.hasActiveFilters && this.query === '') {
                                        return;
                                    }
                                    this.cancelPendingSearch();
                                    this.bodyArea = '';
                                    this.targetMuscle = '';
                                    this.query = '';
                                    const seq = ++this.searchSeq;
                                    this.$wire.resetExercisePickerFilters().then((rows) => {
                                        if (seq === this.searchSeq) {
                                            this.options = Array.isArray(rows) ? rows : [];
                                        }
                                    });
                                },
                                syncSelectedLabel() {
                                    if (this.selectedId === null) {
                                        this.selectedLabel = null;

                                        return;
                                    }

                                    const id = Number(this.selectedId);
                                    const row = this.options.find((option) => Number(option.id) === id);
                                    if (row) {
                                        this.selectedLabel = String(row.name);

                                        return;
                                    }

                                    // Draft restore or create-exercise cascade: the id can sit
                                    // outside the current option list, so ask the server.
                                    this.selectedLabel = null;
                                    this.$wire.sessionExerciseOptionLabel(id).then((name) => {
                                        if (Number(this.selectedId) === id && typeof name === 'string') {
                                            this.selectedLabel = name;
                                        }
                                    });
                                },
                                cancelPendingSearch() {
                                    window.clearTimeout(this.searchTimer);
                                    this.searchTimer = null;
                                    this.searchSeq += 1;
                                    this.searching = false;
                                },
                                queueSearch() {
                                    window.clearTimeout(this.searchTimer);
                                    const q = this.query;
                                    this.searchTimer = window.setTimeout(() => this.loadOptions(q), 300);
                                },
                                loadOptions(q) {
                                    this.searchTimer = null;
                                    const seq = ++this.searchSeq;
                                    this.searching = true;
                                    this.$wire.searchSessionExerciseOptions(q, this.bodyArea, this.targetMuscle).then((rows) => {
                                        if (seq !== this.searchSeq) {
                                            return;
                                        }
                                        this.options = Array.isArray(rows) ? rows : [];
                                        this.searching = false;
                                    }).catch(() => {
                                        if (seq === this.searchSeq) {
                                            this.searching = false;
                                        }
                                    });
                                },
                            }"
                            x-on:keydown.escape.window="open = false"
                            x-on:click.outside="open = false"
                            x-on:session-exercises-changed.window="cancelPendingSearch(); query = ''; loadOptions('')"
                            x-on:close-add-session-exercise-modal.window="keepFiltersOnClose = true"
                        >
                            @if ($exercisePickerFilters->isUseful())
                            <div
                                class="at-exercise-finder__filters"
                                role="group"
                                aria-labelledby="session-exercise-finder-title"
                                aria-describedby="session-exercise-finder-hint"
                                x-bind:class="{ 'at-exercise-finder__filters--active': hasActiveFilters }"
                            >
                                <div class="at-exercise-finder__head">
                                    <p id="session-exercise-finder-title" class="at-exercise-finder__title">Find by</p>
                                    <p id="session-exercise-finder-hint" class="at-exercise-finder__hint">Optional. Narrows the exercise list below.</p>
                                </div>

                                <div class="at-exercise-finder__row">
                                    <div class="at-exercise-finder__field">
                                        <label for="session-exercise-filter-body-area" class="tm-label">Body area</label>
                                        <select
                                            id="session-exercise-filter-body-area"
                                            class="tm-input at-exercise-finder__select"
                                            x-bind:class="{ 'at-exercise-finder__select--active': bodyArea !== '' }"
                                            x-bind:value="bodyArea"
                                            x-on:change="setBodyArea($event.target.value)"
                                        >
                                            <option value="">All body areas</option>
                                            <template x-for="option in filterOptions.bodyAreas" :key="option.value">
                                                <option x-bind:value="option.value" x-text="option.label" x-bind:selected="option.value === bodyArea"></option>
                                            </template>
                                        </select>
                                    </div>

                                    <div class="at-exercise-finder__field">
                                        <label for="session-exercise-filter-muscle" class="tm-label">Muscle</label>
                                        <select
                                            id="session-exercise-filter-muscle"
                                            class="tm-input at-exercise-finder__select"
                                            x-bind:class="{ 'at-exercise-finder__select--active': targetMuscle !== '' }"
                                            x-bind:value="targetMuscle"
                                            x-on:change="setTargetMuscle($event.target.value)"
                                        >
                                            <option value="">All muscles</option>
                                            <template x-for="option in muscleOptions" :key="option.value">
                                                <option x-bind:value="option.value" x-text="option.label" x-bind:selected="option.value === targetMuscle"></option>
                                            </template>
                                        </select>
                                    </div>
                                </div>

                                <div class="at-exercise-finder__foot">
                                    <p class="at-exercise-finder__count" aria-live="polite" x-text="resultSummary"></p>
                                    <button
                                        type="button"
                                        class="at-exercise-finder__clear"
                                        x-show="hasActiveFilters"
                                        x-cloak
                                        x-on:click="clearFilters()"
                                    >
                                        Clear filters
                                    </button>
                                </div>
                            </div>
                            @endif

                            <label for="session-exercise-select" class="tm-label at-exercise-finder__label">
                                Exercise <span class="tm-required">*</span>
                            </label>

                            <div class="at-template-combobox">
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
                                    class="at-template-combobox__trigger tm-input"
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
                                            x-on:input="queueSearch()"
                                            x-on:keydown.enter.prevent
                                            x-on:keydown.escape.stop="open = false"
                                        />
                                    </div>

                                    <ul
                                        class="at-template-combobox__list"
                                        x-bind:class="{ 'at-exercise-finder__list--loading': searching }"
                                        x-bind:aria-busy="searching.toString()"
                                    >
                                        <template x-for="row in matches()" :key="row.id">
                                            <li>
                                                <button
                                                    type="button"
                                                    class="at-template-combobox__option"
                                                    role="option"
                                                    x-on:click="select(row)"
                                                >
                                                    <span class="at-template-combobox__option-name" x-text="row.name"></span>
                                                    <span class="at-exercise-finder__option-meta" x-show="row.meta" x-text="row.meta"></span>
                                                </button>
                                            </li>
                                        </template>
                                    </ul>

                                    <p
                                        class="at-template-combobox__empty"
                                        x-show="!searching && matches().length === 0"
                                        x-cloak
                                        x-text="hasActiveFilters ? 'No exercises match these filters.' : 'No exercises match that name.'"
                                    ></p>
                                    <div class="px-3 pb-3" x-show="!searching && matches().length === 0" x-cloak>
                                        <button
                                            type="button"
                                            class="tm-btn tm-btn--ghost w-full"
                                            x-show="hasActiveFilters"
                                            x-on:click="clearFilters()"
                                        >
                                            Clear filters
                                        </button>
                                        <button
                                            type="button"
                                            class="tm-btn tm-btn--ghost w-full"
                                            x-show="! hasActiveFilters"
                                            x-on:click="createExerciseModalOpen = false; openNewExerciseModal()"
                                        >
                                            Create exercise
                                        </button>
                                    </div>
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
