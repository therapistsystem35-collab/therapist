/**
 * Admin exercises library (Pattern B1) — uses shared createExerciseLibraryList.
 */
window.adminExercisesPage = function (payload) {
    payload = payload || {};
    var notSpecified = 'Not specified';
    var Lib = window.TheraLinkExerciseLibrary || {};
    var createList =
        Lib.createExerciseLibraryList || window.createExerciseLibraryList || null;

    function toNullableTrimmedString(value) {
        if (value === null || value === undefined) {
            return null;
        }
        var text = String(value).trim();

        return text === '' ? null : text;
    }

    function toBoolean(value, fallback) {
        if (value === null || value === undefined || value === '') {
            return fallback;
        }

        return !!value;
    }

    function selectOrNotSpecified(value) {
        var text = toNullableTrimmedString(value);

        return text === null ? notSpecified : text;
    }

    function defaultEditDraft() {
        return {
            name: null,
            desc: null,
            instructions: null,
            video_url: null,
            target_munscle: notSpecified,
            body_area: notSpecified,
            difficulety_klevel: notSpecified,
            equipment_needed: null,
            creater_type: 'me',
            creater_therapist_user_id: '',
            creater_other_label: '',
            is_active: true,
            is_default: false,
        };
    }

    var listApi =
        typeof createList === 'function'
            ? createList({
                  initialRows: payload.exercises || [],
                  initialMeta: payload.meta || {
                      current_page: 1,
                      last_page: 1,
                      per_page: 36,
                      total: Array.isArray(payload.exercises) ? payload.exercises.length : 0,
                      has_more: false,
                  },
                  libraryJsonUrl: payload.libraryJsonUrl || '',
                  buildQueryUrl: function (self, page) {
                      var url = new URL(self.libraryJsonUrl, window.location.origin);
                      url.searchParams.set('page', String(page));
                      url.searchParams.set('per_page', String(Number(self.meta.per_page) || 36));
                      if (String(self.search || '').trim() !== '') {
                          url.searchParams.set('q', String(self.search).trim());
                      }
                      if (String(self.bodyArea || '') !== '') {
                          url.searchParams.set('body_area', String(self.bodyArea));
                      }
                      if (String(self.difficulty || '') !== '') {
                          url.searchParams.set('difficulty', String(self.difficulty));
                      }
                      if (self.activeFilter && self.activeFilter !== 'all') {
                          url.searchParams.set('active_status', self.activeFilter);
                      }
                      if (self.defaultFilter && self.defaultFilter !== 'all') {
                          url.searchParams.set('default_filter', self.defaultFilter);
                      }

                      return url.toString();
                  },
                  applyStats: function (self, stats) {
                      self.stats = {
                          total: Number(stats.total) || 0,
                          active: Number(stats.active) || 0,
                          inactive: Number(stats.inactive) || 0,
                          default_library: Number(stats.default_library) || 0,
                          with_images: Number(stats.with_images) || 0,
                          without_images: Number(stats.without_images) || 0,
                      };
                  },
                  applyFilterOptions: function (self, filterOptions) {
                      self.bodyAreas = filterOptions.body_areas || self.bodyAreas;
                      self.difficulties = filterOptions.difficulties || self.difficulties;
                      self.targetMuscles = filterOptions.target_muscles || self.targetMuscles;
                  },
              })
            : {
                  exercises: payload.exercises || [],
                  meta: payload.meta || {},
                  libraryJsonUrl: payload.libraryJsonUrl || '',
                  libraryLoading: false,
                  scheduleLibraryRefetch: function () {},
                  refetchLibrary: function () {},
                  sortExercisesByName: function () {},
                  formatCount: function (n) {
                      return String(Number(n) || 0);
                  },
                  formatBodyAreaLabel: function (v) {
                      return v || '';
                  },
                  formatTargetMuscleLabel: function (v) {
                      return v || '';
                  },
                  formatDifficultyLabel: function (v) {
                      return v || '';
                  },
              };

    // Object literal (not Object.assign): assign invokes source getters and breaks meta access.
    return {
        ...listApi,
        createModalOpen: false,
        editModalOpen: false,
        exerciseCreateSubmitting: false,
        exerciseEditSubmitting: false,
        /** @type {number|null} */
        editingCardId: null,
        /** @type {number|null} */
        editingExerciseIdLocal: null,
        editDraft: defaultEditDraft(),
        currentUserId:
            payload.currentUserId === null || payload.currentUserId === undefined
                ? null
                : Number(payload.currentUserId),
        therapistUserIds: Array.isArray(payload.therapistUserIds)
            ? payload.therapistUserIds.map(function (id) {
                  return Number(id);
              })
            : [],
        stats: payload.stats || {
            total: 0,
            active: 0,
            inactive: 0,
            default_library: 0,
            with_images: 0,
            without_images: 0,
        },
        bodyAreas: (payload.filterOptions && payload.filterOptions.body_areas) || [],
        difficulties: (payload.filterOptions && payload.filterOptions.difficulties) || [],
        targetMuscles: (payload.filterOptions && payload.filterOptions.target_muscles) || [],
        exerciseDetailUrlSample: payload.exerciseDetailUrlSample || '',
        search: '',
        bodyArea: '',
        difficulty: '',
        activeFilter: 'all',
        defaultFilter: 'all',
        init() {
            var self = this;
            this.sortExercisesByName();
            var schedule = function () {
                self.scheduleLibraryRefetch();
            };
            this.$watch('search', schedule);
            this.$watch('bodyArea', schedule);
            this.$watch('difficulty', schedule);
            this.$watch('activeFilter', schedule);
            this.$watch('defaultFilter', schedule);
        },
        closeCreateModal() {
            if (this.exerciseCreateSubmitting) {
                return;
            }
            this.createModalOpen = false;
            this.$wire.resetCreateForm();
        },
        closeCreateModalFromServer() {
            this.exerciseCreateSubmitting = false;
            this.createModalOpen = false;
            this.$wire.resetCreateForm();
        },
        closeEditModal() {
            if (this.exerciseEditSubmitting) {
                return;
            }
            this.editModalOpen = false;
            this.editingExerciseIdLocal = null;
            this.editDraft = defaultEditDraft();
            this.$wire.resetEditForm();
        },
        closeEditModalFromServer() {
            this.exerciseEditSubmitting = false;
            this.editModalOpen = false;
            this.editingExerciseIdLocal = null;
            this.editDraft = defaultEditDraft();
        },
        openEditExerciseModal(ex) {
            var id = ex && ex.id !== null && ex.id !== undefined ? Number(ex.id) : null;
            if (id === null || isNaN(id)) {
                return;
            }

            this.editingExerciseIdLocal = id;
            this.editingCardId = id;
            this.editDraft = this.mapCardRowToEditData(ex);

            var self = this;
            this.$wire
                .loadExerciseEditFields(id)
                .then(function (fields) {
                    if (self.editingCardId !== id) {
                        return;
                    }

                    if (fields && typeof fields === 'object') {
                        self.editDraft.desc = toNullableTrimmedString(fields.desc);
                        self.editDraft.instructions = toNullableTrimmedString(fields.instructions);
                        self.editDraft.video_url = toNullableTrimmedString(fields.video_url);
                    }

                    self.editModalOpen = true;
                    self.editingCardId = null;
                })
                .catch(function () {
                    if (self.editingCardId === id) {
                        self.editingCardId = null;
                    }
                });
        },
        applyEditCreaterTypeSideEffects() {
            if (!this.editDraft || typeof this.editDraft !== 'object') {
                return;
            }

            if (this.editDraft.creater_type === 'me') {
                this.editDraft.is_default = true;
            } else if (this.editDraft.creater_type === 'therapist') {
                this.editDraft.is_default = false;
            }

            if (this.editDraft.creater_type !== 'therapist') {
                this.editDraft.creater_therapist_user_id = '';
            }

            if (this.editDraft.creater_type !== 'other') {
                this.editDraft.creater_other_label = '';
            }
        },
        submitEditExercise(formEl) {
            if (this.exerciseEditSubmitting) {
                return;
            }
            if (!formEl || !formEl.reportValidity()) {
                return;
            }
            if (this.editingExerciseIdLocal === null || isNaN(Number(this.editingExerciseIdLocal))) {
                return;
            }

            this.applyEditCreaterTypeSideEffects();

            var self = this;
            this.exerciseEditSubmitting = true;
            this.$wire
                .submitEditExerciseFromClient(Number(this.editingExerciseIdLocal), this.editDraft)
                .finally(function () {
                    self.exerciseEditSubmitting = false;
                });
        },
        mapCardRowToEditData(ex) {
            var uid =
                ex && ex.user_id !== null && ex.user_id !== undefined && String(ex.user_id).trim() !== ''
                    ? Number(ex.user_id)
                    : null;
            if (uid !== null && isNaN(uid)) {
                uid = null;
            }

            var createrType = 'me';
            var createrTherapistUserId = '';
            var createrOtherLabel = '';
            var currentUserId =
                this.currentUserId !== null && this.currentUserId !== undefined ? Number(this.currentUserId) : null;

            if (uid !== null) {
                if (currentUserId !== null && !isNaN(currentUserId) && uid === currentUserId) {
                    createrType = 'me';
                } else if (Array.isArray(this.therapistUserIds) && this.therapistUserIds.includes(uid)) {
                    createrType = 'therapist';
                    createrTherapistUserId = String(uid);
                } else {
                    createrType = 'other';
                    createrOtherLabel =
                        ex && ex.creater_owner_label ? String(ex.creater_owner_label) : 'Linked user #' + String(uid);
                }
            }

            var isDefault = toBoolean(ex && ex.is_default, false);
            if (createrType === 'me') {
                isDefault = true;
            } else if (createrType === 'therapist') {
                isDefault = false;
            }

            return {
                name: toNullableTrimmedString(ex && ex.name),
                desc: toNullableTrimmedString(ex && ex.desc),
                instructions: toNullableTrimmedString(ex && ex.instructions),
                video_url: toNullableTrimmedString(ex && ex.video_url),
                target_munscle: selectOrNotSpecified(ex && ex.target_munscle),
                body_area: selectOrNotSpecified(ex && ex.body_area),
                difficulety_klevel: selectOrNotSpecified(ex && ex.difficulety_klevel),
                equipment_needed: toNullableTrimmedString(ex && ex.equipment_needed),
                creater_type: createrType,
                creater_therapist_user_id: createrTherapistUserId,
                creater_other_label: createrOtherLabel,
                is_active: toBoolean(ex && ex.is_active, true),
                is_default: isDefault,
            };
        },
        hasActiveClientFilters() {
            return (
                String(this.search || '').trim() !== '' ||
                String(this.bodyArea || '') !== '' ||
                String(this.difficulty || '') !== '' ||
                this.activeFilter !== 'all' ||
                this.defaultFilter !== 'all'
            );
        },
        applyLibraryUpdate() {
            this.refetchLibrary(false);
        },
        loadMoreCards() {
            this.loadMoreLibraryCards();
        },
        get filteredExercises() {
            return this.exercises;
        },
        get visibleFilteredExercises() {
            return this.exercises;
        },
        get hasMoreFilteredCards() {
            return !!this.meta?.has_more;
        },
        get matchedTotal() {
            return Number(this.meta?.total) || 0;
        },
        clearFilters() {
            if (this._filterTimer) {
                clearTimeout(this._filterTimer);
                this._filterTimer = null;
            }
            this.search = '';
            this.bodyArea = '';
            this.difficulty = '';
            this.activeFilter = 'all';
            this.defaultFilter = 'all';
            this.refetchLibrary(false);
        },
        exerciseDetailHref(id) {
            var sample = this.exerciseDetailUrlSample;
            if (!sample) {
                return '#';
            }
            var url = new URL(sample, window.location.origin);
            url.searchParams.set('exercise_id', String(id));

            return url.toString();
        },
    };
};
