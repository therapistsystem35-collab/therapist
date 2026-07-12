window.physioExercisesPage = function (options) {
    options = options || {};

    var EXERCISE_PAGE_SIZE = 36;

    var SESSION_USAGE_PAGE_SIZE = 25;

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
        // Kept for rare client-only contentFilter; primary filters are server-side.
        if (state.contentFilter === 'fully_documented') {
            var hasDesc = hasText(exercise.desc);
            var hasInstr = hasText(exercise.instructions);
            if (!hasDesc || !hasInstr) {
                return false;
            }
        }

        return true;
    }

    function emptySessionUsageFilters() {
        return {
            search: '',
            patient_user_id: '',
            injury_id: '',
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
                row.injury_title,
                row.injury_body_area,
                row.notes,
            ]
                .join(' ')
                .toLowerCase();
            if (!haystack.includes(search)) {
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
        librarySource: 'all',
        activeStatus: 'all',
        contentFilter: '',
        editModalOpen: false,
        editSubmitting: false,
        editingExerciseIdLocal: null,
        editDraft: emptyEditDraft(),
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
        exercises: Array.isArray(options.initialRows) ? [...options.initialRows] : [],
        meta: options.initialMeta && typeof options.initialMeta === 'object'
            ? {
                  current_page: Number(options.initialMeta.current_page) || 1,
                  last_page: Number(options.initialMeta.last_page) || 1,
                  per_page: Number(options.initialMeta.per_page) || EXERCISE_PAGE_SIZE,
                  total: Number(options.initialMeta.total) || 0,
                  has_more: !!options.initialMeta.has_more,
              }
            : {
                  current_page: 1,
                  last_page: 1,
                  per_page: EXERCISE_PAGE_SIZE,
                  total: Array.isArray(options.initialRows) ? options.initialRows.length : 0,
                  has_more: false,
              },
        serverStats: options.initialStats && typeof options.initialStats === 'object'
            ? {
                  total: Number(options.initialStats.total) || 0,
                  defaultLibrary: Number(options.initialStats.defaultLibrary) || 0,
                  myCustom: Number(options.initialStats.myCustom) || 0,
                  myActive: Number(options.initialStats.myActive) || 0,
                  myInactive: Number(options.initialStats.myInactive) || 0,
              }
            : null,
        libraryFetchSeq: 0,
        _filterTimer: null,
        _navRefreshTimer: null,
        init() {
            var self = this;
            this.sortExercisesByName();
            var schedule = function () {
                self.scheduleLibraryRefetch();
            };
            this.$watch('search', schedule);
            this.$watch('selectedBodyArea', schedule);
            this.$watch('selectedDifficulty', schedule);
            this.$watch('librarySource', schedule);
            this.$watch('activeStatus', schedule);
            this.$watch('contentFilter', schedule);
            document.addEventListener('livewire:navigated', function () {
                if (self._navRefreshTimer) {
                    clearTimeout(self._navRefreshTimer);
                }
                self._navRefreshTimer = setTimeout(function () {
                    self.refreshLibraryFromJson(true, false);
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
        scheduleLibraryRefetch() {
            var self = this;
            if (this._filterTimer) {
                clearTimeout(this._filterTimer);
            }
            this._filterTimer = setTimeout(function () {
                self.refreshLibraryFromJson(false, false);
            }, 50);
        },
        resetExercisePaging() {
            // Server pagination: filter changes reload page 1 via scheduleLibraryRefetch.
        },
        loadMore() {
            if (this.loadingList || !this.meta.has_more) {
                return;
            }
            this.refreshLibraryFromJson(false, true);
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
                this.meta.total = (Number(this.meta.total) || 0) + 1;
                if (this.serverStats) {
                    this.serverStats.total = (Number(this.serverStats.total) || 0) + 1;
                    if (!row.is_default) {
                        this.serverStats.myCustom = (Number(this.serverStats.myCustom) || 0) + 1;
                        if (row.is_active) {
                            this.serverStats.myActive = (Number(this.serverStats.myActive) || 0) + 1;
                        } else {
                            this.serverStats.myInactive = (Number(this.serverStats.myInactive) || 0) + 1;
                        }
                    }
                }
            }
            this.sortExercisesByName();
        },
        buildLibraryQueryUrl(page) {
            var url = new URL(this.libraryJsonUrl, window.location.origin);
            url.searchParams.set('page', String(page));
            url.searchParams.set('per_page', String(EXERCISE_PAGE_SIZE));
            if (trimmed(this.search) !== '') {
                url.searchParams.set('q', trimmed(this.search));
            }
            if (this.selectedBodyArea !== '') {
                url.searchParams.set('body_area', this.selectedBodyArea);
            }
            if (this.selectedDifficulty !== '') {
                url.searchParams.set('difficulty', this.selectedDifficulty);
            }
            if (this.librarySource !== 'all') {
                url.searchParams.set('library_source', this.librarySource);
            }
            if (this.activeStatus !== 'all') {
                url.searchParams.set('active_status', this.activeStatus);
            }

            return url.toString();
        },
        async refreshLibraryFromJson(silent, append) {
            if (!this.libraryJsonUrl) {
                return;
            }
            append = !!append;
            var nextPage = append ? Number(this.meta.current_page || 1) + 1 : 1;
            if (append && !this.meta.has_more) {
                return;
            }
            var seq = ++this.libraryFetchSeq;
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
                var res = await fetch(this.buildLibraryQueryUrl(nextPage), {
                    credentials: 'same-origin',
                    headers: headers,
                });
                if (!res.ok) {
                    throw new Error('HTTP ' + res.status);
                }
                var payload = await res.json();
                if (seq !== this.libraryFetchSeq) {
                    return;
                }
                var rows = Array.isArray(payload)
                    ? payload
                    : Array.isArray(payload.data)
                      ? payload.data
                      : [];
                if (append) {
                    this.exercises = this.exercises.concat(rows);
                } else {
                    this.exercises = rows;
                }
                this.sortExercisesByName();
                if (payload.meta && typeof payload.meta === 'object') {
                    this.meta = {
                        current_page: Number(payload.meta.current_page) || nextPage,
                        last_page: Number(payload.meta.last_page) || 1,
                        per_page: Number(payload.meta.per_page) || EXERCISE_PAGE_SIZE,
                        total: Number(payload.meta.total) || 0,
                        has_more: !!payload.meta.has_more,
                    };
                }
                if (payload.stats && typeof payload.stats === 'object') {
                    this.serverStats = {
                        total: Number(payload.stats.total) || 0,
                        defaultLibrary: Number(payload.stats.defaultLibrary) || 0,
                        myCustom: Number(payload.stats.myCustom) || 0,
                        myActive: Number(payload.stats.myActive) || 0,
                        myInactive: Number(payload.stats.myInactive) || 0,
                    };
                }
            } catch (e) {
                if (!silent) {
                    var wire = resolveWire(this);
                    if (wire && typeof wire.notifyClientError === 'function') {
                        wire.notifyClientError('Could not load exercises.');
                    }
                }
            } finally {
                if (seq === this.libraryFetchSeq && !silent) {
                    this.loadingList = false;
                }
            }
        },
        get filteredExercises() {
            var state = this;
            if (this.contentFilter === '') {
                return this.exercises;
            }

            return this.exercises.filter(function (exercise) {
                return exerciseMatchesFilters(exercise, state);
            });
        },
        get matchedTotal() {
            return Number(this.meta.total) || 0;
        },
        get bodyAreaOptions() {
            var presetValues = Array.isArray(this.bodyAreaPresetValues) ? this.bodyAreaPresetValues : [];

            return uniqueSorted(presetValues);
        },
        get difficultyOptions() {
            var presetValues = Array.isArray(this.difficultyLevelPresetValues) ? this.difficultyLevelPresetValues : [];

            return uniqueSorted(presetValues);
        },
        get targetMuscleOptions() {
            var presetValues = Array.isArray(this.targetMusclePresetValues) ? this.targetMusclePresetValues : [];

            return uniqueSorted(presetValues);
        },
        get visibleFilteredExercises() {
            return this.filteredExercises;
        },
        get hasMoreFilteredExercises() {
            return !!this.meta.has_more;
        },
        /** Aggregates from server stats when available (full library, not just loaded pages). */
        get libraryStats() {
            if (this.serverStats) {
                return {
                    total: this.serverStats.total,
                    defaultLibrary: this.serverStats.defaultLibrary,
                    myCustom: this.serverStats.myCustom,
                    myActive: this.serverStats.myActive,
                    myInactive: this.serverStats.myInactive,
                    fullyDocumented: 0,
                    withEquipment: 0,
                    withDescription: 0,
                    withInstructions: 0,
                    distinctBodyAreas: 0,
                    difficultySpread: '',
                };
            }

            var rows = this.exercises;
            var total = rows.length;
            var defaultLibrary = 0;
            var myCustom = 0;
            var myActive = 0;
            var myInactive = 0;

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
            });

            return {
                total: total,
                defaultLibrary: defaultLibrary,
                myCustom: myCustom,
                myActive: myActive,
                myInactive: myInactive,
                fullyDocumented: 0,
                withEquipment: 0,
                withDescription: 0,
                withInstructions: 0,
                distinctBodyAreas: 0,
                difficultySpread: '',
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
                    label: row.patient_name || 'Patient',
                });
            });
            options.sort(function (a, b) {
                return String(a.label).localeCompare(String(b.label), undefined, { sensitivity: 'base' });
            });

            return options;
        },
        get sessionUsageCaseOptions() {
            var seen = {};
            var options = [];
            (this.sessionUsage.allRows || []).forEach(function (row) {
                var id = row.injury_id;
                if (id === null || id === undefined || seen[id]) {
                    return;
                }
                seen[id] = true;
                var label = row.injury_title || 'Untitled case';
                if (row.injury_body_area) {
                    label += ' · ' + row.injury_body_area;
                }
                options.push({
                    injury_id: id,
                    label: label,
                });
            });
            options.sort(function (a, b) {
                return String(a.label).localeCompare(String(b.label), undefined, { sensitivity: 'base' });
            });

            return options;
        },
        get sessionUsageCaseOptions() {
            var seen = {};
            var options = [];
            (this.sessionUsage.allRows || []).forEach(function (row) {
                var id = row.injury_id;
                if (id === null || id === undefined || seen[id]) {
                    return;
                }
                seen[id] = true;
                var label = row.injury_title || 'Untitled case';
                if (row.injury_body_area) {
                    label += ' · ' + row.injury_body_area;
                }
                options.push({
                    injury_id: id,
                    label: label,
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
            var matching = this.matchedTotal;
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
                this.activeStatus !== 'all' ||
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
            this.librarySource = 'all';
            this.activeStatus = 'all';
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
        openEditModal(exercise) {
            if (!exercise || !exercise.can_edit) {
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
                return;
            }

            var editingRow = this.exercises.find(function (e) {
                return e.id === this.editingExerciseIdLocal;
            }, this);
            if (editingRow && !editingRow.can_edit) {
                return;
            }

            var wire = resolveWire(this);
            if (!wire || typeof wire.updateExercise !== 'function') {
                if (wire && typeof wire.notifyClientError === 'function') {
                    wire.notifyClientError('Could not connect to the page. Please refresh.');
                }

                return;
            }

            var payload = this.editDraftPayload();
            this.editSubmitting = true;
            try {
                var updateResult = await wire.updateExercise(this.editingExerciseIdLocal, payload);
                if (updateResult && updateResult.ok) {
                    if (updateResult.exercise) {
                        this.upsertExerciseRow(updateResult.exercise);
                    }
                    this.closeEditModalFromServer();
                }
            } catch (e) {
                if (wire && typeof wire.notifyClientError === 'function') {
                    wire.notifyClientError(formatWireError(e));
                }
            } finally {
                this.editSubmitting = false;
            }
        },
        imageAccent() {
            return '#f9fafb';
        },
    };
};
