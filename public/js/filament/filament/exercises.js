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

    function emptySessionUsageStats() {
        return {
            total: 0,
            unique_patients: 0,
            unique_sessions: 0,
            date_from: null,
            date_to: null,
        };
    }

    function emptySessionUsagePagination() {
        return {
            current_page: 1,
            last_page: 1,
            per_page: SESSION_USAGE_PAGE_SIZE,
            total: 0,
            from: 0,
            to: 0,
            has_more_pages: false,
            capped: false,
            full_total: 0,
        };
    }

    function clonePlainPayload(obj) {
        return JSON.parse(JSON.stringify(obj));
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
        editModalOpen: false,
        editSubmitting: false,
        editingExerciseIdLocal: null,
        createExerciseDraftRestored: false,
        createExerciseDraftNote: '',
        createExerciseDraftHadAttachments: false,
        editExerciseDraftRestored: false,
        editExerciseDraftNote: '',
        editDraft: emptyEditDraft(),
        loadingList: false,
        openCreateExerciseModal: function () {
            if (!options.enableCreateExerciseDraft) {
                this.createModalOpen = true;
                var wire = resolveWire(this);
                if (wire && typeof wire.resetCreateForm === 'function') {
                    wire.resetCreateForm();
                }

                return;
            }

            this.createSubmitting = false;
            this.createExerciseDraftHadAttachments = false;
            this.createModalOpen = true;
            var self = this;
            var wire = resolveWire(this);
            if (!wire || typeof this.createExerciseDraftPrepareOpen !== 'function') {
                return;
            }

            this.createExerciseDraftPrepareOpen(wire, async function (hasDraft) {
                if (!hasDraft && typeof wire.resetCreateForm === 'function') {
                    await wire.resetCreateForm();
                }
            });
        },
        libraryJsonUrl: options.libraryJsonUrl || '',
        sessionUsageJsonUrl: options.sessionUsageJsonUrl || '',
        detailsMode: !!options.detailsMode,
        detailExerciseId: options.detailExerciseId || null,
        exercisesIndexUrl: options.exercisesIndexUrl || '',
        sessionUsage: {
            loading: false,
            loaded: false,
            rows: [],
            stats: emptySessionUsageStats(),
            pagination: emptySessionUsagePagination(),
            patientOptions: [],
            injuryOptions: [],
            filters: emptySessionUsageFilters(),
        },
        sessionUsageWatchReady: false,
        sessionUsageFetchSeq: 0,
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
                  pinnedCount: Number(options.initialStats.pinnedCount) || 0,
              }
            : null,
        libraryFetchSeq: 0,
        pinSubmitting: false,
        _filterTimer: null,
        get pinsAtLimit() {
            var count = Number(this.serverStats?.pinnedCount) || 0;
            return count >= 15;
        },
        pinButtonTitle(exercise) {
            if (!exercise) {
                return '';
            }
            if (exercise.is_pinned) {
                return 'Unpin exercise';
            }
            if (this.pinsAtLimit) {
                return 'Maximum 15 pinned exercises';
            }
            return 'Pin exercise';
        },
        async toggleExercisePin(exercise) {
            if (!exercise || !exercise.can_pin || this.pinSubmitting) {
                return;
            }
            if (!exercise.is_pinned && this.pinsAtLimit) {
                return;
            }

            var wire = resolveWire(this);
            if (!wire || typeof wire.togglePin !== 'function') {
                return;
            }

            var id = Number(exercise.id);
            var nextPinned = !exercise.is_pinned;
            this.pinSubmitting = true;
            exercise.is_pinned = nextPinned;
            if (this.serverStats) {
                var current = Number(this.serverStats.pinnedCount) || 0;
                this.serverStats.pinnedCount = Math.max(0, current + (nextPinned ? 1 : -1));
            }
            this.sortExercisesByName();

            try {
                await wire.togglePin(id);
            } catch (e) {
                exercise.is_pinned = !nextPinned;
                if (this.serverStats) {
                    var rolled = Number(this.serverStats.pinnedCount) || 0;
                    this.serverStats.pinnedCount = Math.max(0, rolled + (nextPinned ? -1 : 1));
                }
                this.sortExercisesByName();
            } finally {
                this.pinSubmitting = false;
            }
        },
        init() {
            var self = this;

            if (typeof window.theralinkModalDraftMixin === 'function') {
                Object.assign(this, window.theralinkModalDraftMixin({
                    prefix: 'editExercise',
                    key: function (wire, component) {
                        return 'modal-edit-exercise:' + (component.editingExerciseIdLocal ?? 0);
                    },
                    fields: [],
                    snapshotExtra: function (wire, component) {
                        return {
                            editDraft: clonePlainPayload(component.editDraft),
                            editingExerciseIdLocal: component.editingExerciseIdLocal,
                        };
                    },
                    applyExtra: function (wire, draft, component) {
                        component.editingExerciseIdLocal = draft.editingExerciseIdLocal ?? null;
                        component.editDraft = draft.editDraft
                            ? clonePlainPayload(draft.editDraft)
                            : emptyEditDraft();
                    },
                    alpineShow: 'editModalOpen',
                    isSubmitting: function (component) {
                        return component.editSubmitting;
                    },
                    onCancel: function (wire, component) {
                        component.closeEditModalFromServer();
                    },
                }));

                if (options.enableCreateExerciseDraft) {
                    Object.assign(this, window.theralinkModalDraftMixin({
                        prefix: 'createExercise',
                        key: 'modal-create-exercise:global',
                        fields: [
                            'createData.name',
                            'createData.desc',
                            'createData.instructions',
                            'createData.video_url',
                            'createData.target_munscle',
                            'createData.body_area',
                            'createData.difficulety_klevel',
                            'createData.equipment_needed',
                            'createData.is_active',
                        ],
                        alpineShow: 'createModalOpen',
                        wireResetMethod: 'resetCreateForm',
                        isSubmitting: function (component) {
                            return component.createSubmitting;
                        },
                        snapshotExtra: function (wire) {
                            return {
                                createDocumentsHadAttachments: Array.isArray(wire.createDocuments)
                                    && wire.createDocuments.length > 0,
                            };
                        },
                        applyExtra: function (wire, draft, component) {
                            component.createExerciseDraftHadAttachments = !!draft.createDocumentsHadAttachments;
                        },
                    }));
                }
            }

            this.sortExercisesByName();
            var schedule = function () {
                self.scheduleLibraryRefetch();
            };
            this.$watch('search', schedule);
            this.$watch('selectedBodyArea', schedule);
            this.$watch('selectedDifficulty', schedule);
            this.$watch('librarySource', schedule);
            this.$watch('activeStatus', schedule);

            // Hydrate library stats (+ rows) after SPA navigate. Server seed can
            // miss Alpine binding when exercises.js races; silent fetch with stats
            // fills the stat cards without a loading flash.
            if (! self.detailsMode && self.libraryJsonUrl) {
                self.$nextTick(function () {
                    self.refreshLibraryFromJson(true, false, true);
                });
            }

            if (self.detailsMode) {
                var usageFilterKeys = [
                    'search',
                    'patient_user_id',
                    'injury_id',
                    'date_preset',
                    'date_from',
                    'date_to',
                ];
                usageFilterKeys.forEach(function (key) {
                    self.$watch('sessionUsage.filters.' + key, function (next, prev) {
                        if (!self.sessionUsageWatchReady || next === prev) {
                            return;
                        }
                        self.loadSessionUsagePage(1);
                    });
                });
                self.loadSessionUsagePage(1).finally(function () {
                    self.sessionUsageWatchReady = true;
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
                var aPinned = a && a.is_pinned ? 1 : 0;
                var bPinned = b && b.is_pinned ? 1 : 0;
                if (aPinned !== bPinned) {
                    return bPinned - aPinned;
                }

                return String(a.name).localeCompare(String(b.name), undefined, { sensitivity: 'base' });
            });
        },
        buildLibraryQueryUrl(page, withStats) {
            var url = new URL(this.libraryJsonUrl, window.location.origin);
            url.searchParams.set('page', String(page));
            url.searchParams.set('per_page', String(EXERCISE_PAGE_SIZE));
            if (withStats) {
                url.searchParams.set('with_stats', '1');
            }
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
        async refreshLibraryFromJson(silent, append, withStats) {
            if (!this.libraryJsonUrl) {
                return;
            }
            append = !!append;
            withStats = !!withStats;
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
                var res = await fetch(this.buildLibraryQueryUrl(nextPage, withStats), {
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
                if (payload.stats && typeof payload.stats === 'object') {
                    this.serverStats = {
                        total: Number(payload.stats.total) || 0,
                        defaultLibrary: Number(payload.stats.defaultLibrary) || 0,
                        myCustom: Number(payload.stats.myCustom) || 0,
                        myActive: Number(payload.stats.myActive) || 0,
                        myInactive: Number(payload.stats.myInactive) || 0,
                        pinnedCount: Number(payload.stats.pinnedCount) || 0,
                    };
                }
                // Guard: never replace a populated library with a suspicious empty
                // payload when no filters are active (SPA race / transient API blip).
                // Stats above still apply so stat cards hydrate.
                if (
                    !append &&
                    rows.length === 0 &&
                    Array.isArray(this.exercises) &&
                    this.exercises.length > 0 &&
                    typeof this.hasActiveFilters === 'function' &&
                    !this.hasActiveFilters()
                ) {
                    return;
                }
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
            return this.exercises;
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
            return this.detailsMode ? this.sessionUsage.rows : [];
        },
        get sessionUsagePatientOptions() {
            return this.sessionUsage.patientOptions || [];
        },
        get sessionUsageCaseOptions() {
            return this.sessionUsage.injuryOptions || [];
        },
        get sessionUsageStats() {
            return this.sessionUsage.stats || emptySessionUsageStats();
        },
        get sessionUsagePagination() {
            var pagination = this.sessionUsage.pagination || emptySessionUsagePagination();

            return {
                total: Number(pagination.total) || 0,
                per_page: Number(pagination.per_page) || SESSION_USAGE_PAGE_SIZE,
                current_page: Number(pagination.current_page) || 1,
                last_page: Number(pagination.last_page) || 1,
                from: Number(pagination.from) || 0,
                to: Number(pagination.to) || 0,
            };
        },
        get sessionUsagePageRows() {
            return this.sessionUsage.rows || [];
        },
        sessionUsageFiltersPayload() {
            var filters = this.sessionUsage.filters || emptySessionUsageFilters();

            return {
                search: String(filters.search || '').trim(),
                patient_user_id: String(filters.patient_user_id || '').trim(),
                injury_id: String(filters.injury_id || '').trim(),
                date_preset: String(filters.date_preset || 'all'),
                date_from: String(filters.date_from || '').trim(),
                date_to: String(filters.date_to || '').trim(),
            };
        },
        applySessionUsageResult(result) {
            if (!result) {
                return;
            }
            this.sessionUsage.rows = Array.isArray(result.rows) ? result.rows : [];
            if (result.stats && typeof result.stats === 'object') {
                this.sessionUsage.stats = {
                    total: Number(result.stats.total) || 0,
                    unique_patients: Number(result.stats.unique_patients) || 0,
                    unique_sessions: Number(result.stats.unique_sessions) || 0,
                    date_from: result.stats.date_from || null,
                    date_to: result.stats.date_to || null,
                };
            }
            if (result.pagination && typeof result.pagination === 'object') {
                this.sessionUsage.pagination = {
                    current_page: Number(result.pagination.current_page) || 1,
                    last_page: Number(result.pagination.last_page) || 1,
                    per_page: Number(result.pagination.per_page) || SESSION_USAGE_PAGE_SIZE,
                    total: Number(result.pagination.total) || 0,
                    from: Number(result.pagination.from) || 0,
                    to: Number(result.pagination.to) || 0,
                    has_more_pages: !!result.pagination.has_more_pages,
                    capped: !!result.pagination.capped,
                    full_total: Number(result.pagination.full_total) || 0,
                };
            }
            if (Array.isArray(result.patient_filter_options)) {
                this.sessionUsage.patientOptions = result.patient_filter_options;
            }
            if (Array.isArray(result.injury_filter_options)) {
                this.sessionUsage.injuryOptions = result.injury_filter_options;
            }
        },
        async loadSessionUsagePage(page) {
            if (!this.detailsMode || !this.detailExerciseId) {
                return;
            }
            if (!this.sessionUsageJsonUrl) {
                return;
            }
            var seq = ++this.sessionUsageFetchSeq;
            this.sessionUsage.loading = true;
            try {
                var url = new URL(this.sessionUsageJsonUrl, window.location.origin);
                url.searchParams.set('page', String(page));
                var filters = this.sessionUsageFiltersPayload();
                Object.keys(filters).forEach(function (key) {
                    var value = filters[key];
                    if (value === null || value === undefined || value === '') {
                        return;
                    }
                    url.searchParams.set(key, String(value));
                });
                var csrf = document.querySelector('meta[name="csrf-token"]');
                var headers = {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                };
                if (csrf && csrf.getAttribute('content')) {
                    headers['X-CSRF-TOKEN'] = csrf.getAttribute('content');
                }
                var res = await fetch(url.toString(), {
                    credentials: 'same-origin',
                    headers: headers,
                });
                if (seq !== this.sessionUsageFetchSeq) {
                    return;
                }
                if (!res.ok) {
                    return;
                }
                var result = await res.json();
                if (seq !== this.sessionUsageFetchSeq) {
                    return;
                }
                if (result && result.ok) {
                    this.applySessionUsageResult(result);
                }
            } finally {
                if (seq === this.sessionUsageFetchSeq) {
                    this.sessionUsage.loading = false;
                    this.sessionUsage.loaded = true;
                }
            }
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
            if (this.sessionUsageWatchReady) {
                this.loadSessionUsagePage(1);
            }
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
            var pagination = this.sessionUsage.pagination || emptySessionUsagePagination();
            if (page < 1 || page > pagination.last_page || page === pagination.current_page) {
                return;
            }
            this.loadSessionUsagePage(page);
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
                this.activeStatus !== 'all'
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
            }
            this.resetExercisePaging();
        },
        openEditModal(exercise) {
            if (!exercise || !exercise.can_edit) {
                return;
            }

            var draftKey = 'modal-edit-exercise:' + exercise.id;
            var hasDraft = window.Alpine
                && window.Alpine.store('formDrafts')
                && window.Alpine.store('formDrafts').get(draftKey) != null;

            if (hasDraft) {
                this.editingExerciseIdLocal = exercise.id;
                this.editModalOpen = true;
                var self = this;
                this.$nextTick(function () {
                    var wire = resolveWire(self);
                    if (wire && typeof self.editExerciseDraftRestore === 'function') {
                        self.editExerciseDraftRestore(wire);
                    }
                });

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

            var wire = resolveWire(this);
            if (wire && typeof this.editExerciseDraftCancel === 'function') {
                this.editExerciseDraftCancel(wire);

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
                    await this.refreshLibraryFromJson(true, false, true);
                    if (typeof this.editExerciseDraftHandleSaved === 'function') {
                        this.editExerciseDraftHandleSaved(wire);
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
