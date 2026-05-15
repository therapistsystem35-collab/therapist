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

    function trimmed(value) {
        return value === null || value === undefined ? '' : String(value).trim();
    }

    function hasText(value) {
        return trimmed(value) !== '';
    }

    function isNotSpecified(value) {
        var s = trimmed(value);
        return s === '' || s === 'Not specified';
    }

    function uniqueSorted(values) {
        var seen = {};
        var out = [];
        values.forEach(function (v) {
            var s = trimmed(v);
            if (s === '' || isNotSpecified(s) || seen[s]) {
                return;
            }
            seen[s] = true;
            out.push(s);
        });
        out.sort(function (a, b) {
            return a.localeCompare(b, undefined, { sensitivity: 'base' });
        });

        return out;
    }

    function exerciseMatchesFilters(exercise, state) {
        var haystack = [
            exercise.name,
            exercise.desc,
            exercise.instructions,
            exercise.target_munscle,
            exercise.body_area,
            exercise.difficulety_klevel,
            exercise.equipment_needed,
            exercise.library_label_text,
        ]
            .join(' ')
            .toLowerCase();
        var q = trimmed(state.search).toLowerCase();
        if (q !== '' && !haystack.includes(q)) {
            return false;
        }

        if (state.selectedBodyArea !== '' && trimmed(exercise.body_area) !== state.selectedBodyArea) {
            return false;
        }

        if (state.selectedDifficulty !== '' && trimmed(exercise.difficulety_klevel) !== state.selectedDifficulty) {
            return false;
        }

        if (state.selectedTargetMuscle !== '' && trimmed(exercise.target_munscle) !== state.selectedTargetMuscle) {
            return false;
        }

        if (state.librarySource === 'default' && !exercise.is_default) {
            return false;
        }

        if (state.librarySource === 'mine' && exercise.is_default) {
            return false;
        }

        if (state.activeStatus === 'active' && !exercise.is_active) {
            return false;
        }

        if (state.activeStatus === 'inactive') {
            if (exercise.is_default || exercise.is_active) {
                return false;
            }
        }

        var hasDesc = hasText(exercise.desc);
        var hasInstr = hasText(exercise.instructions);
        var hasEquip = hasText(exercise.equipment_needed);

        if (state.contentFilter === 'fully_documented' && (!hasDesc || !hasInstr)) {
            return false;
        }

        if (state.descriptionFilter === 'has' && !hasDesc) {
            return false;
        }

        if (state.descriptionFilter === 'missing' && hasDesc) {
            return false;
        }

        if (state.instructionsFilter === 'has' && !hasInstr) {
            return false;
        }

        if (state.instructionsFilter === 'missing' && hasInstr) {
            return false;
        }

        if (state.equipmentFilter === 'has' && !hasEquip) {
            return false;
        }

        if (state.equipmentFilter === 'without' && hasEquip) {
            return false;
        }

        return true;
    }

    return {
        search: '',
        selectedBodyArea: '',
        selectedDifficulty: '',
        selectedTargetMuscle: '',
        librarySource: 'all',
        activeStatus: 'all',
        equipmentFilter: 'all',
        descriptionFilter: 'all',
        instructionsFilter: 'all',
        contentFilter: '',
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
            this.$watch('selectedTargetMuscle', function () {
                self.resetExercisePaging();
            });
            this.$watch('librarySource', function () {
                self.resetExercisePaging();
            });
            this.$watch('activeStatus', function () {
                self.resetExercisePaging();
            });
            this.$watch('equipmentFilter', function () {
                self.resetExercisePaging();
            });
            this.$watch('descriptionFilter', function () {
                if (self.descriptionFilter !== 'all') {
                    self.contentFilter = '';
                }
                self.resetExercisePaging();
            });
            this.$watch('instructionsFilter', function () {
                if (self.instructionsFilter !== 'all') {
                    self.contentFilter = '';
                }
                self.resetExercisePaging();
            });
            this.$watch('contentFilter', function () {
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
            var state = this;
            return this.exercises.filter(function (exercise) {
                return exerciseMatchesFilters(exercise, state);
            });
        },
        get bodyAreaOptions() {
            return uniqueSorted(
                this.exercises.map(function (e) {
                    return e.body_area;
                }),
            );
        },
        get difficultyOptions() {
            return uniqueSorted(
                this.exercises.map(function (e) {
                    return e.difficulety_klevel;
                }),
            );
        },
        get targetMuscleOptions() {
            return uniqueSorted(
                this.exercises.map(function (e) {
                    return e.target_munscle;
                }),
            );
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
            var defaultLibrary = 0;
            var myCustom = 0;
            var myActive = 0;
            var myInactive = 0;
            var fullyDocumented = 0;
            var withEquipment = 0;
            var areas = {};
            var difficultyCounts = { Beginner: 0, Intermediate: 0, Advanced: 0 };

            rows.forEach(function (e) {
                if (e.is_default) {
                    defaultLibrary += 1;
                } else {
                    myCustom += 1;
                    if (e.is_active) {
                        myActive += 1;
                    } else {
                        myInactive += 1;
                    }
                }

                var hasDesc = hasText(e.desc);
                var hasInstr = hasText(e.instructions);
                if (hasDesc && hasInstr) {
                    fullyDocumented += 1;
                }
                if (hasText(e.equipment_needed)) {
                    withEquipment += 1;
                }

                var ba = trimmed(e.body_area);
                if (ba !== '' && !isNotSpecified(ba)) {
                    areas[ba] = true;
                }

                var diff = trimmed(e.difficulety_klevel);
                if (Object.prototype.hasOwnProperty.call(difficultyCounts, diff)) {
                    difficultyCounts[diff] += 1;
                }
            });

            var spread =
                difficultyCounts.Beginner +
                ' · ' +
                difficultyCounts.Intermediate +
                ' · ' +
                difficultyCounts.Advanced;

            return {
                total: total,
                defaultLibrary: defaultLibrary,
                myCustom: myCustom,
                myActive: myActive,
                myInactive: myInactive,
                fullyDocumented: fullyDocumented,
                withEquipment: withEquipment,
                withDescription: rows.filter(function (e) {
                    return hasText(e.desc);
                }).length,
                withInstructions: rows.filter(function (e) {
                    return hasText(e.instructions);
                }).length,
                distinctBodyAreas: Object.keys(areas).length,
                difficultySpread: spread,
            };
        },
        formatCount(n) {
            try {
                return new Intl.NumberFormat().format(Number(n) || 0);
            } catch (e) {
                return String(Number(n) || 0);
            }
        },
        filterMatchMeta() {
            var total = this.libraryStats.total;
            var matching = this.filteredExercises.length;
            if (total === 0) {
                return 'No exercises in library';
            }
            if (matching === total) {
                return 'All exercises match';
            }
            var pct = Math.round((matching / total) * 100);

            return matching + ' of ' + total + ' (' + pct + '%)';
        },
        hasAdvancedFiltersExceptSource() {
            return (
                trimmed(this.search) !== '' ||
                this.selectedBodyArea !== '' ||
                this.selectedDifficulty !== '' ||
                this.selectedTargetMuscle !== '' ||
                this.activeStatus !== 'all' ||
                this.equipmentFilter !== 'all' ||
                this.descriptionFilter !== 'all' ||
                this.instructionsFilter !== 'all' ||
                this.contentFilter !== ''
            );
        },
        hasActiveFilters() {
            return (
                this.librarySource !== 'all' ||
                this.hasAdvancedFiltersExceptSource()
            );
        },
        clearFilters() {
            this.search = '';
            this.selectedBodyArea = '';
            this.selectedDifficulty = '';
            this.selectedTargetMuscle = '';
            this.librarySource = 'all';
            this.activeStatus = 'all';
            this.equipmentFilter = 'all';
            this.descriptionFilter = 'all';
            this.instructionsFilter = 'all';
            this.contentFilter = '';
            this.resetExercisePaging();
        },
        applyQuickFilter(kind) {
            this.clearFilters();
            if (kind === 'default') {
                this.librarySource = 'default';
            } else if (kind === 'mine') {
                this.librarySource = 'mine';
            } else if (kind === 'my_inactive') {
                this.librarySource = 'mine';
                this.activeStatus = 'inactive';
            } else if (kind === 'documented') {
                this.contentFilter = 'fully_documented';
            }
            this.resetExercisePaging();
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
            if (!exercise || !exercise.can_edit) {
                this.showToast('Default library exercises cannot be edited.');

                return;
            }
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
                var editingRow = this.exercises.find(function (e) {
                    return e.id === this.editingId;
                }, this);
                if (editingRow && !editingRow.can_edit) {
                    this.showToast('Default library exercises cannot be edited.');

                    return;
                }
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
