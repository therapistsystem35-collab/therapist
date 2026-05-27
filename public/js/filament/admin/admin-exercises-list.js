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

    return {
        createModalOpen: false,
        editModalOpen: false,
        exerciseCreateSubmitting: false,
        exerciseEditSubmitting: false,
        /** @type {number|null} */
        editingCardId: null,
        exercises: payload.exercises || [],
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
        initialVisibleCards: 30,
        loadMoreStep: 20,
        visibleCardCount: 30,
        search: '',
        bodyArea: '',
        difficulty: '',
        activeFilter: 'all',
        defaultFilter: 'all',
        init() {
            var self = this;
            adminExerciseEditInstallLivewireHook();
            this.sortExercisesByName();
            this.resetCardPagination();
            var reset = function () {
                self.resetCardPagination();
            };
            this.$watch('search', reset);
            this.$watch('bodyArea', reset);
            this.$watch('difficulty', reset);
            this.$watch('activeFilter', reset);
            this.$watch('defaultFilter', reset);
            this.$watch('editModalOpen', function (open) {
                if (!open || !adminExerciseEditDebugEnabled()) {
                    return;
                }
                var trace = window.__adminExerciseEditTrace;
                adminExerciseEditLog('7', 'Alpine $watch: editModalOpen became true', trace);
            });
        },
        closeCreateModal() {
            if (this.exerciseCreateSubmitting) {
                return;
            }
            this.createModalOpen = false;
            this.$wire.resetCreateForm();
        },
        closeEditModal() {
            if (this.exerciseEditSubmitting) {
                return;
            }
            this.editModalOpen = false;
            this.$wire.resetEditForm();
        },
        openEditExerciseModal(ex) {
            var self = this;
            var id = ex && ex.id !== null && ex.id !== undefined ? Number(ex.id) : null;
            if (id === null || isNaN(id)) {
                adminExerciseEditLog('2', 'openEditExerciseModal aborted — invalid id', null, { ex: ex });
                return;
            }

            var trace = adminExerciseEditStartTrace(id);
            var payloadJson = JSON.stringify(ex);

            adminExerciseEditLog('2', 'openEditExerciseModal entered', trace, {
                exerciseId: id,
                exerciseName: ex && ex.name,
            });

            this.editingCardId = id;
            adminExerciseEditLog('3', 'before $wire.prefillEditExercise (Livewire round-trip starts)', trace, {
                payloadBytes: payloadJson.length,
            });

            this.$wire
                .prefillEditExercise(payloadJson)
                .then(function () {
                    adminExerciseEditLog(
                        '4',
                        'prefillEditExercise promise resolved (network + server + morph done)',
                        trace,
                    );
                    self.editModalOpen = true;
                    adminExerciseEditLog('5', 'editModalOpen set to true', trace);
                    self.$nextTick(function () {
                        adminExerciseEditLog('6', '$nextTick after editModalOpen (DOM should show modal)', trace, {
                            overlayOpen: !!document.querySelector('#edit-admin-exercise-title')?.closest('.tm-overlay.is-open'),
                        });
                        adminExerciseEditClearTrace(trace);
                    });
                })
                .catch(function (err) {
                    adminExerciseEditLog('ERR', 'prefillEditExercise failed', trace, {
                        error: err && err.message ? err.message : String(err),
                    });
                    adminExerciseEditClearTrace(trace);
                })
                .finally(function () {
                    self.editingCardId = null;
                    adminExerciseEditLog('8', 'finally — editingCardId cleared (button loading state off)', trace);
                });
        },
        applyLibraryUpdate(detail) {
            if (!detail) {
                return;
            }
            if (Array.isArray(detail.exercises)) {
                this.exercises = detail.exercises;
                this.sortExercisesByName();
            }
            if (detail.stats && typeof detail.stats === 'object') {
                this.stats = {
                    total: Number(detail.stats.total) || 0,
                    active: Number(detail.stats.active) || 0,
                    inactive: Number(detail.stats.inactive) || 0,
                    default_library: Number(detail.stats.default_library) || 0,
                    with_images: Number(detail.stats.with_images) || 0,
                };
            }
            if (detail.filterOptions && typeof detail.filterOptions === 'object') {
                this.bodyAreas = detail.filterOptions.body_areas || this.bodyAreas;
                this.difficulties = detail.filterOptions.difficulties || this.difficulties;
                this.targetMuscles = detail.filterOptions.target_muscles || this.targetMuscles;
            }
            this.resetCardPagination();
        },
        resetCardPagination() {
            var self = this;
            this.$nextTick(function () {
                var total = self.filteredExercises.length;
                self.visibleCardCount = Math.min(self.initialVisibleCards, total);
            });
        },
        loadMoreCards() {
            var total = this.filteredExercises.length;
            this.visibleCardCount = Math.min(this.visibleCardCount + this.loadMoreStep, total);
        },
        get filteredExercises() {
            var list = this.exercises;
            var q = this.search.trim().toLowerCase();
            if (q !== '') {
                list = list.filter(function (ex) {
                    return [
                        ex.name,
                        ex.desc,
                        ex.instructions,
                        ex.target_munscle,
                        ex.body_area,
                        ex.equipment_needed,
                        ex.difficulety_klevel,
                    ]
                        .map(function (v) {
                            return (v === null || v === undefined ? '' : v).toString().toLowerCase();
                        })
                        .join(' ')
                        .includes(q);
                });
            }
            if (this.bodyArea !== '') {
                var ba = this.bodyArea;
                list = list.filter(function (ex) {
                    return (ex.body_area || '') === ba;
                });
            }
            if (this.difficulty !== '') {
                var dl = this.difficulty;
                list = list.filter(function (ex) {
                    return (ex.difficulety_klevel || '') === dl;
                });
            }
            if (this.activeFilter === 'active') {
                list = list.filter(function (ex) {
                    return ex.is_active === true;
                });
            } else if (this.activeFilter === 'inactive') {
                list = list.filter(function (ex) {
                    return ex.is_active === false;
                });
            }
            if (this.defaultFilter === 'default') {
                list = list.filter(function (ex) {
                    return ex.is_default === true;
                });
            } else if (this.defaultFilter === 'custom') {
                list = list.filter(function (ex) {
                    return ex.is_default === false;
                });
            }

            return list;
        },
        get visibleFilteredExercises() {
            return this.filteredExercises.slice(0, this.visibleCardCount);
        },
        get hasMoreFilteredCards() {
            return this.filteredExercises.length > this.visibleCardCount;
        },
        clearFilters() {
            this.search = '';
            this.bodyArea = '';
            this.difficulty = '';
            this.activeFilter = 'all';
            this.defaultFilter = 'all';
            this.resetCardPagination();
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
