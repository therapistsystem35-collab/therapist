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

    return {
        LIMITS: LIMITS,
        NOT_SPECIFIED: NOT_SPECIFIED,
        exercise: payload.exercise || {},
        bodyAreas: (payload.filterOptions && payload.filterOptions.body_areas) || [],
        difficulties: (payload.filterOptions && payload.filterOptions.difficulties) || [],
        targetMuscles: (payload.filterOptions && payload.filterOptions.target_muscles) || [],
        createrTherapists: Array.isArray(payload.createrTherapists) ? [...payload.createrTherapists] : [],
        currentUserId:
            payload.currentUserId !== null && payload.currentUserId !== undefined ? Number(payload.currentUserId) : 0,
        showEditModal: false,
        savingEdit: false,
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
        init() {
            // state seeded from server payload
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
        closeAnyExerciseModal() {
            if (this.savingEdit) {
                return;
            }
            if (this.showEditModal) {
                this.closeEditModal();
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
    };
};
