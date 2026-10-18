<x-form-modal
    title="Add exercise"
    subtitle="Assign an exercise to this session."
    alpine-show="createExerciseModalOpen"
    alpine-close-method="addExerciseDraftAccidentalClose($wire)"
    lock-when="createExerciseSubmitting"
    dialog-id="add-session-exercise"
    dirty-key="case.add-session-exercise"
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
                            The Exercise field is one control. Search, the body area / muscle
                            filters, the list and its count all live inside the dropdown, so
                            finding an exercise never looks like extra form fields to fill.

                            One Alpine root (wire:ignore) owns filters + search + list, so they
                            share one request sequence. The @error block below stays outside it
                            so validation messages re-render.

                            The selection (selectedId + label + meta) is kept apart from the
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
                                activeIndex: -1,
                                limit: @js(\App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal::EXERCISE_PICKER_LIMIT),
                                bodyArea: '',
                                targetMuscle: '',
                                keepFiltersOnClose: false,
                                filterOptions: @js($exercisePickerFilters->toArray()),
                                selectedId: @entangle('exerciseForm_exercise_id').live,
                                selectedLabel: null,
                                selectedMeta: '',
                                options: @js($this->exercisePickerRows()),
                                init() {
                                    this.syncSelectedLabel();
                                    this.$watch('selectedId', () => this.syncSelectedLabel());
                                    this.$watch('options', () => { this.activeIndex = -1; });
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
                                get activeFilterSummary() {
                                    const label = (list, value) => (list.find((option) => option.value === value) || {}).label || '';

                                    return [
                                        this.bodyArea !== '' ? label(this.filterOptions.bodyAreas, this.bodyArea) : '',
                                        this.targetMuscle !== '' ? label(this.muscleOptions, this.targetMuscle) : '',
                                    ].filter(Boolean).join(' · ');
                                },
                                get resultSummary() {
                                    const n = this.options.length;
                                    if (n >= this.limit) {
                                        return 'Showing first ' + this.limit + ' · search or filter to narrow';
                                    }

                                    return n === 1 ? '1 exercise' : n + ' exercises';
                                },
                                optionId(row) {
                                    return 'session-exercise-option-' + row.id;
                                },
                                openPanel() {
                                    this.open = true;
                                    this.$nextTick(() => this.$refs.exerciseQuery?.focus());
                                },
                                moveActive(step) {
                                    const count = this.options.length;
                                    if (count === 0) {
                                        return;
                                    }
                                    this.open = true;
                                    this.activeIndex = this.activeIndex < 0
                                        ? (step > 0 ? 0 : count - 1)
                                        : (this.activeIndex + step + count) % count;
                                    const row = this.options[this.activeIndex];
                                    this.$nextTick(() => document.getElementById(this.optionId(row))?.scrollIntoView({ block: 'nearest' }));
                                },
                                selectActive() {
                                    const row = this.options[this.activeIndex];
                                    if (row) {
                                        this.select(row);
                                    }
                                },
                                select(row) {
                                    this.cancelPendingSearch();
                                    this.selectedLabel = String(row.name);
                                    this.selectedMeta = String(row.meta || '');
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
                                        this.selectedMeta = '';

                                        return;
                                    }

                                    const id = Number(this.selectedId);
                                    const row = this.options.find((option) => Number(option.id) === id);
                                    if (row) {
                                        this.selectedLabel = String(row.name);
                                        this.selectedMeta = String(row.meta || '');

                                        return;
                                    }

                                    // Draft restore or create-exercise cascade: the id can sit
                                    // outside the current option list, so ask the server.
                                    this.selectedLabel = null;
                                    this.selectedMeta = '';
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
                            <div class="at-exercise-finder__label-row">
                                <label for="session-exercise-select" class="tm-label">
                                    Exercise <span class="tm-required">*</span>
                                </label>
                                <span
                                    class="at-exercise-finder__tag"
                                    x-show="hasActiveFilters && ! open"
                                    x-cloak
                                    x-bind:title="'List filtered by ' + activeFilterSummary"
                                >
                                    Filtered: <span x-text="activeFilterSummary"></span>
                                </span>
                            </div>

                            <div class="at-template-combobox">
                                <input
                                    id="session-exercise-select"
                                    type="text"
                                    class="sr-only"
                                    tabindex="-1"
                                    required
                                    autocomplete="off"
                                    x-bind:value="selectedId ? String(selectedId) : ''"
                                    x-on:focus="openPanel()"
                                >

                                <button
                                    type="button"
                                    class="at-template-combobox__trigger tm-input"
                                    x-bind:class="{ 'at-template-combobox__trigger--open': open }"
                                    x-on:click="open ? (open = false) : openPanel()"
                                    x-on:keydown.arrow-down.prevent="openPanel()"
                                    x-bind:aria-expanded="open.toString()"
                                    aria-haspopup="listbox"
                                    aria-controls="session-exercise-listbox"
                                    aria-labelledby="session-exercise-select"
                                >
                                    <span class="at-exercise-finder__value">
                                        <span
                                            class="at-template-combobox__value"
                                            x-bind:class="{ 'at-template-combobox__value--placeholder': selected === null }"
                                            x-text="selected ? selected.name : '— Select exercise —'"
                                        ></span>
                                        <span class="at-exercise-finder__value-meta" x-show="selected && selectedMeta" x-text="selectedMeta"></span>
                                    </span>
                                    <x-ui.icon name="chevron-right" class="at-template-combobox__chevron" />
                                </button>

                                <div
                                    class="at-template-combobox__panel"
                                    x-show="open"
                                    x-cloak
                                    x-transition.opacity.duration.120ms
                                >
                                    <div class="at-template-combobox__search">
                                        <input
                                            type="search"
                                            class="tm-input at-template-combobox__search-input"
                                            placeholder="Search exercises by name…"
                                            autocomplete="off"
                                            role="combobox"
                                            aria-label="Search exercises"
                                            aria-autocomplete="list"
                                            aria-controls="session-exercise-listbox"
                                            x-bind:aria-expanded="open.toString()"
                                            x-bind:aria-activedescendant="options[activeIndex] ? optionId(options[activeIndex]) : null"
                                            x-ref="exerciseQuery"
                                            x-model="query"
                                            x-on:input="queueSearch()"
                                            x-on:keydown.arrow-down.prevent="moveActive(1)"
                                            x-on:keydown.arrow-up.prevent="moveActive(-1)"
                                            x-on:keydown.enter.prevent="selectActive()"
                                            x-on:keydown.escape.stop="open = false"
                                        />

                                        @if ($exercisePickerFilters->isUseful())
                                        <div class="at-exercise-finder__chips" role="group" aria-label="Filter exercises">
                                            <div
                                                class="at-exercise-finder__chip"
                                                x-bind:class="{ 'at-exercise-finder__chip--active': bodyArea !== '' }"
                                            >
                                                <select
                                                    id="session-exercise-filter-body-area"
                                                    class="at-exercise-finder__chip-select"
                                                    aria-label="Filter by body area"
                                                    x-bind:value="bodyArea"
                                                    x-on:change="setBodyArea($event.target.value)"
                                                    x-on:keydown.escape.stop="open = false"
                                                >
                                                    <option value="">Any body area</option>
                                                    <template x-for="option in filterOptions.bodyAreas" :key="option.value">
                                                        <option x-bind:value="option.value" x-text="option.label" x-bind:selected="option.value === bodyArea"></option>
                                                    </template>
                                                </select>
                                                <button
                                                    type="button"
                                                    class="at-exercise-finder__chip-clear"
                                                    aria-label="Remove body area filter"
                                                    x-show="bodyArea !== ''"
                                                    x-cloak
                                                    x-on:click="setBodyArea('')"
                                                >&times;</button>
                                            </div>

                                            <div
                                                class="at-exercise-finder__chip"
                                                x-bind:class="{ 'at-exercise-finder__chip--active': targetMuscle !== '' }"
                                            >
                                                <select
                                                    id="session-exercise-filter-muscle"
                                                    class="at-exercise-finder__chip-select"
                                                    aria-label="Filter by muscle"
                                                    x-bind:value="targetMuscle"
                                                    x-on:change="setTargetMuscle($event.target.value)"
                                                    x-on:keydown.escape.stop="open = false"
                                                >
                                                    <option value="">Any muscle</option>
                                                    <template x-for="option in muscleOptions" :key="option.value">
                                                        <option x-bind:value="option.value" x-text="option.label" x-bind:selected="option.value === targetMuscle"></option>
                                                    </template>
                                                </select>
                                                <button
                                                    type="button"
                                                    class="at-exercise-finder__chip-clear"
                                                    aria-label="Remove muscle filter"
                                                    x-show="targetMuscle !== ''"
                                                    x-cloak
                                                    x-on:click="setTargetMuscle('')"
                                                >&times;</button>
                                            </div>

                                            <button
                                                type="button"
                                                class="at-exercise-finder__clear"
                                                x-show="hasActiveFilters"
                                                x-cloak
                                                x-on:click="clearFilters()"
                                            >
                                                Clear
                                            </button>
                                        </div>
                                        @endif
                                    </div>

                                    <ul
                                        id="session-exercise-listbox"
                                        class="at-template-combobox__list"
                                        role="listbox"
                                        aria-label="Exercises"
                                        x-bind:class="{ 'at-exercise-finder__list--loading': searching }"
                                        x-bind:aria-busy="searching.toString()"
                                        x-show="options.length > 0"
                                    >
                                        <template x-for="(row, index) in options" :key="row.id">
                                            <li role="presentation">
                                                <button
                                                    type="button"
                                                    tabindex="-1"
                                                    class="at-template-combobox__option"
                                                    role="option"
                                                    x-bind:id="optionId(row)"
                                                    x-bind:class="{ 'at-exercise-finder__option--active': index === activeIndex }"
                                                    x-bind:aria-selected="(Number(selectedId) === Number(row.id)).toString()"
                                                    x-on:mouseenter="activeIndex = index"
                                                    x-on:click="select(row)"
                                                >
                                                    <span class="at-template-combobox__option-name" x-text="row.name"></span>
                                                    <span class="at-exercise-finder__option-meta" x-show="row.meta" x-text="row.meta"></span>
                                                </button>
                                            </li>
                                        </template>
                                    </ul>

                                    <p
                                        class="at-exercise-finder__count"
                                        aria-live="polite"
                                        x-show="options.length > 0"
                                        x-text="resultSummary"
                                    ></p>

                                    <p
                                        class="at-template-combobox__empty"
                                        x-show="!searching && options.length === 0"
                                        x-cloak
                                        x-text="hasActiveFilters ? 'No exercises match these filters.' : 'No exercises match that name.'"
                                    ></p>
                                    <div class="px-3 pb-3" x-show="!searching && options.length === 0" x-cloak>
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

                    <div class="tm-field">
                        <label for="session-exercise-times-per-day" class="tm-label">Times per day</label>
                        <input
                            id="session-exercise-times-per-day"
                            type="number"
                            min="1"
                            max="10"
                            wire:model.blur="exerciseForm_times_per_day"
                            class="tm-input @error('exerciseForm_times_per_day') is-invalid @enderror"
                            placeholder="e.g. 2"
                        />
                        @error('exerciseForm_times_per_day')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-exercise-days-per-week" class="tm-label">Days per week</label>
                        <input
                            id="session-exercise-days-per-week"
                            type="number"
                            min="1"
                            max="7"
                            wire:model.blur="exerciseForm_days_per_week"
                            class="tm-input @error('exerciseForm_days_per_week') is-invalid @enderror"
                            placeholder="e.g. 5"
                        />
                        @error('exerciseForm_days_per_week')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-exercise-side" class="tm-label">Side</label>
                        <select
                            id="session-exercise-side"
                            wire:model.blur="exerciseForm_side"
                            class="tm-input @error('exerciseForm_side') is-invalid @enderror"
                        >
                            <option value="">Not set</option>
                            @foreach (\App\Domains\Sessions\Enums\ExerciseSide::cases() as $side)
                                <option value="{{ $side->value }}">{{ $side->label() }}</option>
                            @endforeach
                        </select>
                        @error('exerciseForm_side')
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
