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
                return;
            }
            this.editingCardId = id;
            this.$wire
                .prefillEditExercise(JSON.stringify(ex))
                .then(function () {
                    self.editModalOpen = true;
                })
                .finally(function () {
                    self.editingCardId = null;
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
