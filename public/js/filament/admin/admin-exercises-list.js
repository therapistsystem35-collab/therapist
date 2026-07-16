/**
 * Edit-modal open timing. Filter DevTools console by: [admin-exercise-edit]
 * Disable: ?edit_debug=0 or localStorage.setItem('adminExerciseEditDebug', '0')
 * Force on:  ?edit_debug=1 or window.ADMIN_EXERCISE_EDIT_DEBUG = true
 */
function adminExerciseEditDebugEnabled() {
    try {
        if (window.ADMIN_EXERCISE_EDIT_DEBUG === false) {
            return false;
        }
        if (window.ADMIN_EXERCISE_EDIT_DEBUG === true) {
            return true;
        }
        var params = new URLSearchParams(window.location.search);
        if (params.get('edit_debug') === '0') {
            return false;
        }
        if (params.get('edit_debug') === '1') {
            return true;
        }
        if (window.localStorage.getItem('adminExerciseEditDebug') === '0') {
            return false;
        }
        if (window.localStorage.getItem('adminExerciseEditDebug') === '1') {
            return true;
        }
    } catch (e) {
        return true;
    }

    return true;
}

function adminExerciseEditLog(step, message, trace, extra) {
    if (!adminExerciseEditDebugEnabled()) {
        return;
    }

    var elapsed =
        trace && typeof trace.t0 === 'number' ? '+' + Math.round(performance.now() - trace.t0) + 'ms' : '';
    var payload = { step: step, msg: message, elapsed: elapsed };
    if (extra && typeof extra === 'object') {
        Object.keys(extra).forEach(function (key) {
            payload[key] = extra[key];
        });
    }
    console.log('[admin-exercise-edit][' + step + ']', payload);
}

function adminExerciseEditStartTrace(exerciseId) {
    var trace = {
        id: 'edit-' + Date.now() + '-' + exerciseId,
        exerciseId: exerciseId,
        t0: performance.now(),
    };
    window.__adminExerciseEditTrace = trace;

    return trace;
}

function adminExerciseEditClearTrace(trace) {
    if (window.__adminExerciseEditTrace && trace && window.__adminExerciseEditTrace.id === trace.id) {
        window.__adminExerciseEditTrace = null;
    }
}

function adminExerciseEditInstallLivewireHook() {
    if (!adminExerciseEditDebugEnabled() || window.__adminExerciseEditLivewireHooked) {
        return;
    }

    window.__adminExerciseEditLivewireHooked = true;

    document.addEventListener('livewire:init', function () {
        if (typeof Livewire === 'undefined' || typeof Livewire.hook !== 'function') {
            return;
        }

        Livewire.hook('commit', function (_ref) {
            var succeed = _ref.succeed;
            var commit = _ref.commit;

            if (!window.__adminExerciseEditTrace || !commit || !Array.isArray(commit.calls)) {
                return;
            }

            var isPrefill = commit.calls.some(function (call) {
                return call && call.method === 'prefillEditExercise';
            });

            if (!isPrefill) {
                return;
            }

            var trace = window.__adminExerciseEditTrace;

            adminExerciseEditLog('4a', 'Livewire commit queued (prefillEditExercise)', trace);

            succeed(function () {
                adminExerciseEditLog('4b', 'Livewire succeed — server finished, DOM morph starting', trace);
                requestAnimationFrame(function () {
                    requestAnimationFrame(function () {
                        adminExerciseEditLog(
                            '4c',
                            'after morph + paint (2× rAF)',
                            trace,
                        );
                    });
                });
            });
        });
    });
}

window.adminExercisesPage = function (payload) {
    payload = payload || {};
    var notSpecified = 'Not specified';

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

    function selectOrNotSpecified(value) {
        var text = value === null || value === undefined ? '' : String(value).trim();
        return text === '' ? notSpecified : text;
    }

    function toNullableTrimmedString(value) {
        var text = value === null || value === undefined ? '' : String(value).trim();
        return text;
    }

    function toBoolean(value, fallback) {
        if (typeof value === 'boolean') {
            return value;
        }
        if (value === 1 || value === '1' || value === 'true') {
            return true;
        }
        if (value === 0 || value === '0' || value === 'false') {
            return false;
        }
        return fallback;
    }

    function defaultEditDraft() {
        return {
            name: '',
            desc: '',
            instructions: '',
            target_munscle: notSpecified,
            body_area: notSpecified,
            difficulety_klevel: notSpecified,
            equipment_needed: '',
            creater_type: 'me',
            creater_therapist_user_id: '',
            creater_other_label: '',
            is_active: true,
            is_default: false,
        };
    }

    return {
        createModalOpen: false,
        editModalOpen: false,
        exerciseCreateSubmitting: false,
        exerciseEditSubmitting: false,
        /** @type {number|null} */
        editingCardId: null,
        /** @type {number|null} */
        editingExerciseIdLocal: null,
        editDraft: defaultEditDraft(),
        exercises: payload.exercises || [],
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
        },
        bodyAreas: (payload.filterOptions && payload.filterOptions.body_areas) || [],
        difficulties: (payload.filterOptions && payload.filterOptions.difficulties) || [],
        targetMuscles: (payload.filterOptions && payload.filterOptions.target_muscles) || [],
        exerciseDetailUrlSample: payload.exerciseDetailUrlSample || '',
        meta: payload.meta || {
            current_page: 1,
            last_page: 1,
            per_page: 36,
            total: Array.isArray(payload.exercises) ? payload.exercises.length : 0,
            has_more: false,
        },
        libraryLoading: false,
        libraryFetchSeq: 0,
        _filterTimer: null,
        search: '',
        bodyArea: '',
        difficulty: '',
        activeFilter: 'all',
        defaultFilter: 'all',
        init() {
            var self = this;
            adminExerciseEditInstallLivewireHook();
            this.sortExercisesByName();
            var schedule = function () {
                self.scheduleLibraryRefetch();
            };
            this.$watch('search', schedule);
            this.$watch('bodyArea', schedule);
            this.$watch('difficulty', schedule);
            this.$watch('activeFilter', schedule);
            this.$watch('defaultFilter', schedule);
            this.$watch('editModalOpen', function (open) {
                if (!open || !adminExerciseEditDebugEnabled()) {
                    return;
                }
                var trace = window.__adminExerciseEditTrace;
                adminExerciseEditLog('7', 'Alpine $watch: editModalOpen became true', trace);
            });
        },
        scheduleLibraryRefetch() {
            var self = this;
            if (this._filterTimer) {
                clearTimeout(this._filterTimer);
            }
            this._filterTimer = setTimeout(function () {
                self.refetchLibrary(false);
            }, 250);
        },
        closeCreateModal() {
            if (this.exerciseCreateSubmitting) {
                return;
            }
            this.createModalOpen = false;
            this.$wire.resetCreateForm();
        },
        /** Server success event — always close (submitting flag may still be true until $wire.finally). */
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
            var self = this;
            var id = ex && ex.id !== null && ex.id !== undefined ? Number(ex.id) : null;
            if (id === null || isNaN(id)) {
                adminExerciseEditLog('2', 'openEditExerciseModal aborted — invalid id', null, { ex: ex });
                return;
            }

            var trace = adminExerciseEditStartTrace(id);

            adminExerciseEditLog('2', 'openEditExerciseModal entered', trace, {
                exerciseId: id,
                exerciseName: ex && ex.name,
            });

            this.editingExerciseIdLocal = id;
            this.editDraft = this.mapCardRowToEditData(ex);
            adminExerciseEditLog('3', 'Alpine editDraft prefilled (no Livewire call on open)', trace, {
                cardExerciseId: id,
            });

            this.editModalOpen = true;
            adminExerciseEditLog('4', 'editModalOpen set to true — form is Alpine-only until submit', trace);
            adminExerciseEditLog('5', 'edit modal visible', trace);

            this.$nextTick(function () {
                adminExerciseEditLog('6', '$nextTick after editModalOpen (DOM should show modal)', trace, {
                    overlayOpen: !!document.querySelector('#edit-admin-exercise-title')?.closest('.tm-overlay.is-open'),
                });
                adminExerciseEditClearTrace(trace);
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
        applyLibraryUpdate(detail) {
            if (!detail) {
                return;
            }

            // Livewire named-event payloads are usually an object; occasionally a single-element array.
            var data = detail;
            if (Array.isArray(detail)) {
                data = detail.length === 1 && detail[0] && typeof detail[0] === 'object' ? detail[0] : detail;
            }

            if (data.stats && typeof data.stats === 'object') {
                this.stats = {
                    total: Number(data.stats.total) || 0,
                    active: Number(data.stats.active) || 0,
                    inactive: Number(data.stats.inactive) || 0,
                    default_library: Number(data.stats.default_library) || 0,
                    with_images: Number(data.stats.with_images) || 0,
                };
            }
            if (data.filterOptions && typeof data.filterOptions === 'object') {
                this.bodyAreas = data.filterOptions.body_areas || this.bodyAreas;
                this.difficulties = data.filterOptions.difficulties || this.difficulties;
                this.targetMuscles = data.filterOptions.target_muscles || this.targetMuscles;
            }

            // Create/update/delete refresh is unfiltered page 1. Re-fetch only when Alpine filters
            // are active so the list stays filtered; otherwise apply the event payload directly
            // (avoids a Livewire remorph race that left an empty ghost card beside the new one).
            if (this.hasActiveClientFilters()) {
                this.refetchLibrary(false);

                return;
            }

            if (Array.isArray(data.exercises)) {
                this.exercises = data.exercises.filter(function (row) {
                    return row && row.id !== null && row.id !== undefined;
                });
                this.sortExercisesByName();
            }
            if (data.meta && typeof data.meta === 'object') {
                this.meta = {
                    current_page: Number(data.meta.current_page) || 1,
                    last_page: Number(data.meta.last_page) || 1,
                    per_page: Number(data.meta.per_page) || 36,
                    total: Number(data.meta.total) || 0,
                    has_more: !!data.meta.has_more,
                };
            }
        },
        libraryFilterPayload(page, append) {
            return {
                page: page,
                search: this.search,
                body_area: this.bodyArea,
                difficulty: this.difficulty,
                active_filter: this.activeFilter,
                default_filter: this.defaultFilter,
                append: !!append,
            };
        },
        applyFetchResult(result, append) {
            if (!result || typeof result !== 'object') {
                return;
            }
            var rows = Array.isArray(result.exercises) ? result.exercises : [];
            if (append) {
                this.exercises = this.exercises.concat(rows);
            } else {
                this.exercises = rows;
            }
            this.sortExercisesByName();
            if (result.meta && typeof result.meta === 'object') {
                this.meta = {
                    current_page: Number(result.meta.current_page) || 1,
                    last_page: Number(result.meta.last_page) || 1,
                    per_page: Number(result.meta.per_page) || 36,
                    total: Number(result.meta.total) || 0,
                    has_more: !!result.meta.has_more,
                };
            }
            if (result.stats && typeof result.stats === 'object') {
                this.stats = {
                    total: Number(result.stats.total) || 0,
                    active: Number(result.stats.active) || 0,
                    inactive: Number(result.stats.inactive) || 0,
                    default_library: Number(result.stats.default_library) || 0,
                    with_images: Number(result.stats.with_images) || 0,
                };
            }
            if (result.filterOptions && typeof result.filterOptions === 'object') {
                this.bodyAreas = result.filterOptions.body_areas || this.bodyAreas;
                this.difficulties = result.filterOptions.difficulties || this.difficulties;
                this.targetMuscles = result.filterOptions.target_muscles || this.targetMuscles;
            }
        },
        async refetchLibrary(append) {
            if (!this.$wire || typeof this.$wire.fetchLibraryPage !== 'function') {
                return;
            }
            var seq = ++this.libraryFetchSeq;
            var nextPage = append ? Number(this.meta.current_page || 1) + 1 : 1;
            if (append && !this.meta.has_more) {
                return;
            }
            this.libraryLoading = true;
            try {
                var result = await this.$wire.fetchLibraryPage(this.libraryFilterPayload(nextPage, append));
                if (seq !== this.libraryFetchSeq) {
                    return;
                }
                this.applyFetchResult(result, !!append);
            } finally {
                if (seq === this.libraryFetchSeq) {
                    this.libraryLoading = false;
                }
            }
        },
        loadMoreCards() {
            if (this.libraryLoading || !this.meta.has_more) {
                return;
            }
            this.refetchLibrary(true);
        },
        /** Server already filtered; alias kept for Blade bindings. */
        get filteredExercises() {
            return this.exercises;
        },
        get visibleFilteredExercises() {
            return this.exercises;
        },
        get hasMoreFilteredCards() {
            return !!this.meta.has_more;
        },
        get matchedTotal() {
            return Number(this.meta.total) || 0;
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
            // Force unfiltered page 1 — do not rely on watches alone (x-model.debounce can re-apply a stale search).
            this.refetchLibrary(false);
        },
        sortExercisesByName() {
            this.exercises = [...this.exercises].sort(function (a, b) {
                return String(a.name).localeCompare(String(b.name), undefined, { sensitivity: 'base' });
            });
        },
        formatCount(n) {
            try {
                return new Intl.NumberFormat().format(Number(n) || 0);
            } catch (e) {
                return String(Number(n) || 0);
            }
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
        formatBodyAreaLabel: formatBodyAreaLabel,
        formatTargetMuscleLabel: formatTargetMuscleLabel,
        formatDifficultyLabel: formatDifficultyLabel,
    };
};
