window.physioExercisesPage = function (options) {
    options = options || {};

    /** Visible rows per page; filters run on full in-memory list, slice is client-only */
    var EXERCISE_PAGE_SIZE = 40;

    /** Hard cap on how many cards render at once (extras stay in memory, not shown). */
    var EXERCISE_MAX_VISIBLE = 500;

    var LIMITS = {
        nameMax: 255,
        descMax: 5000,
        instructionsMax: 65000,
        targetMunscleMax: 255,
        equipmentNeededMax: 255,
    };

    function resolveWire(component) {
        if (component.$wire) {
            return component.$wire;
        }
        var root = component.$root;
        if (!root || !window.Livewire || typeof window.Livewire.find !== 'function') {
            return null;
        }
        var host = root.closest('[wire\\:id]');
        if (!host) {
            return null;
        }
        var id = host.getAttribute('wire:id');
        if (!id) {
            return null;
        }
        return window.Livewire.find(id);
    }

    function formatWireError(error) {
        if (!error) {
            return 'Request failed.';
        }
        if (typeof error === 'string') {
            return error;
        }
        if (error.message) {
            return error.message;
        }
        return 'Request failed.';
    }

    function emptyFieldErrors() {
        return {
            name: '',
            desc: '',
            instructions: '',
            target_munscle: '',
            body_area: '',
            difficulety_klevel: '',
            equipment_needed: '',
        };
    }

    function selectValueOrNotSpecified(value) {
        var s = value === null || value === undefined ? '' : String(value).trim();
        return s === '' ? 'Not specified' : s;
    }

    return {
        search: '',
        selectedBodyArea: '',
        selectedDifficulty: '',
        showModal: false,
        editingId: null,
        saving: false,
        loadingList: false,
        libraryJsonUrl: options.libraryJsonUrl || '',
        toastMessage: '',
        toastVisible: false,
        toastTimer: null,
        fieldErrors: emptyFieldErrors(),
        exercises: Array.isArray(options.initialRows) ? [...options.initialRows] : [],
        /** Max rows to render from filtered list; increases by Load more (client-side slice). */
        displayLimit: EXERCISE_PAGE_SIZE,
        _navRefreshTimer: null,
        init() {
            var self = this;
            this.sortExercisesByName();
            this.$watch('search', function () {
                self.resetExercisePaging();
            });
            this.$watch('selectedBodyArea', function () {
                self.resetExercisePaging();
            });
            this.$watch('selectedDifficulty', function () {
                self.resetExercisePaging();
            });
            document.addEventListener('livewire:navigated', function () {
                if (self._navRefreshTimer) {
                    clearTimeout(self._navRefreshTimer);
                }
                self._navRefreshTimer = setTimeout(function () {
                    self.refreshLibraryFromJson(true);
                }, 50);
            });
        },
        resetExercisePaging() {
            this.displayLimit = EXERCISE_PAGE_SIZE;
        },
        loadMore() {
            this.displayLimit = Math.min(this.displayLimit + EXERCISE_PAGE_SIZE, EXERCISE_MAX_VISIBLE);
        },
        sortExercisesByName() {
            this.exercises = [...this.exercises].sort(function (a, b) {
                return String(a.name).localeCompare(String(b.name), undefined, { sensitivity: 'base' });
            });
        },
        upsertExerciseRow(row) {
            if (!row || row.id === undefined || row.id === null) {
                return;
            }
            var idx = this.exercises.findIndex(function (e) {
                return e.id === row.id;
            });
            if (idx >= 0) {
                this.exercises[idx] = row;
            } else {
                this.exercises.push(row);
            }
            this.sortExercisesByName();
        },
        async refreshLibraryFromJson(silent) {
            if (!this.libraryJsonUrl) {
                return;
            }
            if (!silent) {
                this.loadingList = true;
            }
            try {
                var token = document.querySelector('meta[name="csrf-token"]');
                var headers = {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                };
                if (token && token.getAttribute('content')) {
                    headers['X-CSRF-TOKEN'] = token.getAttribute('content');
                }
                var res = await fetch(this.libraryJsonUrl, { credentials: 'same-origin', headers: headers });
                if (!res.ok) {
                    throw new Error('HTTP ' + res.status);
                }
                var rows = await res.json();
                this.exercises = Array.isArray(rows) ? rows : [];
                this.sortExercisesByName();
                this.resetExercisePaging();
            } catch (e) {
                if (!silent) {
                    this.showToast(formatWireError(e));
                }
            } finally {
                if (!silent) {
                    this.loadingList = false;
                }
            }
        },
        get filteredExercises() {
            return this.exercises.filter((exercise) => {
                var haystack = [
                    exercise.name,
                    exercise.desc,
                    exercise.instructions,
                    exercise.target_munscle,
                    exercise.body_area,
                    exercise.difficulety_klevel,
                    exercise.equipment_needed,
                ]
                    .join(' ')
                    .toLowerCase();
                var matchesSearch = !this.search || haystack.includes(this.search.toLowerCase());
                var matchesBody =
                    !this.selectedBodyArea || String(exercise.body_area || '') === this.selectedBodyArea;
                var matchesDifficulty =
                    !this.selectedDifficulty ||
                    String(exercise.difficulety_klevel || '') === this.selectedDifficulty;

                return matchesSearch && matchesBody && matchesDifficulty;
            });
        },
        get visibleFilteredExercises() {
            var cap = Math.min(this.displayLimit, EXERCISE_MAX_VISIBLE);

            return this.filteredExercises.slice(0, cap);
        },
        get hasMoreFilteredExercises() {
            var cap = Math.min(this.displayLimit, EXERCISE_MAX_VISIBLE);

            return this.filteredExercises.length > cap && cap < EXERCISE_MAX_VISIBLE;
        },
        /** Aggregates on full in-memory library (stays in sync with filters + CRUD). */
        get libraryStats() {
            var rows = this.exercises;
            var total = rows.length;
            var withDescription = 0;
            var withInstructions = 0;
            var areas = {};
            rows.forEach(function (e) {
                if (String(e.desc || '').trim() !== '') {
                    withDescription += 1;
                }
                if (String(e.instructions || '').trim() !== '') {
                    withInstructions += 1;
                }
                var ba = String(e.body_area || '').trim();
                if (ba !== '') {
                    areas[ba] = true;
                }
            });

            return {
                total: total,
                withDescription: withDescription,
                withInstructions: withInstructions,
                distinctBodyAreas: Object.keys(areas).length,
            };
        },
        clearFieldError(field) {
            if (this.fieldErrors[field] !== undefined) {
                this.fieldErrors[field] = '';
            }
        },
        validateExerciseForm() {
            var errors = emptyFieldErrors();
            var name = String(this.form.name || '').trim();
            if (!name) {
                errors.name = 'Name is required.';
            } else if (name.length > LIMITS.nameMax) {
                errors.name = 'Name must be at most ' + LIMITS.nameMax + ' characters.';
            }

            var desc = this.form.desc === null || this.form.desc === undefined ? '' : String(this.form.desc);
            if (desc.length > LIMITS.descMax) {
                errors.desc = 'Description must be at most ' + LIMITS.descMax + ' characters.';
            }

            var instr =
                this.form.instructions === null || this.form.instructions === undefined ? '' : String(this.form.instructions);
            if (instr.length > LIMITS.instructionsMax) {
                errors.instructions = 'Instructions must be at most ' + LIMITS.instructionsMax + ' characters.';
            }

            var tm = String(this.form.target_munscle || '').trim();
            if (tm.length > LIMITS.targetMunscleMax) {
                errors.target_munscle = 'Target muscle must be at most ' + LIMITS.targetMunscleMax + ' characters.';
            }

            var eq = String(this.form.equipment_needed || '').trim();
            if (eq.length > LIMITS.equipmentNeededMax) {
                errors.equipment_needed = 'Equipment must be at most ' + LIMITS.equipmentNeededMax + ' characters.';
            }

            if (!String(this.form.body_area || '').trim()) {
                errors.body_area = 'Choose a body area or Not specified.';
            }

            if (!String(this.form.difficulety_klevel || '').trim()) {
                errors.difficulety_klevel = 'Choose a difficulty or Not specified.';
            }

            this.fieldErrors = errors;

            return Object.keys(errors).every(function (k) {
                return errors[k] === '';
            });
        },
        resetForm() {
            this.fieldErrors = emptyFieldErrors();
            this.form = {
                name: '',
                desc: '',
                instructions: '',
                target_munscle: '',
                body_area: 'Not specified',
                difficulety_klevel: 'Not specified',
                equipment_needed: '',
            };
            this.editingId = null;
        },
        openCreateModal() {
            this.resetForm();
            this.showModal = true;
        },
        openEditModal(exercise) {
            this.fieldErrors = emptyFieldErrors();
            this.form = {
                name: exercise.name,
                desc: exercise.desc,
                instructions: exercise.instructions,
                target_munscle: exercise.target_munscle,
                body_area: selectValueOrNotSpecified(exercise.body_area),
                difficulety_klevel: selectValueOrNotSpecified(exercise.difficulety_klevel),
                equipment_needed: exercise.equipment_needed,
            };
            this.editingId = exercise.id;
            this.showModal = true;
        },
        closeModal() {
            if (this.saving) {
                return;
            }
            this.forceCloseModal();
        },
        forceCloseModal() {
            this.showModal = false;
            this.resetForm();
        },
        exercisePayload() {
            function optionalTrim(value) {
                if (value === null || value === undefined) {
                    return null;
                }
                var t = String(value).trim();
                return t === '' ? null : t;
            }

            return {
                name: String(this.form.name || '').trim(),
                desc: optionalTrim(this.form.desc),
                instructions: optionalTrim(this.form.instructions),
                target_munscle: optionalTrim(this.form.target_munscle),
                body_area: this.form.body_area,
                difficulety_klevel: this.form.difficulety_klevel,
                equipment_needed: optionalTrim(this.form.equipment_needed),
            };
        },
        async saveExercise() {
            if (this.saving) {
                return;
            }

            if (!this.validateExerciseForm()) {
                return;
            }

            var wire = resolveWire(this);
            if (!wire) {
                this.showToast('Could not connect to the page. Please refresh.');
                return;
            }

            var payload = this.exercisePayload();

            if (this.editingId) {
                var editMsg = '';
                this.saving = true;
                try {
                    var updateResult = await wire.updateExercise(this.editingId, payload);
                    if (updateResult && updateResult.ok) {
                        if (updateResult.exercise) {
                            this.upsertExerciseRow(updateResult.exercise);
                        }
                        editMsg = 'Exercise updated successfully.';
                        this.showToast(editMsg);
                        this.forceCloseModal();
                    } else {
                        editMsg = updateResult && updateResult.error ? updateResult.error : 'Could not update exercise.';
                        this.showToast(editMsg);
                    }
                } catch (e) {
                    editMsg = formatWireError(e);
                    this.showToast(editMsg);
                } finally {
                    this.saving = false;
                }
                return;
            }

            var createMsg = '';
            var createdOk = false;
            this.saving = true;
            try {
                var result = await wire.createExercise(payload);
                if (result && result.ok) {
                    createdOk = true;
                    if (result.exercise) {
                        this.upsertExerciseRow(result.exercise);
                    }
                    createMsg = 'Exercise created successfully.';
                } else {
                    createMsg = result && result.error ? result.error : 'Could not create exercise.';
                }
            } catch (e) {
                createMsg = formatWireError(e);
            } finally {
                this.saving = false;
            }
            this.showToast(createMsg);
            if (createdOk) {
                this.closeModal();
            }
        },
        showToast(message) {
            this.toastMessage = message;
            this.toastVisible = true;

            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
            }

            this.toastTimer = setTimeout(() => {
                this.toastVisible = false;
            }, 5200);
        },
        imageAccent(bodyArea) {
            var accents = {
                Shoulder: 'linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%)',
                Core: 'linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%)',
                Knee: 'linear-gradient(135deg, #fef3c7 0%, #fde68a 100%)',
                Hip: 'linear-gradient(135deg, #ede9fe 0%, #ddd6fe 100%)',
                Back: 'linear-gradient(135deg, #fee2e2 0%, #fecaca 100%)',
                Ankle: 'linear-gradient(135deg, #cffafe 0%, #a5f3fc 100%)',
            };

            return accents[bodyArea] || 'linear-gradient(135deg, #e5e7eb 0%, #f3f4f6 100%)';
        },
        form: {
            name: '',
            desc: '',
            instructions: '',
            target_munscle: '',
            body_area: 'Not specified',
            difficulety_klevel: 'Not specified',
            equipment_needed: '',
        },
    };
};
