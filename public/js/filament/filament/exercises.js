window.physioExercisesPage = function () {
    return {
        search: '',
        selectedBodyPart: '',
        selectedDifficulty: '',
        selectedType: '',
        showModal: false,
        editingId: null,
        toastMessage: '',
        toastVisible: false,
        toastTimer: null,
        exercises: [
            {
                id: 1,
                name: 'Shoulder Mobility Flow',
                description: 'Gentle mobility sequence to improve shoulder range of motion and reduce stiffness.',
                bodyPart: 'Shoulder',
                difficulty: 'Beginner',
                type: 'Mobility',
                duration: '8 min',
                reps: '10',
                sets: '2',
                instructions: 'Move slowly through each range and avoid painful positions.',
                videoUrl: '',
            },
            {
                id: 2,
                name: 'Core Stability Hold',
                description: 'Build trunk control and postural endurance for lower back support.',
                bodyPart: 'Core',
                difficulty: 'Intermediate',
                type: 'Strength',
                duration: '12 min',
                reps: '30 sec',
                sets: '3',
                instructions: 'Keep the spine neutral and maintain steady breathing.',
                videoUrl: '',
            },
            {
                id: 3,
                name: 'Knee Extension Control',
                description: 'Quadriceps activation drill for post-injury knee strengthening and control.',
                bodyPart: 'Knee',
                difficulty: 'Beginner',
                type: 'Rehab',
                duration: '10 min',
                reps: '12',
                sets: '3',
                instructions: 'Control the movement on both lift and return.',
                videoUrl: '',
            },
            {
                id: 4,
                name: 'Hip Bridge Progression',
                description: 'Strengthen glutes and posterior chain to support pelvic and lumbar stability.',
                bodyPart: 'Hip',
                difficulty: 'Intermediate',
                type: 'Strength',
                duration: '15 min',
                reps: '15',
                sets: '3',
                instructions: 'Press through the heels and pause at the top.',
                videoUrl: '',
            },
            {
                id: 5,
                name: 'Thoracic Rotation Reach',
                description: 'Improve upper back mobility and rotational control for daily movement.',
                bodyPart: 'Back',
                difficulty: 'Advanced',
                type: 'Mobility',
                duration: '9 min',
                reps: '8 each side',
                sets: '2',
                instructions: 'Rotate from the upper back while keeping hips steady.',
                videoUrl: '',
            },
            {
                id: 6,
                name: 'Ankle Balance Series',
                description: 'Single-leg balance progression to improve ankle stability and coordination.',
                bodyPart: 'Ankle',
                difficulty: 'Intermediate',
                type: 'Balance',
                duration: '7 min',
                reps: '45 sec',
                sets: '3',
                instructions: 'Stay tall and lightly engage the standing leg.',
                videoUrl: '',
            },
        ],
        form: {
            name: '',
            description: '',
            bodyPart: 'Shoulder',
            difficulty: 'Beginner',
            type: 'Mobility',
            duration: '',
            reps: '',
            sets: '',
            instructions: '',
            videoUrl: '',
        },
        get filteredExercises() {
            return this.exercises.filter((exercise) => {
                var matchesSearch = !this.search || [exercise.name, exercise.description, exercise.bodyPart, exercise.type]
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
            this.showModal = false;
            this.resetForm();
        },
        saveExercise() {
            if (!this.form.name.trim() || !this.form.description.trim()) {
                this.showToast('Please fill in the exercise name and description.');
                return;
            }

            if (this.editingId) {
                this.exercises = this.exercises.map((exercise) =>
                    exercise.id === this.editingId ? { ...this.form, id: this.editingId } : exercise
                );
                this.showToast('Exercise updated successfully.');
            } else {
                this.exercises.unshift({
                    ...this.form,
                    id: Date.now(),
                });
                this.showToast('New exercise added to the library.');
            }

            this.closeModal();
        },
        assignExercise(exercise) {
            this.showToast('Assigned ' + exercise.name + ' to patient workflow.');
        },
        showToast(message) {
            this.toastMessage = message;
            this.toastVisible = true;

            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
            }

            this.toastTimer = setTimeout(() => {
                this.toastVisible = false;
            }, 2200);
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
    };
};
