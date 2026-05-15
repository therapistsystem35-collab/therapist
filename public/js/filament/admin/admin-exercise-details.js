window.adminExerciseDetailsPage = function (payload) {
    payload = payload || {};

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

    function formFromExercise(ex, currentUserId, createrTherapists) {
        ex = ex || {};
        createrTherapists = createrTherapists || [];

        var uid = ex.user_id === null || ex.user_id === undefined ? null : Number(ex.user_id);
        var therapistIds = createrTherapists.map(function (t) {
            return Number(t.user_id);
        });
        var createrType = 'none';
        var createrTid = '';
        var otherLabel = '';
        if (uid !== null && !isNaN(uid)) {
            if (uid === currentUserId) {
                createrType = 'me';
            } else if (therapistIds.indexOf(uid) !== -1) {
                createrType = 'therapist';
                createrTid = String(uid);
            } else {
                createrType = 'other';
                otherLabel = ex.creater_owner_label || 'Linked user #' + String(uid);
            }
        }

        var isDefault = ex.is_default === true;
        if (createrType === 'therapist') {
            isDefault = false;
        }

        return {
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
            is_default: isDefault,
        };
    }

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

    function emptySessionUsageFilters() {
        return {
            search: '',
            patient_user_id: '',
            therapist_id: '',
            injury_id: '',
            session_id: '',
            session_exercise_id: '',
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
            earliest_date_label: null,
            latest_date_label: null,
        };
    }

    function emptySessionUsagePagination() {
        return {
            current_page: 1,
            last_page: 1,
            per_page: 50,
            total: 0,
            from: 0,
            to: 0,
            has_more_pages: false,
            capped: false,
            full_total: 0,
        };
    }

    return {
        LIMITS: LIMITS,
        NOT_SPECIFIED: NOT_SPECIFIED,
        exerciseId: payload.exerciseId !== null && payload.exerciseId !== undefined ? Number(payload.exerciseId) : 0,
        exercise: payload.exercise || {},
        bodyAreas: (payload.filterOptions && payload.filterOptions.body_areas) || [],
        formatBodyAreaLabel: formatBodyAreaLabel,
        formatTargetMuscleLabel: formatTargetMuscleLabel,
        formatDifficultyLabel: formatDifficultyLabel,
        difficulties: (payload.filterOptions && payload.filterOptions.difficulties) || [],
        targetMuscles: (payload.filterOptions && payload.filterOptions.target_muscles) || [],
        createrTherapists: Array.isArray(payload.createrTherapists) ? [...payload.createrTherapists] : [],
        currentUserId:
            payload.currentUserId !== null && payload.currentUserId !== undefined ? Number(payload.currentUserId) : 0,
        exercisesIndexUrl: typeof payload.exercisesIndexUrl === 'string' ? payload.exercisesIndexUrl : '',
        showEditModal: false,
        showDeleteModal: false,
        savingEdit: false,
        savingDelete: false,
        editForm: formFromExercise(
            payload.exercise || {},
            payload.currentUserId !== null && payload.currentUserId !== undefined ? Number(payload.currentUserId) : 0,
            payload.createrTherapists || [],
        ),
        editFieldErrors: emptyFieldErrors(),
        toastVisible: false,
        toastMessage: '',
        toastTone: 'success',
        toastTimer: null,
        sessionUsage: {
            loading: false,
            loaded: false,
            rows: [],
            stats: emptySessionUsageStats(),
            pagination: emptySessionUsagePagination(),
            therapistOptions: [],
            filters: emptySessionUsageFilters(),
        },
        sessionUsageWatchReady: false,
        init() {
            var self = this;
            var filterKeys = [
                'search',
                'patient_user_id',
                'therapist_id',
                'injury_id',
                'session_id',
                'session_exercise_id',
                'date_preset',
                'date_from',
                'date_to',
            ];
            filterKeys.forEach(function (key) {
                self.$watch('sessionUsage.filters.' + key, function (next, prev) {
                    if (!self.sessionUsageWatchReady || next === prev) {
                        return;
                    }
                    self.loadSessionUsagePage(1);
                });
            });
            this.loadSessionUsagePage(1).finally(function () {
                self.sessionUsageWatchReady = true;
            });
        },
        formatCount(n) {
            var value = Number(n) || 0;
            try {
                return new Intl.NumberFormat().format(value);
            } catch (e) {
                return String(value);
            }
        },
        sessionUsageFiltersPayload() {
            var filters = this.sessionUsage.filters || emptySessionUsageFilters();

            return {
                search: String(filters.search || '').trim(),
                patient_user_id: String(filters.patient_user_id || '').trim(),
                therapist_id: String(filters.therapist_id || '').trim(),
                injury_id: String(filters.injury_id || '').trim(),
                session_id: String(filters.session_id || '').trim(),
                session_exercise_id: String(filters.session_exercise_id || '').trim(),
                date_preset: String(filters.date_preset || 'all'),
                date_from: String(filters.date_from || '').trim(),
                date_to: String(filters.date_to || '').trim(),
            };
        },
        sessionUsageHasActiveFilters() {
            var filters = this.sessionUsage.filters || emptySessionUsageFilters();

            return (
                String(filters.search || '').trim() !== '' ||
                String(filters.patient_user_id || '').trim() !== '' ||
                String(filters.therapist_id || '').trim() !== '' ||
                String(filters.injury_id || '').trim() !== '' ||
                String(filters.session_id || '').trim() !== '' ||
                String(filters.session_exercise_id || '').trim() !== '' ||
                String(filters.date_preset || 'all') !== 'all' ||
                String(filters.date_from || '').trim() !== '' ||
                String(filters.date_to || '').trim() !== ''
            );
        },
        sessionUsageDateRangeLabel() {
            var stats = this.sessionUsage.stats || emptySessionUsageStats();
            if (!stats.total) {
                return '—';
            }
            if (stats.earliest_date_label && stats.latest_date_label) {
                if (stats.earliest_date_label === stats.latest_date_label) {
                    return stats.latest_date_label;
                }

                return stats.earliest_date_label + ' – ' + stats.latest_date_label;
            }

            return stats.latest_date_label || stats.earliest_date_label || '—';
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
                    earliest_date_label: result.stats.earliest_date_label || null,
                    latest_date_label: result.stats.latest_date_label || null,
                };
            }
            if (result.pagination && typeof result.pagination === 'object') {
                this.sessionUsage.pagination = {
                    current_page: Number(result.pagination.current_page) || 1,
                    last_page: Number(result.pagination.last_page) || 1,
                    per_page: Number(result.pagination.per_page) || 50,
                    total: Number(result.pagination.total) || 0,
                    from: Number(result.pagination.from) || 0,
                    to: Number(result.pagination.to) || 0,
                    has_more_pages: !!result.pagination.has_more_pages,
                    capped: !!result.pagination.capped,
                    full_total: Number(result.pagination.full_total) || Number(result.pagination.total) || 0,
                };
            }
            if (Array.isArray(result.therapist_filter_options)) {
                this.sessionUsage.therapistOptions = result.therapist_filter_options;
            }
        },
        sessionUsageVisiblePages() {
            var pagination = this.sessionUsage.pagination || emptySessionUsagePagination();
            var current = Number(pagination.current_page) || 1;
            var last = Number(pagination.last_page) || 1;
            var windowSize = 5;
            var start = Math.max(1, current - Math.floor(windowSize / 2));
            var end = Math.min(last, start + windowSize - 1);
            start = Math.max(1, end - windowSize + 1);
            var pages = [];
            for (var i = start; i <= end; i += 1) {
                pages.push(i);
            }

            return pages;
        },
        goToSessionUsagePage(page) {
            var target = Number(page) || 1;
            var pagination = this.sessionUsage.pagination || emptySessionUsagePagination();
            if (target < 1 || target > pagination.last_page || target === pagination.current_page) {
                return;
            }
            this.loadSessionUsagePage(target);
        },
        async loadSessionUsagePage(page) {
            if (!this.exerciseId) {
                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.loadSessionUsage !== 'function') {
                return;
            }
            this.sessionUsage.loading = true;
            try {
                var result = await wire.loadSessionUsage(
                    Number(this.exerciseId),
                    Number(page || 1),
                    clonePlainPayload(this.sessionUsageFiltersPayload()),
                );
                if (result && result.ok) {
                    this.applySessionUsageResult(result);
                } else {
                    var errorMessage =
                        result && result.error ? String(result.error) : 'Could not load session usage.';
                    this.showToast(errorMessage, 'danger');
                }
            } catch (e) {
                this.showToast(formatWireError(e), 'danger');
            } finally {
                this.sessionUsage.loading = false;
                this.sessionUsage.loaded = true;
            }
        },
        valueOrDash(v) {
            if (v === null || v === undefined) {
                return '—';
            }
            var s = String(v).trim();

            return s === '' ? '—' : s;
        },
        formatImagesCount() {
            var n = Number((this.exercise && this.exercise.images_count) || 0);
            try {
                return new Intl.NumberFormat().format(n);
            } catch (e) {
                return String(n);
            }
        },
        formatTimestamp(iso) {
            if (!iso) {
                return '—';
            }
            try {
                var d = new Date(String(iso));
                if (isNaN(d.getTime())) {
                    return '—';
                }
                var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                var hh = String(d.getHours()).padStart(2, '0');
                var mm = String(d.getMinutes()).padStart(2, '0');

                return months[d.getMonth()] + ' ' + d.getDate() + ', ' + d.getFullYear() + ' · ' + hh + ':' + mm;
            } catch (e) {
                return '—';
            }
        },
        get statusLabel() {
            return this.exercise && this.exercise.is_active
                ? 'Active — available for assignment'
                : 'Inactive — hidden from active use';
        },
        get libraryTypeLabel() {
            return this.exercise && this.exercise.is_default
                ? 'Default (built-in stock entry)'
                : 'Custom entry';
        },
        openEditModal() {
            this.editForm = formFromExercise(this.exercise || {}, this.currentUserId, this.createrTherapists);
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
            if (this.editForm.creater_type !== 'other') {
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
            this.editFieldErrors = emptyFieldErrors();
        },
        openDeleteModal() {
            if (!this.exercise || !this.exercise.can_delete) {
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
        closeAnyExerciseModal() {
            if (this.savingEdit || this.savingDelete) {
                return;
            }
            if (this.showEditModal) {
                this.closeEditModal();
            }
            if (this.showDeleteModal) {
                this.closeDeleteModal();
            }
        },
        clearEditFieldError(field) {
            if (this.editFieldErrors[field] !== undefined) {
                this.editFieldErrors[field] = '';
            }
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
        applyExerciseRefresh(result) {
            if (result && result.exercise && typeof result.exercise === 'object') {
                this.exercise = result.exercise;
            }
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
        async submitEdit() {
            if (this.savingEdit) {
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
            var id = this.exercise && this.exercise.id;
            if (!id) {
                this.showToast('Missing exercise id. Please refresh.', 'danger');

                return;
            }
            this.savingEdit = true;
            try {
                var result = await wire.updateExercise(
                    Number(id),
                    clonePlainPayload(this.normalizeExercisePayload(this.editForm)),
                );
                if (result && result.ok) {
                    this.applyExerciseRefresh(result);
                    this.showEditModal = false;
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
        async submitDelete() {
            if (this.savingDelete) {
                return;
            }
            if (!this.exercise || !this.exercise.can_delete) {
                this.showToast('This exercise cannot be deleted because it is used in workout sessions.', 'danger');

                return;
            }
            var wire = resolveWire(this);
            if (!wire || typeof wire.deleteExercise !== 'function') {
                this.showToast('Could not connect to the page. Please refresh.', 'danger');

                return;
            }
            var id = this.exercise && this.exercise.id;
            if (!id) {
                this.showToast('Missing exercise id. Please refresh.', 'danger');

                return;
            }
            this.savingDelete = true;
            try {
                var result = await wire.deleteExercise(Number(id));
                if (result && result.ok) {
                    this.showToast('Exercise deleted successfully.', 'success');
                    this.showDeleteModal = false;
                    var redirectUrl = (result && result.redirect) || this.exercisesIndexUrl;
                    if (redirectUrl) {
                        window.setTimeout(function () {
                            window.location.href = redirectUrl;
                        }, 600);
                    }
                } else {
                    var errorMessage = result && result.error ? String(result.error) : 'Could not delete exercise.';
                    this.showToast(errorMessage, 'danger');
                    this.showDeleteModal = false;
                }
            } catch (e) {
                this.showToast(formatWireError(e), 'danger');
                this.showDeleteModal = false;
            } finally {
                this.savingDelete = false;
            }
        },
    };
};
