window.physioExercisesPage = function (options) {
    options = options || {};

    var EXERCISE_PAGE_SIZE = 48;

    // Physio Status filter baseline (server: ExerciseLibraryQueryData::PHYSIO_DEFAULT_ACTIVE_STATUS).
    var DEFAULT_ACTIVE_STATUS = 'active';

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

    var Lib = window.TheraLinkExerciseLibrary || {};
    var formatBodyAreaLabel = Lib.formatBodyAreaLabel || function (v) { return v || ''; };
    var formatTargetMuscleLabel = Lib.formatTargetMuscleLabel || function (v) { return v || ''; };
    var formatDifficultyLabel = Lib.formatDifficultyLabel || function (v) { return v || ''; };
    var formatCountShared = Lib.formatCount || function (n) { return String(Number(n) || 0); };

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

    function normalizeStats(stats) {
        stats = stats || {};

        return {
            total: Number(stats.total) || 0,
            active: Number(stats.active) || 0,
            defaultLibrary: Number(stats.defaultLibrary) || 0,
            defaultActive: Number(stats.defaultActive) || 0,
            myCustom: Number(stats.myCustom) || 0,
            myActive: Number(stats.myActive) || 0,
            myInactive: Number(stats.myInactive) || 0,
        };
    }

    function emptyBulkConfirm() {
        return {
            open: false,
            isActive: false,
            loading: false,
            submitting: false,
            defaultCount: 0,
            customCount: 0,
            total: 0,
            libraryModeChanged: false,
        };
    }

    var createList = Lib.createExerciseLibraryList || window.createExerciseLibraryList || null;
    var listApi =
        typeof createList === 'function'
            ? createList({
                  initialRows: Array.isArray(options.initialRows) ? options.initialRows : [],
                  initialMeta: options.initialMeta,
                  libraryJsonUrl: options.libraryJsonUrl || '',
                  loadingKey: 'loadingList',
                  pinSort: true,
                  buildQueryUrl: function (self, page, extras) {
                      extras = extras || {};
                      var url = new URL(self.libraryJsonUrl, window.location.origin);
                      url.searchParams.set('page', String(page));
                      url.searchParams.set('per_page', String(EXERCISE_PAGE_SIZE));
                      if (extras.withStats) {
                          url.searchParams.set('with_stats', '1');
                      }
                      if (trimmed(self.search) !== '') {
                          url.searchParams.set('q', trimmed(self.search));
                      }
                      if (self.selectedBodyArea !== '') {
                          url.searchParams.set('body_area', self.selectedBodyArea);
                      }
                      if (self.selectedTargetMuscle !== '') {
                          url.searchParams.set('target_muscle', self.selectedTargetMuscle);
                      }
                      if (self.selectedDifficulty !== '') {
                          url.searchParams.set('difficulty', self.selectedDifficulty);
                      }
                      if (self.selectedSort !== 'name') {
                          url.searchParams.set('sort', self.selectedSort);
                      }
                      if (self.librarySource !== 'all') {
                          url.searchParams.set('library_source', self.librarySource);
                      }
                      if (self.activeStatus !== DEFAULT_ACTIVE_STATUS) {
                          url.searchParams.set('active_status', self.activeStatus);
                      }

                      return url.toString();
                  },
                  applyStats: function (self, stats) {
                      self.serverStats = normalizeStats(stats);
                  },
                  applyFilterOptions: function (self, filterOptions) {
                      if (filterOptions.target_muscles_by_body_area && typeof filterOptions.target_muscles_by_body_area === 'object') {
                          self.targetMusclesByBodyArea = filterOptions.target_muscles_by_body_area;
                      }
                  },
                  shouldGuardEmptyReplace: function (self) {
                      // After a visibility write an empty baseline result is real, not a transient blip.
                      if (self.skipEmptyGuardOnce) {
                          self.skipEmptyGuardOnce = false;

                          return false;
                      }

                      return typeof self.hasActiveFilters === 'function' && !self.hasActiveFilters();
                  },
              })
            : {
                  exercises: Array.isArray(options.initialRows) ? [...options.initialRows] : [],
                  meta: {
                      current_page: 1,
                      last_page: 1,
                      per_page: EXERCISE_PAGE_SIZE,
                      total: 0,
                      has_more: false,
                  },
                  libraryJsonUrl: options.libraryJsonUrl || '',
                  loadingList: false,
                  scheduleLibraryRefetch: function () {},
                  refetchLibrary: async function () {},
                  sortExercisesByName: function () {},
                  loadMoreLibraryCards: function () {},
                  formatBodyAreaLabel: formatBodyAreaLabel,
                  formatTargetMuscleLabel: formatTargetMuscleLabel,
                  formatDifficultyLabel: formatDifficultyLabel,
                  formatCount: formatCountShared,
              };

    // Use an object literal (not Object.assign) so getters stay as getters.
    // Object.assign invokes source getters during copy — matchedTotal/libraryStats
    // then read `this.meta` on the plain source object and throw.
    return {
        ...listApi,
        search: '',
        selectedBodyArea: '',
        selectedTargetMuscle: '',
        selectedDifficulty: '',
        selectedSort: 'name',
        librarySource: 'all',
        activeStatus: DEFAULT_ACTIVE_STATUS,
        selectMode: false,
        filtersPanelOpen: false,
        libraryView: 'grid',
        selectedIds: {},
        visibilitySubmitting: false,
        skipEmptyGuardOnce: false,
        bulkConfirm: emptyBulkConfirm(),
        editModalOpen: false,
        editSubmitting: false,
        editingExerciseIdLocal: null,
        createExerciseDraftRestored: false,
        createExerciseDraftNote: '',
        createExerciseDraftHadAttachments: false,
        editExerciseDraftRestored: false,
        editExerciseDraftNote: '',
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
        targetMusclesByBodyArea: options.targetMusclesByBodyArea && typeof options.targetMusclesByBodyArea === 'object'
            ? options.targetMusclesByBodyArea
            : {},
        pinnedCount: 0,
        hasUrlFilterState: false,
        serverStats: options.initialStats && typeof options.initialStats === 'object'
            ? normalizeStats(options.initialStats)
            : null,
        pinSubmitting: false,
        get pinsAtLimit() {
            var count = Number(this.pinnedCount) || 0;
            return count >= 15;
        },
        exerciseMeta(exercise) {
            if (!exercise) {
                return '';
            }
            var muscle = exercise.target_munscle ? this.formatTargetMuscleLabel(exercise.target_munscle) : '';
            var area = exercise.body_area ? this.formatBodyAreaLabel(exercise.body_area) : '';

            return [muscle, area].filter(function (part) { return !!part; }).join(' · ');
        },
        difficultyDots(exercise) {
            var level = String(exercise && exercise.difficulety_klevel ? exercise.difficulety_klevel : '').toLowerCase();
            var ranks = { beginner: 1, easy: 2, intermediate: 3, advanced: 4, expert: 5 };

            return ranks[level] || 0;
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
        exerciseById(id) {
            var numeric = Number(id);
            return (this.exercises || []).find(function (row) {
                return Number(row.id) === numeric;
            });
        },
        toggleExercisePinFromMenu(detail) {
            var exercise = this.exerciseById(detail && detail.id);
            if (exercise) {
                return this.toggleExercisePin(exercise);
            }
        },
        toggleExerciseActiveFromMenu(detail) {
            var exercise = this.exerciseById(detail && detail.id);
            if (exercise) {
                return this.toggleExerciseActive(exercise);
            }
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
                var current = Number(this.pinnedCount) || 0;
                this.pinnedCount = Math.max(0, current + (nextPinned ? 1 : -1));
            }

            try {
                await wire.togglePin(id);
            } catch (e) {
                exercise.is_pinned = !nextPinned;
                if (this.serverStats) {
                    var rolled = Number(this.pinnedCount) || 0;
                    this.pinnedCount = Math.max(0, rolled + (nextPinned ? -1 : 1));
                }
            } finally {
                this.pinSubmitting = false;
            }
        },
        init() {
            var self = this;
            this.applyUrlState();

            if (typeof window.theralinkModalDraftMixin === 'function') {
                Object.assign(this, window.theralinkModalDraftMixin({
                    prefix: 'editExercise',
                    key: function (wire, component) {
                        return 'modal-edit-exercise:' + (component.editingExerciseIdLocal ?? 0);
                    },
                    fields: [
                        'editData.name',
                        'editData.desc',
                        'editData.instructions',
                        'editData.video_url',
                        'editData.target_munscle',
                        'editData.body_area',
                        'editData.difficulety_klevel',
                        'editData.equipment_needed',
                        'editData.is_active',
                    ],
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

            var schedule = function () {
                self.syncUrlState();
                self.scheduleLibraryRefetch();
            };
            this.$watch('search', schedule);
            this.$watch('selectedBodyArea', function () {
                self.clearInvalidTargetMuscle();
                schedule();
            });
            this.$watch('selectedTargetMuscle', schedule);
            this.$watch('selectedDifficulty', schedule);
            this.$watch('selectedSort', schedule);
            this.$watch('librarySource', schedule);
            this.$watch('activeStatus', schedule);
            this.$nextTick(function () {
                self.initLoadMoreObserver();
                if (self.hasUrlFilterState) {
                    self.refetchLibrary(false, { withStats: true });
                }
            });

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
        resetExercisePaging() {
            // Server pagination: filter changes reload page 1 via scheduleLibraryRefetch.
        },
        loadMore() {
            this.loadMoreLibraryCards();
        },
        refreshLibraryFromJson(silent, append, withStats) {
            return this.refetchLibrary(!!append, {
                silent: !!silent,
                withStats: !!withStats,
            });
        },
        get filteredExercises() {
            return this.exercises;
        },
        get matchedTotal() {
            return Number(this.meta?.total) || 0;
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
            var presetValues = [];
            if (this.selectedBodyArea !== '' && this.targetMusclesByBodyArea[this.selectedBodyArea]) {
                presetValues = this.targetMusclesByBodyArea[this.selectedBodyArea];
            } else if (this.targetMusclesByBodyArea && Object.keys(this.targetMusclesByBodyArea).length > 0) {
                Object.keys(this.targetMusclesByBodyArea).forEach(function (area) {
                    presetValues = presetValues.concat(this.targetMusclesByBodyArea[area] || []);
                }, this);
            } else {
                presetValues = Array.isArray(this.targetMusclePresetValues) ? this.targetMusclePresetValues : [];
            }

            return uniqueSorted(presetValues);
        },
        get visibleFilteredExercises() {
            return this.filteredExercises;
        },
        get hasMoreFilteredExercises() {
            return !!this.meta?.has_more;
        },
        /** Aggregates from server stats when available (full library, not just loaded pages). */
        get libraryStats() {
            if (this.serverStats) {
                return {
                    total: this.serverStats.total,
                    active: this.serverStats.active,
                    defaultLibrary: this.serverStats.defaultLibrary,
                    defaultActive: this.serverStats.defaultActive,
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
            var active = 0;
            var defaultLibrary = 0;
            var defaultActive = 0;
            var myCustom = 0;
            var myActive = 0;
            var myInactive = 0;

            rows.forEach(function (e) {
                if (e.is_active) {
                    active += 1;
                }
                if (e.is_default) {
                    defaultLibrary += 1;
                    if (e.is_active) {
                        defaultActive += 1;
                    }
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
                active: active,
                defaultLibrary: defaultLibrary,
                defaultActive: defaultActive,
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
            return formatCountShared(n);
        },
        applyUrlState() {
            var params = new URLSearchParams(window.location.search || '');
            this.hasUrlFilterState = [
                'q',
                'search',
                'library_source',
                'active_status',
                'body_area',
                'target_muscle',
                'difficulty',
                'sort',
            ].some(function (key) { return params.has(key); });
            this.search = params.get('q') || params.get('search') || '';
            this.librarySource = ['all', 'default', 'mine'].indexOf(params.get('library_source')) >= 0 ? params.get('library_source') : 'all';
            this.activeStatus = ['all', 'active', 'inactive'].indexOf(params.get('active_status')) >= 0 ? params.get('active_status') : DEFAULT_ACTIVE_STATUS;
            this.selectedBodyArea = params.get('body_area') || '';
            this.selectedTargetMuscle = params.get('target_muscle') || '';
            this.selectedDifficulty = params.get('difficulty') || '';
            this.selectedSort = ['name', 'difficulty', 'recent'].indexOf(params.get('sort')) >= 0 ? params.get('sort') : 'name';
            this.clearInvalidTargetMuscle();
        },
        syncUrlState() {
            var url = new URL(window.location.href);
            var params = url.searchParams;
            [
                'q',
                'library_source',
                'active_status',
                'body_area',
                'target_muscle',
                'difficulty',
                'sort',
                'page',
            ].forEach(function (key) { params.delete(key); });
            if (trimmed(this.search) !== '') params.set('q', trimmed(this.search));
            if (this.librarySource !== 'all') params.set('library_source', this.librarySource);
            if (this.activeStatus !== DEFAULT_ACTIVE_STATUS) params.set('active_status', this.activeStatus);
            if (this.selectedBodyArea !== '') params.set('body_area', this.selectedBodyArea);
            if (this.selectedTargetMuscle !== '') params.set('target_muscle', this.selectedTargetMuscle);
            if (this.selectedDifficulty !== '') params.set('difficulty', this.selectedDifficulty);
            if (this.selectedSort !== 'name') params.set('sort', this.selectedSort);
            window.history.replaceState({}, '', url.toString());
        },
        clearInvalidTargetMuscle() {
            if (this.selectedTargetMuscle === '') {
                return;
            }
            if (this.targetMuscleOptions.indexOf(this.selectedTargetMuscle) === -1) {
                this.selectedTargetMuscle = '';
            }
        },
        applyTargetMuscleFilter(targetMuscle) {
            this.selectedTargetMuscle = trimmed(targetMuscle);
        },
        get activeFilterChips() {
            var chips = [];
            if (trimmed(this.search) !== '') chips.push({ key: 'search', label: 'Search: ' + trimmed(this.search) });
            if (this.librarySource !== 'all') chips.push({ key: 'librarySource', label: this.librarySource === 'mine' ? 'My exercises' : 'Default library' });
            if (this.activeStatus !== DEFAULT_ACTIVE_STATUS) chips.push({ key: 'activeStatus', label: this.activeStatus === 'all' ? 'Active + inactive' : 'Inactive only' });
            if (this.selectedBodyArea !== '') chips.push({ key: 'bodyArea', label: 'Area: ' + this.formatBodyAreaLabel(this.selectedBodyArea) });
            if (this.selectedTargetMuscle !== '') chips.push({ key: 'targetMuscle', label: 'Muscle: ' + this.formatTargetMuscleLabel(this.selectedTargetMuscle) });
            if (this.selectedDifficulty !== '') chips.push({ key: 'difficulty', label: 'Difficulty: ' + this.formatDifficultyLabel(this.selectedDifficulty) });
            if (this.selectedSort !== 'name') chips.push({ key: 'sort', label: this.selectedSort === 'recent' ? 'Recently added' : 'Difficulty sort' });
            return chips;
        },
        removeFilterChip(key) {
            if (key === 'search') this.search = '';
            if (key === 'librarySource') this.librarySource = 'all';
            if (key === 'activeStatus') this.activeStatus = DEFAULT_ACTIVE_STATUS;
            if (key === 'bodyArea') this.selectedBodyArea = '';
            if (key === 'targetMuscle') this.selectedTargetMuscle = '';
            if (key === 'difficulty') this.selectedDifficulty = '';
            if (key === 'sort') this.selectedSort = 'name';
        },
        initLoadMoreObserver() {
            if (!this.$refs || !this.$refs.exerciseScrollSentinel || typeof IntersectionObserver !== 'function') {
                return;
            }
            if (this.exerciseLoadMoreObserver && typeof this.exerciseLoadMoreObserver.disconnect === 'function') {
                this.exerciseLoadMoreObserver.disconnect();
            }
            var self = this;
            var observer = new IntersectionObserver(function (entries) {
                if (entries.some(function (entry) { return entry.isIntersecting; })) {
                    self.loadMore();
                }
            }, { rootMargin: '400px 0px' });
            observer.observe(this.$refs.exerciseScrollSentinel);
            this.exerciseLoadMoreObserver = observer;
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
                this.selectedTargetMuscle !== '' ||
                this.selectedDifficulty !== '' ||
                this.selectedSort !== 'name' ||
                this.activeStatus !== DEFAULT_ACTIVE_STATUS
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
            this.selectedTargetMuscle = '';
            this.selectedDifficulty = '';
            this.selectedSort = 'name';
            this.librarySource = 'all';
            this.activeStatus = DEFAULT_ACTIVE_STATUS;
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
        currentFilterParams() {
            return {
                q: trimmed(this.search),
                body_area: this.selectedBodyArea,
                target_muscle: this.selectedTargetMuscle,
                difficulty: this.selectedDifficulty,
                library_source: this.librarySource,
                active_status: this.activeStatus,
            };
        },
        activeToggleLabel(exercise) {
            return exercise && exercise.is_active ? 'Deactivate' : 'Activate';
        },
        activeToggleTitle(exercise) {
            if (!exercise) {
                return '';
            }
            if (exercise.is_default) {
                return exercise.is_active
                    ? 'Hide from your library and the assign picker. Existing sessions are not affected.'
                    : 'Show in your library and the assign picker again.';
            }

            return exercise.is_active
                ? 'Mark inactive. Existing sessions are not affected.'
                : 'Mark active again.';
        },
        async reloadAfterVisibilityWrite() {
            this.skipEmptyGuardOnce = true;
            try {
                await this.refetchLibrary(false, { withStats: true, silent: true });
            } finally {
                this.skipEmptyGuardOnce = false;
            }
        },
        /** Refresh stats and match count only, so a toggled card stays in place until the next filter change. */
        async refreshVisibilityCounts() {
            if (!this.libraryJsonUrl) {
                return;
            }
            try {
                var res = await fetch(this.buildLibraryQueryUrl(1, { withStats: true }), {
                    credentials: 'same-origin',
                    headers: Lib.jsonFetchHeaders ? Lib.jsonFetchHeaders() : { Accept: 'application/json' },
                });
                if (!res.ok) {
                    return;
                }
                var result = await res.json();
                if (result && result.stats) {
                    this.serverStats = normalizeStats(result.stats);
                }
                if (result && result.meta && this.meta) {
                    this.meta.total = Number(result.meta.total) || 0;
                }
            } catch (e) {
                // Counts refresh on the next list load.
            }
        },
        async toggleExerciseActive(exercise) {
            if (!exercise || !exercise.can_toggle_active || this.visibilitySubmitting) {
                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.setExerciseActive !== 'function') {
                return;
            }

            var next = !exercise.is_active;
            this.visibilitySubmitting = true;
            exercise.is_active = next;
            try {
                var result = await wire.setExerciseActive(Number(exercise.id), next);
                if (!result || !result.ok) {
                    exercise.is_active = !next;

                    return;
                }
                await this.refreshVisibilityCounts();
            } catch (e) {
                exercise.is_active = !next;
                if (typeof wire.notifyClientError === 'function') {
                    wire.notifyClientError(formatWireError(e));
                }
            } finally {
                this.visibilitySubmitting = false;
            }
        },
        toggleSelectMode() {
            this.selectMode = !this.selectMode;
            if (!this.selectMode) {
                this.clearSelection();
            }
        },
        isSelected(exercise) {
            return !!(exercise && this.selectedIds[exercise.id]);
        },
        toggleSelected(exercise) {
            if (!exercise || !exercise.can_toggle_active) {
                return;
            }
            var next = Object.assign({}, this.selectedIds);
            if (next[exercise.id]) {
                delete next[exercise.id];
            } else {
                next[exercise.id] = true;
                this.selectMode = true;
            }
            this.selectedIds = next;
        },
        selectAllOnScreen() {
            var next = {};
            (this.exercises || []).forEach(function (e) {
                if (e.can_toggle_active) {
                    next[e.id] = true;
                }
            });
            this.selectedIds = next;
        },
        clearSelection() {
            this.selectedIds = {};
        },
        get selectedCount() {
            return Object.keys(this.selectedIds).length;
        },
        selectedExerciseRows() {
            var ids = this.selectedIds || {};
            return (this.exercises || []).filter(function (exercise) {
                return !!ids[exercise.id];
            });
        },
        selectedHasActive() {
            return this.selectedExerciseRows().some(function (exercise) {
                return !!exercise.is_active;
            });
        },
        selectedHasInactive() {
            return this.selectedExerciseRows().some(function (exercise) {
                return !exercise.is_active;
            });
        },
        async setSelectedActive(isActive) {
            if (this.selectedCount === 0 || this.visibilitySubmitting) {
                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.setSelectedExercisesActive !== 'function') {
                return;
            }
            var ids = Object.keys(this.selectedIds).map(function (id) { return Number(id); });
            this.visibilitySubmitting = true;
            try {
                var result = await wire.setSelectedExercisesActive(ids, !!isActive);
                if (result && result.ok) {
                    this.clearSelection();
                    await this.reloadAfterVisibilityWrite();
                }
            } catch (e) {
                if (typeof wire.notifyClientError === 'function') {
                    wire.notifyClientError(formatWireError(e));
                }
            } finally {
                this.visibilitySubmitting = false;
            }
        },
        async openFilterBulkConfirm(isActive) {
            var wire = resolveWire(this);
            if (!wire || typeof wire.previewFilteredExercisesActive !== 'function') {
                return;
            }
            this.bulkConfirm = Object.assign(emptyBulkConfirm(), { open: true, isActive: !!isActive, loading: true });
            try {
                var result = await wire.previewFilteredExercisesActive(this.currentFilterParams(), !!isActive);
                if (!result || !result.ok) {
                    this.bulkConfirm = emptyBulkConfirm();

                    return;
                }
                this.bulkConfirm.defaultCount = Number(result.change.default_count) || 0;
                this.bulkConfirm.customCount = Number(result.change.custom_count) || 0;
                this.bulkConfirm.total = Number(result.change.total) || 0;
                this.bulkConfirm.libraryModeChanged = !!result.change.library_mode_changed;
            } catch (e) {
                this.bulkConfirm = emptyBulkConfirm();
                if (typeof wire.notifyClientError === 'function') {
                    wire.notifyClientError(formatWireError(e));
                }
            } finally {
                this.bulkConfirm.loading = false;
            }
        },
        closeFilterBulkConfirm() {
            if (this.bulkConfirm.submitting) {
                return;
            }
            this.bulkConfirm = emptyBulkConfirm();
        },
        async confirmFilterBulk() {
            if (this.bulkConfirm.loading || this.bulkConfirm.submitting || this.bulkConfirm.total === 0) {
                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.setFilteredExercisesActive !== 'function') {
                return;
            }
            this.bulkConfirm.submitting = true;
            try {
                var result = await wire.setFilteredExercisesActive(this.currentFilterParams(), this.bulkConfirm.isActive);
                if (result && result.ok) {
                    this.clearSelection();
                    this.bulkConfirm.submitting = false;
                    this.bulkConfirm = emptyBulkConfirm();
                    await this.reloadAfterVisibilityWrite();
                }
            } catch (e) {
                if (typeof wire.notifyClientError === 'function') {
                    wire.notifyClientError(formatWireError(e));
                }
            } finally {
                this.bulkConfirm.submitting = false;
            }
        },
        pluralExercises(count) {
            return this.formatCount(count) + (Number(count) === 1 ? ' exercise' : ' exercises');
        },
        get filterScopeDescription() {
            return this.hasActiveFilters()
                ? 'every exercise matching your current filters, including ones not loaded on screen'
                : 'every exercise in your library';
        },
        async openEditModal(exercise) {
            if (!exercise || !exercise.can_edit) {
                return;
            }

            var wire = resolveWire(this);
            if (!wire || typeof wire.openEditExercise !== 'function') {
                if (wire && typeof wire.notifyClientError === 'function') {
                    wire.notifyClientError('Could not connect to the page. Please refresh.');
                }

                return;
            }

            this.editingExerciseIdLocal = exercise.id;

            try {
                // The server fills editData from the record, so every field (video URL included)
                // is prefilled the same way as on the details page.
                await wire.openEditExercise(Number(exercise.id));
            } catch (e) {
                this.editingExerciseIdLocal = null;
                if (typeof wire.notifyClientError === 'function') {
                    wire.notifyClientError(formatWireError(e));
                }

                return;
            }

            if (this.editingExerciseIdLocal !== exercise.id) {
                return;
            }

            this.editModalOpen = true;

            if (typeof this.editExerciseDraftHasStored === 'function' && this.editExerciseDraftHasStored(wire)) {
                var self = this;
                this.$nextTick(function () {
                    self.editExerciseDraftRestore(wire);
                });
            }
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
        closeEditModalAccidentally(formEl) {
            if (this.editSubmitting) {
                return;
            }

            var wire = resolveWire(this);
            if (wire && typeof window.theralinkSyncMappedFormToWire === 'function' && formEl) {
                window.theralinkSyncMappedFormToWire(wire, formEl);
            }

            if (wire && typeof this.editExerciseDraftAccidentalClose === 'function') {
                this.editExerciseDraftAccidentalClose(wire);

                return;
            }

            this.closeEditModalFromServer();
        },
        closeEditModalFromServer() {
            this.editModalOpen = false;
            this.editingExerciseIdLocal = null;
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
            if (!wire || typeof wire.saveEditExercise !== 'function') {
                if (wire && typeof wire.notifyClientError === 'function') {
                    wire.notifyClientError('Could not connect to the page. Please refresh.');
                }

                return;
            }

            if (typeof window.theralinkSyncMappedFormToWire === 'function') {
                window.theralinkSyncMappedFormToWire(wire, formEl);
            }

            this.editSubmitting = true;
            try {
                var updateResult = await wire.saveEditExercise();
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
