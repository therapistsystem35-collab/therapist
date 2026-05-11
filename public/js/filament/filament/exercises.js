window.physioExercisesPage = function (options) {
    options = options || {};

    /**
     * Livewire `$wire` is only defined as Alpine magic on the component instance.
     * This file is a plain script, so bare `$wire` is undefined and throws ReferenceError.
     */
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

    return {
        search: '',
        selectedBodyPart: '',
        selectedDifficulty: '',
        selectedType: '',
        showModal: false,
        editingId: null,
        saving: false,
        loadingList: false,
        libraryJsonUrl: options.libraryJsonUrl || '',
        toastMessage: '',
        toastVisible: false,
        toastTimer: null,
        exercises: Array.isArray(options.initialRows) ? [...options.initialRows] : [],
        _navRefreshTimer: null,
        init() {
            var self = this;
            this.sortExercisesByName();
            document.addEventListener('livewire:navigated', function () {
                if (self._navRefreshTimer) {
                    clearTimeout(self._navRefreshTimer);
                }
                self._navRefreshTimer = setTimeout(function () {
                    self.refreshLibraryFromJson(true);
                }, 50);
            });
        },
        sortExercisesByName() {
            this.exercises = [...this.exercises].sort(function (a, b) {
                return String(a.name).localeCompare(String(b.name), undefined, { sensitivity: 'base' });
            });
        },
        upsertExerciseRow(row) {
            if (!row || row.id === undefined || row.id === null) {
                return;
            }
            var idx = this.exercises.findIndex(function (e) {
                return e.id === row.id;
            });
            if (idx >= 0) {
                this.exercises[idx] = row;
            } else {
                this.exercises.push(row);
            }
            this.sortExercisesByName();
        },
        /**
         * Plain HTTP JSON read (no Livewire snapshot) — used after SPA navigations.
         * @param {boolean} silent — when true, do not show the loading row (grid stays visible).
         */
        async refreshLibraryFromJson(silent) {
            if (!this.libraryJsonUrl) {
                return;
            }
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
                var res = await fetch(this.libraryJsonUrl, { credentials: 'same-origin', headers: headers });
                if (!res.ok) {
                    throw new Error('HTTP ' + res.status);
                }
                var rows = await res.json();
                this.exercises = Array.isArray(rows) ? rows : [];
                this.sortExercisesByName();
            } catch (e) {
                if (!silent) {
                    this.showToast(formatWireError(e));
                }
            } finally {
                if (!silent) {
                    this.loadingList = false;
                }
            }
        },
        get filteredExercises() {
            return this.exercises.filter((exercise) => {
                var matchesSearch =
                    !this.search ||
                    [exercise.name, exercise.description, exercise.bodyPart, exercise.type]
                        .join(' ')
                        .toLowerCase()
                        .includes(this.search.toLowerCase());
                var matchesBodyPart = !this.selectedBodyPart || exercise.bodyPart === this.selectedBodyPart;
                var matchesDifficulty = !this.selectedDifficulty || exercise.difficulty === this.selectedDifficulty;
                var matchesType = !this.selectedType || exercise.type === this.selectedType;

                return matchesSearch && matchesBodyPart && matchesDifficulty && matchesType;
            });
        },
        resetForm() {
            this.form = {
                name: '',
                description: '',
                targetMuscle: '',
                equipmentNeeded: '',
                bodyPart: 'Shoulder',
                difficulty: 'Beginner',
                type: 'Mobility',
                duration: '',
                reps: '',
                sets: '',
                instructions: '',
                videoUrl: '',
            };
            this.editingId = null;
        },
        openCreateModal() {
            this.resetForm();
            this.showModal = true;
        },
        openEditModal(exercise) {
            this.form = { ...exercise };
            this.editingId = exercise.id;
            this.showModal = true;
        },
        closeModal() {
            if (this.saving) {
                return;
            }
            this.forceCloseModal();
        },
        forceCloseModal() {
            this.showModal = false;
            this.resetForm();
        },
        exercisePayload() {
            return {
                name: this.form.name,
                description: this.form.description,
                bodyPart: this.form.bodyPart,
                difficulty: this.form.difficulty,
                type: this.form.type,
                duration: this.form.duration,
                reps: this.form.reps,
                sets: this.form.sets,
                instructions: this.form.instructions,
                videoUrl: this.form.videoUrl,
                targetMuscle: this.form.targetMuscle,
                equipmentNeeded: this.form.equipmentNeeded,
            };
        },
        async saveExercise() {
            if (this.saving) {
                return;
            }

            if (!this.form.name.trim() || !this.form.description.trim()) {
                this.showToast('Please fill in the exercise name and description.');
                return;
            }

            var wire = resolveWire(this);
            if (!wire) {
                this.showToast('Could not connect to the page. Please refresh.');
                return;
            }

            var payload = this.exercisePayload();

            if (this.editingId) {
                var editMsg = '';
                this.saving = true;
                try {
                    var updateResult = await wire.updateExercise(this.editingId, payload);
                    if (updateResult && updateResult.ok) {
                        if (updateResult.exercise) {
                            this.upsertExerciseRow(updateResult.exercise);
                        }
                        editMsg = 'Exercise updated successfully.';
                    } else {
                        editMsg =
                            updateResult && updateResult.error ? updateResult.error : 'Could not update exercise.';
                    }
                } catch (e) {
                    editMsg = formatWireError(e);
                } finally {
                    this.saving = false;
                }
                this.showToast(editMsg);
                this.forceCloseModal();
                return;
            }

            var createMsg = '';
            var createdOk = false;
            this.saving = true;
            try {
                var result = await wire.createExercise(payload);
                if (result && result.ok) {
                    createdOk = true;
                    if (result.exercise) {
                        this.upsertExerciseRow(result.exercise);
                    }
                    createMsg = 'Exercise created successfully.';
                } else {
                    createMsg = result && result.error ? result.error : 'Could not create exercise.';
                }
            } catch (e) {
                createMsg = formatWireError(e);
            } finally {
                this.saving = false;
            }
            this.showToast(createMsg);
            if (createdOk) {
                this.closeModal();
            }
        },
        showToast(message) {
            this.toastMessage = message;
            this.toastVisible = true;

            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
            }

            this.toastTimer = setTimeout(() => {
                this.toastVisible = false;
            }, 5200);
        },
        imageAccent(bodyPart) {
            var accents = {
                Shoulder: 'linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%)',
                Core: 'linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%)',
                Knee: 'linear-gradient(135deg, #fef3c7 0%, #fde68a 100%)',
                Hip: 'linear-gradient(135deg, #ede9fe 0%, #ddd6fe 100%)',
                Back: 'linear-gradient(135deg, #fee2e2 0%, #fecaca 100%)',
                Ankle: 'linear-gradient(135deg, #cffafe 0%, #a5f3fc 100%)',
            };

            return accents[bodyPart] || 'linear-gradient(135deg, #e5e7eb 0%, #f3f4f6 100%)';
        },
        form: {
            name: '',
            description: '',
            targetMuscle: '',
            equipmentNeeded: '',
            bodyPart: 'Shoulder',
            difficulty: 'Beginner',
            type: 'Mobility',
            duration: '',
            reps: '',
            sets: '',
            instructions: '',
            videoUrl: '',
        },
    };
};
