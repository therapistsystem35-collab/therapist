window.physioExercisesPage = function (options) {
    options = options || {};

    /** Visible rows per page; filters run on full in-memory list, slice is client-only */
    var EXERCISE_PAGE_SIZE = 40;

    /** Hard cap on how many cards render at once (extras stay in memory, not shown). */
    var EXERCISE_MAX_VISIBLE = 500;

    var SESSION_USAGE_PAGE_SIZE = 25;

    var FLASH_TOAST_STORAGE_KEY = 'physio_exercises_flash_toast';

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

    function formatBodyAreaLabel(value) {
        if (value === null || value === undefined) {
            return '';
        }

        var text = String(value).trim();
        if (text === '') {
            return '';
        }

        if (text === 'jaw_tmj') {
            return 'Jaw / TMJ';
        }

        return text
            .split('_')
            .map(function (part) {
                return part.charAt(0).toUpperCase() + part.slice(1);
            })
            .join(' ');
    }

    function formatTargetMuscleLabel(value) {
        if (value === null || value === undefined) {
            return '';
        }

        var text = String(value).trim();
        if (text === '') {
            return '';
        }

        return text
            .split('_')
            .map(function (part) {
                return part.charAt(0).toUpperCase() + part.slice(1);
            })
            .join(' ');
    }

    function formatDifficultyLabel(value) {
        if (value === null || value === undefined) {
            return '';
        }

        var text = String(value).trim();
        if (text === '') {
            return '';
        }

        return text
            .split('_')
            .map(function (part) {
                return part.charAt(0).toUpperCase() + part.slice(1);
            })
            .join(' ');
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

    function emptySessionUsageFilters() {
        return {
            search: '',
            patient_user_id: '',
            injury_id: '',
            session_id: '',
            session_exercise_id: '',
            date_preset: 'all',
            date_from: '',
            date_to: '',
        };
    }

    function parsePositiveInt(value) {
        var s = trimmed(value);
        if (s === '' || !/^\d+$/.test(s)) {
            return null;
        }
        var n = parseInt(s, 10);

        return n > 0 ? n : null;
    }

    function isoDateDaysAgo(days) {
        var d = new Date();
        d.setHours(0, 0, 0, 0);
        d.setDate(d.getDate() - days);
        return d.toISOString().slice(0, 10);
    }

    function sessionUsageDateMatchesPreset(dateIso, filters) {
        var preset = filters.date_preset || 'all';
        if (preset === 'all') {
            return true;
        }
        if (!dateIso) {
            return false;
        }
        if (preset === '7d') {
            return dateIso >= isoDateDaysAgo(7);
        }
        if (preset === '30d') {
            return dateIso >= isoDateDaysAgo(30);
        }
        if (preset === '90d') {
            return dateIso >= isoDateDaysAgo(90);
        }
        if (preset !== 'custom') {
            return true;
        }
        var from = trimmed(filters.date_from);
        var to = trimmed(filters.date_to);
        if (from !== '' && dateIso < from) {
            return false;
        }
        if (to !== '' && dateIso > to) {
            return false;
        }

        return true;
    }

    function sessionUsageRowMatchesFilters(row, filters) {
        var search = trimmed(filters.search).toLowerCase();
        if (search !== '') {
            var haystack = [
                row.patient_name,
                row.patient_user_id,
                row.injury_id,
                row.session_id,
                row.session_exercise_id,
                row.notes,
            ]
                .join(' ')
                .toLowerCase();
            var idMatch =
                /^\d+$/.test(search) &&
                (Number(row.session_exercise_id) === Number(search) ||
                    Number(row.session_id) === Number(search) ||
                    Number(row.injury_id) === Number(search) ||
                    Number(row.patient_user_id) === Number(search));
            if (!haystack.includes(search) && !idMatch) {
                return false;
            }
        }

        var patientId = parsePositiveInt(filters.patient_user_id);
        if (patientId !== null && Number(row.patient_user_id) !== patientId) {
            return false;
        }

        var injuryId = parsePositiveInt(filters.injury_id);
        if (injuryId !== null && Number(row.injury_id) !== injuryId) {
            return false;
        }

        var sessionId = parsePositiveInt(filters.session_id);
        if (sessionId !== null && Number(row.session_id) !== sessionId) {
            return false;
        }

        var sessionExerciseId = parsePositiveInt(filters.session_exercise_id);
        if (sessionExerciseId !== null && Number(row.session_exercise_id) !== sessionExerciseId) {
            return false;
        }

        if (!sessionUsageDateMatchesPreset(row.date_iso, filters)) {
            return false;
        }

        return true;
    }

    function emptyEditDraft() {
        return {
            name: '',
            desc: '',
            instructions: '',
            target_munscle: 'Not specified',
            body_area: 'Not specified',
            difficulety_klevel: 'Not specified',
            equipment_needed: '',
            is_active: true,
        };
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
        editModalOpen: false,
        editSubmitting: false,
        editingExerciseIdLocal: null,
        editDraft: emptyEditDraft(),
        showDeleteModal: false,
        editingId: null,
        saving: false,
        savingDelete: false,
        loadingList: false,
        libraryJsonUrl: options.libraryJsonUrl || '',
        detailsMode: !!options.detailsMode,
        detailExerciseId: options.detailExerciseId || null,
        exercisesIndexUrl: options.exercisesIndexUrl || '',
        sessionUsage: {
            allRows: Array.isArray(options.sessionUsageRows) ? [...options.sessionUsageRows] : [],
            filters: emptySessionUsageFilters(),
            page: 1,
        },
        bodyAreaPresetValues: Array.isArray(options.bodyAreaPresets)
            ? options.bodyAreaPresets.map(function (opt) {
                  return opt && opt.value ? String(opt.value) : '';
              }).filter(Boolean)
            : [],
        targetMusclePresetValues: Array.isArray(options.targetMusclePresets)
            ? options.targetMusclePresets.map(function (opt) {
                  return opt && opt.value ? String(opt.value) : '';
              }).filter(Boolean)
            : [],
        difficultyLevelPresetValues: Array.isArray(options.difficultyLevelPresets)
            ? options.difficultyLevelPresets.map(function (opt) {
                  return opt && opt.value ? String(opt.value) : '';
              }).filter(Boolean)
            : [],
        formatBodyAreaLabel: formatBodyAreaLabel,
        formatTargetMuscleLabel: formatTargetMuscleLabel,
        formatDifficultyLabel: formatDifficultyLabel,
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
            this.consumeFlashToast();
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
            if (self.detailsMode) {
                [
                    'search',
                    'patient_user_id',
                    'injury_id',
                    'session_id',
                    'session_exercise_id',
                    'date_preset',
                    'date_from',
                    'date_to',
                ].forEach(function (key) {
                    self.$watch('sessionUsage.filters.' + key, function () {
                        self.sessionUsage.page = 1;
                    });
                });
            }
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
            var presetValues = Array.isArray(this.bodyAreaPresetValues) ? this.bodyAreaPresetValues : [];
            var fromRows = this.exercises.map(function (e) {
                return e.body_area;
            });

            return uniqueSorted(presetValues.concat(fromRows));
        },
        get difficultyOptions() {
            var presetValues = Array.isArray(this.difficultyLevelPresetValues) ? this.difficultyLevelPresetValues : [];
            var fromRows = this.exercises.map(function (e) {
                return e.difficulety_klevel;
            });

            return uniqueSorted(presetValues.concat(fromRows));
        },
        get targetMuscleOptions() {
            var presetValues = Array.isArray(this.targetMusclePresetValues) ? this.targetMusclePresetValues : [];
            var fromRows = this.exercises.map(function (e) {
                return e.target_munscle;
            });

            return uniqueSorted(presetValues.concat(fromRows));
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
            var presetDifficulties = Array.isArray(this.difficultyLevelPresetValues) ? this.difficultyLevelPresetValues : [];
            var difficultyCounts = {};
            presetDifficulties.forEach(function (level) {
                difficultyCounts[level] = 0;
            });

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

            var spread = presetDifficulties
                .map(function (level) {
                    return difficultyCounts[level] || 0;
                })
                .join(' · ');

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
        get sessionUsageFilteredRows() {
            if (!this.detailsMode) {
                return [];
            }
            var filters = this.sessionUsage.filters || emptySessionUsageFilters();

            return (this.sessionUsage.allRows || []).filter(function (row) {
                return sessionUsageRowMatchesFilters(row, filters);
            });
        },
        get sessionUsagePatientOptions() {
            var seen = {};
            var options = [];
            (this.sessionUsage.allRows || []).forEach(function (row) {
                var id = row.patient_user_id;
                if (id === null || id === undefined || seen[id]) {
                    return;
                }
                seen[id] = true;
                options.push({
                    user_id: id,
                    label: (row.patient_name || 'Patient') + ' #' + id,
                });
            });
            options.sort(function (a, b) {
                return String(a.label).localeCompare(String(b.label), undefined, { sensitivity: 'base' });
            });

            return options;
        },
        get sessionUsageStats() {
            var rows = this.sessionUsageFilteredRows;
            var patients = {};
            var sessions = {};
            var minDate = null;
            var maxDate = null;

            rows.forEach(function (row) {
                if (row.patient_user_id !== null && row.patient_user_id !== undefined) {
                    patients[row.patient_user_id] = true;
                }
                if (row.session_id) {
                    sessions[row.session_id] = true;
                }
                if (row.date_iso) {
                    if (minDate === null || row.date_iso < minDate) {
                        minDate = row.date_iso;
                    }
                    if (maxDate === null || row.date_iso > maxDate) {
                        maxDate = row.date_iso;
                    }
                }
            });

            return {
                total: rows.length,
                unique_patients: Object.keys(patients).length,
                unique_sessions: Object.keys(sessions).length,
                date_from: minDate,
                date_to: maxDate,
            };
        },
        get sessionUsagePagination() {
            var total = this.sessionUsageFilteredRows.length;
            var lastPage = Math.max(1, Math.ceil(total / SESSION_USAGE_PAGE_SIZE) || 1);
            var page = Math.min(Math.max(1, this.sessionUsage.page || 1), lastPage);
            var from = total === 0 ? 0 : (page - 1) * SESSION_USAGE_PAGE_SIZE + 1;
            var to = Math.min(page * SESSION_USAGE_PAGE_SIZE, total);

            return {
                total: total,
                per_page: SESSION_USAGE_PAGE_SIZE,
                current_page: page,
                last_page: lastPage,
                from: from,
                to: to,
            };
        },
        get sessionUsagePageRows() {
            var pagination = this.sessionUsagePagination;
            var start = (pagination.current_page - 1) * pagination.per_page;

            return this.sessionUsageFilteredRows.slice(start, start + pagination.per_page);
        },
        sessionUsageHasActiveFilters() {
            var filters = this.sessionUsage.filters || emptySessionUsageFilters();

            return (
                trimmed(filters.search) !== '' ||
                trimmed(filters.patient_user_id) !== '' ||
                trimmed(filters.injury_id) !== '' ||
                trimmed(filters.session_id) !== '' ||
                trimmed(filters.session_exercise_id) !== '' ||
                (filters.date_preset && filters.date_preset !== 'all')
            );
        },
        sessionUsageDateRangeLabel() {
            var stats = this.sessionUsageStats;
            if (!stats.date_from && !stats.date_to) {
                return '—';
            }
            if (stats.date_from === stats.date_to) {
                return stats.date_from || '—';
            }

            return (stats.date_from || '…') + ' – ' + (stats.date_to || '…');
        },
        setSessionUsageDatePreset(preset) {
            this.sessionUsage.filters.date_preset = preset;
            if (preset !== 'custom') {
                this.sessionUsage.filters.date_from = '';
                this.sessionUsage.filters.date_to = '';
            }
        },
        resetSessionUsageFilters() {
            this.sessionUsage.filters = emptySessionUsageFilters();
            this.sessionUsage.page = 1;
        },
        sessionUsageVisiblePages() {
            var pagination = this.sessionUsagePagination;
            var current = pagination.current_page;
            var last = pagination.last_page;
            var pages = [];
            var start = Math.max(1, current - 2);
            var end = Math.min(last, current + 2);
            for (var p = start; p <= end; p += 1) {
                pages.push(p);
            }

            return pages;
        },
        goToSessionUsagePage(page) {
            var target = Math.max(1, Math.min(page, this.sessionUsagePagination.last_page));
            this.sessionUsage.page = target;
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

            if (!String(this.form.target_munscle || '').trim()) {
                errors.target_munscle = 'Choose a target muscle or Not specified.';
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
                target_munscle: 'Not specified',
                body_area: 'Not specified',
                difficulety_klevel: 'Not specified',
                equipment_needed: '',
                is_active: true,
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
            this.editingExerciseIdLocal = exercise.id;
            this.editDraft = {
                name: exercise.name || '',
                desc: exercise.desc || '',
                instructions: exercise.instructions || '',
                target_munscle: selectValueOrNotSpecified(exercise.target_munscle),
                body_area: selectValueOrNotSpecified(exercise.body_area),
                difficulety_klevel: selectValueOrNotSpecified(exercise.difficulety_klevel),
                equipment_needed: exercise.equipment_needed || '',
                is_active: exercise.is_active !== false,
            };
            this.editModalOpen = true;
        },
        closeEditModal() {
            if (this.editSubmitting) {
                return;
            }
            this.closeEditModalFromServer();
        },
        closeEditModalFromServer() {
            this.editModalOpen = false;
            this.editingExerciseIdLocal = null;
            this.editDraft = emptyEditDraft();
        },
        editDraftPayload() {
            function optionalTrim(value) {
                if (value === null || value === undefined) {
                    return null;
                }
                var t = String(value).trim();

                return t === '' ? null : t;
            }

            return {
                name: String(this.editDraft.name || '').trim(),
                desc: optionalTrim(this.editDraft.desc),
                instructions: optionalTrim(this.editDraft.instructions),
                target_munscle: this.editDraft.target_munscle,
                body_area: this.editDraft.body_area,
                difficulety_klevel: this.editDraft.difficulety_klevel,
                equipment_needed: optionalTrim(this.editDraft.equipment_needed),
                is_active: !!this.editDraft.is_active,
            };
        },
        async submitEditExercise(formEl) {
            if (this.editSubmitting) {
                return;
            }

            if (formEl && !formEl.reportValidity()) {
                return;
            }

            if (!this.editingExerciseIdLocal) {
                this.showToast('Could not identify exercise to update.');

                return;
            }

            var editingRow = this.exercises.find(function (e) {
                return e.id === this.editingExerciseIdLocal;
            }, this);
            if (editingRow && !editingRow.can_edit) {
                this.showToast('Default library exercises cannot be edited.');

                return;
            }

            var wire = resolveWire(this);
            if (!wire || typeof wire.updateExercise !== 'function') {
                this.showToast('Could not connect to the page. Please refresh.');

                return;
            }

            var payload = this.editDraftPayload();
            var editMsg = '';
            this.editSubmitting = true;
            try {
                var updateResult = await wire.updateExercise(this.editingExerciseIdLocal, payload);
                if (updateResult && updateResult.ok) {
                    if (updateResult.exercise) {
                        this.upsertExerciseRow(updateResult.exercise);
                    }
                    editMsg = 'Exercise updated successfully.';
                    this.showToast(editMsg);
                    this.closeEditModalFromServer();
                } else {
                    editMsg = updateResult && updateResult.error ? updateResult.error : 'Could not update exercise.';
                    this.showToast(editMsg);
                }
            } catch (e) {
                editMsg = formatWireError(e);
                this.showToast(editMsg);
            } finally {
                this.editSubmitting = false;
            }
        },
        closeModal() {
            if (this.saving || this.showDeleteModal) {
                return;
            }
            this.forceCloseModal();
        },
        forceCloseModal() {
            this.showModal = false;
            this.resetForm();
        },
        consumeFlashToast() {
            try {
                var raw = sessionStorage.getItem(FLASH_TOAST_STORAGE_KEY);
                if (!raw) {
                    return;
                }
                sessionStorage.removeItem(FLASH_TOAST_STORAGE_KEY);
                var data = JSON.parse(raw);
                if (data && data.message) {
                    this.showToast(String(data.message));
                }
            } catch (e) {
                /* ignore storage/parse errors */
            }
        },
        queueFlashToast(message) {
            try {
                sessionStorage.setItem(
                    FLASH_TOAST_STORAGE_KEY,
                    JSON.stringify({ message: String(message || '') }),
                );
            } catch (e) {
                /* ignore storage errors */
            }
        },
        openDeleteModal() {
            var row = this.exercises[0];
            if (!row || !row.can_delete) {
                this.showToast('This exercise cannot be deleted.');
                return;
            }
            this.showDeleteModal = true;
        },
        closeDeleteModal() {
            if (this.savingDelete) {
                return;
            }
            this.showDeleteModal = false;
        },
        async confirmDeleteExercise() {
            if (this.savingDelete || !this.detailsMode) {
                return;
            }
            var row = this.exercises[0];
            if (!row || !row.can_delete) {
                this.showToast('This exercise cannot be deleted.');
                this.closeDeleteModal();
                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.deleteExercise !== 'function') {
                this.showToast('Could not connect to the page. Please refresh.');
                this.closeDeleteModal();
                return;
            }
            this.savingDelete = true;
            try {
                var result = await wire.deleteExercise();
                if (result && result.ok) {
                    var redirectUrl = result.redirect || this.exercisesIndexUrl;
                    var successMessage =
                        result.message || (row.name ? row.name + ' was deleted.' : 'Exercise deleted successfully.');
                    this.queueFlashToast(successMessage);
                    if (redirectUrl) {
                        window.location.href = redirectUrl;
                    }
                    return;
                }
                this.savingDelete = false;
                this.closeDeleteModal();
                this.showToast(result && result.error ? result.error : 'Could not delete exercise.');
            } catch (e) {
                this.savingDelete = false;
                this.closeDeleteModal();
                this.showToast(formatWireError(e));
            }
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
                target_munscle: this.form.target_munscle,
                body_area: this.form.body_area,
                difficulety_klevel: this.form.difficulety_klevel,
                equipment_needed: optionalTrim(this.form.equipment_needed),
                is_active: !!this.form.is_active,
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
                    var updateResult = this.detailsMode
                        ? await wire.updateExercise(payload)
                        : await wire.updateExercise(this.editingId, payload);
                    if (updateResult && updateResult.ok) {
                        if (updateResult.exercise) {
                            this.upsertExerciseRow(updateResult.exercise);
                        }
                        if (this.detailsMode) {
                            this.forceCloseModal();
                            window.location.reload();
                            return;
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

            if (this.detailsMode) {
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
                shoulder: 'linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%)',
                core: 'linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%)',
                knee: 'linear-gradient(135deg, #fef3c7 0%, #fde68a 100%)',
                hip: 'linear-gradient(135deg, #ede9fe 0%, #ddd6fe 100%)',
                upper_back: 'linear-gradient(135deg, #fee2e2 0%, #fecaca 100%)',
                lower_back: 'linear-gradient(135deg, #fecaca 0%, #fca5a5 100%)',
                ankle: 'linear-gradient(135deg, #cffafe 0%, #a5f3fc 100%)',
                neck: 'linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%)',
                chest: 'linear-gradient(135deg, #fce7f3 0%, #fbcfe8 100%)',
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
            is_active: true,
        },
    };
};
