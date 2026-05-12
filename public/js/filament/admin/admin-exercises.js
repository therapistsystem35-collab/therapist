window.adminExercisesPage = function (payload) {
    payload = payload || {};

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

    function emptyForm() {
        return {
            name: '',
            desc: '',
            instructions: '',
            target_munscle: '',
            body_area: '',
            difficulety_klevel: '',
            equipment_needed: '',
            is_active: true,
            is_default: true,
        };
    }

    return {
        exercises: Array.isArray(payload.exercises) ? [...payload.exercises] : [],
        bodyAreas: (payload.filterOptions && payload.filterOptions.body_areas) || [],
        difficulties: (payload.filterOptions && payload.filterOptions.difficulties) || [],
        targetMuscles: (payload.filterOptions && payload.filterOptions.target_muscles) || [],
        stats: {
            total: Number((payload.stats && payload.stats.total) || 0),
            active: Number((payload.stats && payload.stats.active) || 0),
            inactive: Number((payload.stats && payload.stats.inactive) || 0),
            default_library: Number((payload.stats && payload.stats.default_library) || 0),
            with_images: Number((payload.stats && payload.stats.with_images) || 0),
        },
        exerciseDetailUrlSample: payload.exerciseDetailUrlSample || '',
        savingCreate: false,
        savingEdit: false,
        toastVisible: false,
        toastMessage: '',
        toastTone: 'success',
        toastTimer: null,
        initialVisibleCards: 30,
        loadMoreStep: 20,
        visibleCardCount: 30,
        search: '',
        bodyArea: '',
        difficulty: '',
        activeFilter: 'all',
        defaultFilter: 'all',
        showCreateModal: false,
        showEditModal: false,
        editingExerciseId: null,
        createForm: emptyForm(),
        editForm: emptyForm(),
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
        openCreateModal() {
            this.createForm = emptyForm();
            this.showCreateModal = true;
        },
        closeCreateModal() {
            if (this.savingCreate) {
                return;
            }
            this.showCreateModal = false;
        },
        openEditModal(ex) {
            this.editingExerciseId = ex.id;
            this.editForm = {
                name: ex.name || '',
                desc: ex.desc || '',
                instructions: ex.instructions || '',
                target_munscle: ex.target_munscle || '',
                body_area: ex.body_area || '',
                difficulety_klevel: ex.difficulety_klevel || '',
                equipment_needed: ex.equipment_needed || '',
                is_active: ex.is_active === true,
                is_default: ex.is_default === true,
            };
            this.showEditModal = true;
        },
        closeEditModal() {
            if (this.savingEdit) {
                return;
            }
            this.showEditModal = false;
            this.editingExerciseId = null;
        },
        closeAnyExerciseModal() {
            if (this.savingCreate || this.savingEdit) {
                return;
            }
            if (this.showCreateModal) {
                this.closeCreateModal();
            }
            if (this.showEditModal) {
                this.closeEditModal();
            }
        },
        normalizeExercisePayload(form) {
            return {
                name: String(form.name || '').trim(),
                desc: form.desc || '',
                instructions: form.instructions || '',
                target_munscle: form.target_munscle || '',
                body_area: form.body_area || '',
                difficulety_klevel: form.difficulety_klevel || '',
                equipment_needed: form.equipment_needed || '',
                is_active: !!form.is_active,
                is_default: !!form.is_default,
            };
        },
        applyLibraryRefresh(result) {
            if (!result) {
                return;
            }
            if (Array.isArray(result.exercises)) {
                this.exercises = result.exercises;
                this.sortExercisesByName();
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
            this.resetCardPagination();
        },
        showToast(message, tone) {
            this.toastMessage = message;
            this.toastTone = tone === 'danger' ? 'danger' : 'success';
            this.toastVisible = true;
            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
            }
            var self = this;
            this.toastTimer = setTimeout(function () {
                self.toastVisible = false;
            }, 4800);
        },
        async submitCreate() {
            console.log('[admin-exercises] submitCreate fired');
            if (this.savingCreate) {
                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.createExercise !== 'function') {
                console.error('[admin-exercises] $wire missing or createExercise not a function', wire);
                this.showToast('Could not connect to the page. Please refresh.', 'danger');

                return;
            }
            this.savingCreate = true;
            try {
                var result = await wire.createExercise(this.normalizeExercisePayload(this.createForm));
                console.log('[admin-exercises] createExercise response', result);
                if (result && result.ok) {
                    this.applyLibraryRefresh(result);
                    this.showCreateModal = false;
                    this.showToast('Exercise created successfully.', 'success');
                } else {
                    this.showToast(
                        result && result.error ? String(result.error) : 'Could not create exercise.',
                        'danger',
                    );
                }
            } catch (e) {
                console.error('[admin-exercises] createExercise threw', e);
                this.showToast(formatWireError(e), 'danger');
            } finally {
                this.savingCreate = false;
            }
        },
        async submitEdit() {
            console.log('[admin-exercises] submitEdit fired', { editingId: this.editingExerciseId });
            if (this.savingEdit || this.editingExerciseId === null) {
                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.updateExercise !== 'function') {
                console.error('[admin-exercises] $wire missing or updateExercise not a function', wire);
                this.showToast('Could not connect to the page. Please refresh.', 'danger');

                return;
            }
            this.savingEdit = true;
            try {
                var result = await wire.updateExercise(
                    this.editingExerciseId,
                    this.normalizeExercisePayload(this.editForm),
                );
                console.log('[admin-exercises] updateExercise response', result);
                if (result && result.ok) {
                    this.applyLibraryRefresh(result);
                    this.showEditModal = false;
                    this.editingExerciseId = null;
                    this.showToast('Exercise updated successfully.', 'success');
                } else {
                    this.showToast(
                        result && result.error ? String(result.error) : 'Could not update exercise.',
                        'danger',
                    );
                }
            } catch (e) {
                console.error('[admin-exercises] updateExercise threw', e);
                this.showToast(formatWireError(e), 'danger');
            } finally {
                this.savingEdit = false;
            }
        },
    };
};
