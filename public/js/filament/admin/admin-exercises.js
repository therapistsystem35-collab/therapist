window.adminExercisesPage = function (payload) {
    payload = payload || {};

    /** Realistic limits for the admin exercise form (kept in sync with backend rules). */
    var LIMITS = {
        nameMin: 1,
        nameMax: 120,
        descMax: 1000,
        instructionsMax: 4000,
        targetMuscleMax: 255,
        bodyAreaMax: 255,
        difficultyMax: 255,
        equipmentMax: 150,
    };

    var NOT_SPECIFIED = 'Not specified';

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

    /** Livewire expects a plain JSON object (Alpine proxies can drop keys when passed raw). */
    function clonePlainPayload(obj) {
        return JSON.parse(JSON.stringify(obj));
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
            creater_therapist_user_id: '',
            creater_me_user_id: '',
        };
    }

    function emptyForm() {
        return {
            name: '',
            desc: '',
            instructions: '',
            target_munscle: NOT_SPECIFIED,
            body_area: NOT_SPECIFIED,
            difficulety_klevel: NOT_SPECIFIED,
            equipment_needed: '',
            creater_type: 'none',
            creater_therapist_user_id: '',
            creater_other_label: '',
            is_active: true,
            is_default: true,
        };
    }

    /** Returns either {} (valid) or an errors object describing the first violation per field. */
    function validateFormShape(form) {
        var errors = emptyFieldErrors();
        var ok = true;

        var name = String(form.name || '').trim();
        if (name.length < LIMITS.nameMin) {
            errors.name = 'Name is required.';
            ok = false;
        } else if (name.length > LIMITS.nameMax) {
            errors.name = 'Name must be at most ' + LIMITS.nameMax + ' characters.';
            ok = false;
        }

        var desc = form.desc === null || form.desc === undefined ? '' : String(form.desc);
        if (desc.length > LIMITS.descMax) {
            errors.desc = 'Description must be at most ' + LIMITS.descMax + ' characters.';
            ok = false;
        }

        var instructions = form.instructions === null || form.instructions === undefined ? '' : String(form.instructions);
        if (instructions.length > LIMITS.instructionsMax) {
            errors.instructions = 'Instructions must be at most ' + LIMITS.instructionsMax + ' characters.';
            ok = false;
        }

        var tm = String(form.target_munscle || '').trim();
        if (tm.length > LIMITS.targetMuscleMax) {
            errors.target_munscle = 'Target muscle must be at most ' + LIMITS.targetMuscleMax + ' characters.';
            ok = false;
        }

        var ba = String(form.body_area || '').trim();
        if (ba.length > LIMITS.bodyAreaMax) {
            errors.body_area = 'Body area must be at most ' + LIMITS.bodyAreaMax + ' characters.';
            ok = false;
        }

        var diff = String(form.difficulety_klevel || '').trim();
        if (diff.length > LIMITS.difficultyMax) {
            errors.difficulety_klevel = 'Difficulty must be at most ' + LIMITS.difficultyMax + ' characters.';
            ok = false;
        }

        var eq = String(form.equipment_needed || '').trim();
        if (eq.length > LIMITS.equipmentMax) {
            errors.equipment_needed = 'Equipment must be at most ' + LIMITS.equipmentMax + ' characters.';
            ok = false;
        }

        return { ok: ok, errors: errors };
    }

    /** Apply a single error message returned by the backend to the most likely field. */
    function applyBackendErrorToFields(errorMessage, fieldErrors) {
        var msg = String(errorMessage || '').toLowerCase();
        var map = [
            { match: 'name', field: 'name' },
            { match: 'desc', field: 'desc' },
            { match: 'description', field: 'desc' },
            { match: 'instructions', field: 'instructions' },
            { match: 'target_munscle', field: 'target_munscle' },
            { match: 'target muscle', field: 'target_munscle' },
            { match: 'body_area', field: 'body_area' },
            { match: 'body area', field: 'body_area' },
            { match: 'difficulety_klevel', field: 'difficulety_klevel' },
            { match: 'difficulty', field: 'difficulety_klevel' },
            { match: 'equipment_needed', field: 'equipment_needed' },
            { match: 'equipment', field: 'equipment_needed' },
            { match: 'creater_me_user_id', field: 'creater_me_user_id' },
            { match: 'creater_therapist_user_id', field: 'creater_therapist_user_id' },
            { match: 'creater', field: 'creater_therapist_user_id' },
        ];
        for (var i = 0; i < map.length; i += 1) {
            if (msg.indexOf(map[i].match) !== -1) {
                fieldErrors[map[i].field] = errorMessage;
                return true;
            }
        }
        return false;
    }

    return {
        LIMITS: LIMITS,
        NOT_SPECIFIED: NOT_SPECIFIED,
        exercises: Array.isArray(payload.exercises) ? [...payload.exercises] : [],
        bodyAreas: (payload.filterOptions && payload.filterOptions.body_areas) || [],
        formatBodyAreaLabel: formatBodyAreaLabel,
        formatTargetMuscleLabel: formatTargetMuscleLabel,
        formatDifficultyLabel: formatDifficultyLabel,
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
        createrTherapists: Array.isArray(payload.createrTherapists) ? [...payload.createrTherapists] : [],
        currentUserId:
            payload.currentUserId !== null && payload.currentUserId !== undefined ? Number(payload.currentUserId) : 0,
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
        createFieldErrors: emptyFieldErrors(),
        editFieldErrors: emptyFieldErrors(),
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
            this.createFieldErrors = emptyFieldErrors();
            this.showCreateModal = true;
        },
        onCreaterTypeChange() {
            if (this.createForm.creater_type === 'therapist') {
                this.createForm.is_default = false;
            }
            if (this.createForm.creater_type !== 'therapist') {
                this.createForm.creater_therapist_user_id = '';
            }
            this.createForm.creater_other_label = '';
            this.clearCreateFieldError('creater_therapist_user_id');
            this.clearCreateFieldError('creater_me_user_id');
        },
        closeCreateModal() {
            if (this.savingCreate) {
                return;
            }
            this.showCreateModal = false;
            this.createFieldErrors = emptyFieldErrors();
        },
        openEditModal(ex) {
            this.editingExerciseId = ex.id;
            var uid = ex.user_id === null || ex.user_id === undefined ? null : Number(ex.user_id);
            var therapistIds = this.createrTherapists.map(function (t) {
                return Number(t.user_id);
            });
            var createrType = 'none';
            var createrTid = '';
            var otherLabel = '';
            if (uid !== null && !isNaN(uid)) {
                if (uid === this.currentUserId) {
                    createrType = 'me';
                } else if (therapistIds.indexOf(uid) !== -1) {
                    createrType = 'therapist';
                    createrTid = String(uid);
                } else {
                    createrType = 'other';
                    otherLabel = ex.creater_owner_label || 'Linked user #' + String(uid);
                }
            }
            this.editForm = {
                name: ex.name || '',
                desc: ex.desc || '',
                instructions: ex.instructions || '',
                target_munscle: (ex.target_munscle && String(ex.target_munscle).trim() !== '') ? ex.target_munscle : NOT_SPECIFIED,
                body_area: (ex.body_area && String(ex.body_area).trim() !== '') ? ex.body_area : NOT_SPECIFIED,
                difficulety_klevel: (ex.difficulety_klevel && String(ex.difficulety_klevel).trim() !== '') ? ex.difficulety_klevel : NOT_SPECIFIED,
                equipment_needed: ex.equipment_needed || '',
                creater_type: createrType,
                creater_therapist_user_id: createrTid,
                creater_other_label: otherLabel,
                is_active: ex.is_active === true,
                is_default: ex.is_default === true,
            };
            if (createrType === 'therapist') {
                this.editForm.is_default = false;
            }
            this.editFieldErrors = emptyFieldErrors();
            this.showEditModal = true;
        },
        onEditCreaterTypeChange() {
            if (this.editForm.creater_type === 'therapist') {
                this.editForm.is_default = false;
            }
            if (this.editForm.creater_type !== 'therapist') {
                this.editForm.creater_therapist_user_id = '';
            }
            if (this.editForm.creater_type === 'other') {
                // label restored only on modal open
            } else {
                this.editForm.creater_other_label = '';
            }
            this.clearEditFieldError('creater_therapist_user_id');
            this.clearEditFieldError('creater_me_user_id');
        },
        closeEditModal() {
            if (this.savingEdit) {
                return;
            }
            this.showEditModal = false;
            this.editingExerciseId = null;
            this.editFieldErrors = emptyFieldErrors();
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
        clearCreateFieldError(field) {
            if (this.createFieldErrors[field] !== undefined) {
                this.createFieldErrors[field] = '';
            }
        },
        clearEditFieldError(field) {
            if (this.editFieldErrors[field] !== undefined) {
                this.editFieldErrors[field] = '';
            }
        },
        validateCreateForm() {
            var result = validateFormShape(this.createForm);
            var errors = result.errors;
            var ok = result.ok;

            if (this.createForm.creater_type === 'therapist') {
                var tid = this.createForm.creater_therapist_user_id;
                if (tid === null || tid === undefined || String(tid).trim() === '') {
                    errors.creater_therapist_user_id = 'Select a therapist.';
                    ok = false;
                }
            } else {
                errors.creater_therapist_user_id = '';
            }

            if (this.createForm.creater_type === 'me' && (!this.currentUserId || this.currentUserId <= 0)) {
                errors.creater_me_user_id = 'Could not resolve your user id. Refresh the page and try again.';
                ok = false;
            } else {
                errors.creater_me_user_id = '';
            }

            this.createFieldErrors = errors;

            return ok;
        },
        validateEditForm() {
            var result = validateFormShape(this.editForm);
            var errors = result.errors;
            var ok = result.ok;

            if (this.editForm.creater_type === 'therapist') {
                var tid = this.editForm.creater_therapist_user_id;
                if (tid === null || tid === undefined || String(tid).trim() === '') {
                    errors.creater_therapist_user_id = 'Select a therapist.';
                    ok = false;
                }
            } else {
                errors.creater_therapist_user_id = '';
            }

            if (this.editForm.creater_type === 'me' && (!this.currentUserId || this.currentUserId <= 0)) {
                errors.creater_me_user_id = 'Could not resolve your user id. Refresh the page and try again.';
                ok = false;
            } else {
                errors.creater_me_user_id = '';
            }

            this.editFieldErrors = errors;

            return ok;
        },
        normalizeExercisePayload(form) {
            var therapistId = null;
            if (form.creater_type === 'therapist' && form.creater_therapist_user_id !== '' && form.creater_therapist_user_id != null) {
                therapistId = Number(form.creater_therapist_user_id);
            }

            var meUserId = null;
            if (form.creater_type === 'me' && this.currentUserId > 0) {
                meUserId = Number(this.currentUserId);
            }

            var isDefault = !!form.is_default;
            if (form.creater_type === 'therapist') {
                isDefault = false;
            }

            return {
                name: String(form.name || '').trim(),
                desc: form.desc || '',
                instructions: form.instructions || '',
                target_munscle: form.target_munscle || '',
                body_area: form.body_area || '',
                difficulety_klevel: form.difficulety_klevel || '',
                equipment_needed: form.equipment_needed || '',
                creater_type: String(form.creater_type || 'none'),
                creater_me_user_id: meUserId,
                creater_therapist_user_id: therapistId,
                is_active: !!form.is_active,
                is_default: isDefault,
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
            if (this.savingCreate) {
                return;
            }
            if (!this.validateCreateForm()) {
                this.showToast('Please fix the highlighted fields and try again.', 'danger');

                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.createExercise !== 'function') {
                this.showToast('Could not connect to the page. Please refresh.', 'danger');

                return;
            }
            this.savingCreate = true;
            try {
                var result = await wire.createExercise(clonePlainPayload(this.normalizeExercisePayload(this.createForm)));
                if (result && result.ok) {
                    this.applyLibraryRefresh(result);
                    this.showCreateModal = false;
                    this.createFieldErrors = emptyFieldErrors();
                    this.showToast('Exercise created successfully.', 'success');
                } else {
                    var errorMessage = result && result.error ? String(result.error) : 'Could not create exercise.';
                    applyBackendErrorToFields(errorMessage, this.createFieldErrors);
                    this.showToast(errorMessage, 'danger');
                }
            } catch (e) {
                this.showToast(formatWireError(e), 'danger');
            } finally {
                this.savingCreate = false;
            }
        },
        async submitEdit() {
            if (this.savingEdit || this.editingExerciseId === null) {
                return;
            }
            if (!this.validateEditForm()) {
                this.showToast('Please fix the highlighted fields and try again.', 'danger');

                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.updateExercise !== 'function') {
                this.showToast('Could not connect to the page. Please refresh.', 'danger');

                return;
            }
            this.savingEdit = true;
            try {
                var result = await wire.updateExercise(
                    this.editingExerciseId,
                    clonePlainPayload(this.normalizeExercisePayload(this.editForm)),
                );
                if (result && result.ok) {
                    this.applyLibraryRefresh(result);
                    this.showEditModal = false;
                    this.editingExerciseId = null;
                    this.editFieldErrors = emptyFieldErrors();
                    this.showToast('Exercise updated successfully.', 'success');
                } else {
                    var errorMessage = result && result.error ? String(result.error) : 'Could not update exercise.';
                    applyBackendErrorToFields(errorMessage, this.editFieldErrors);
                    this.showToast(errorMessage, 'danger');
                }
            } catch (e) {
                this.showToast(formatWireError(e), 'danger');
            } finally {
                this.savingEdit = false;
            }
        },
    };
};
