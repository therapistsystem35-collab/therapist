{{--
    Session exercise add + create library modals (Phase 18 Slice C).
    One Alpine root owns both so create→add cascade stays a single owner.
    Panel only dispatches open-add / open-create Livewire events.
--}}
@php
    $sessionExerciseSessionId = (int) $this->sessionId;
    $isCaseClosed = ($this->case?->status ?? '') === 'closed';
@endphp
<div
    wire:key="session-exercise-log-modal-{{ $sessionExerciseSessionId }}"
    data-session-exercise-log-modal="{{ $sessionExerciseSessionId }}"
    x-data="window.physioSessionExerciseLogModalPage
        ? physioSessionExerciseLogModalPage(@js($sessionExerciseSessionId))
        : {
            createExerciseModalOpen: false,
            createExerciseSubmitting: false,
            newExerciseModalOpen: false,
            newExerciseSubmitting: false,
            newExerciseDraftHadAttachments: false,
            sessionCreateExerciseDraftRestored: false,
            sessionCreateExerciseDraftNote: '',
            openAddExerciseModal(skipReset = false) {
                this.createExerciseSubmitting = false;
                this.createExerciseModalOpen = true;
                if (! skipReset && typeof this.addExerciseDraftPrepareOpen === 'function') {
                    this.addExerciseDraftPrepareOpen(this.$wire, async (hasDraft) => {
                        if (! hasDraft) {
                            await this.$wire.resetCreateExerciseForm();
                        }
                    });
                }
            },
            openNewExerciseModal() {
                this.newExerciseSubmitting = false;
                this.newExerciseModalOpen = true;
                if (typeof this.sessionCreateExerciseDraftPrepareOpen === 'function') {
                    this.sessionCreateExerciseDraftPrepareOpen(this.$wire, async (hasDraft) => {
                        if (! hasDraft) {
                            await this.$wire.resetCreateForm();
                        }
                    });
                }
            },
        }"
    x-on:add-session-exercise-modal-opened.window="openAddExerciseModal(!!($event.detail?.skipReset ?? false))"
    x-on:session-create-exercise-modal-opened.window="openNewExerciseModal()"
    x-on:close-add-session-exercise-modal.window="createExerciseModalOpen = false; typeof addExerciseDraftHandleSaved === 'function' && addExerciseDraftHandleSaved($wire)"
    x-on:close-session-create-exercise-modal.window="newExerciseModalOpen = false; typeof sessionCreateExerciseDraftHandleSaved === 'function' && sessionCreateExerciseDraftHandleSaved($wire)"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('session-exercise-log-modal-{{ $sessionExerciseSessionId }}', (createExerciseModalOpen || newExerciseModalOpen))"
>
    @script
    <script>
    (() => {
        const sessionId = @js($sessionExerciseSessionId);
        const exerciseFormFields = @js([
            'exerciseForm_exercise_id',
            'exerciseForm_sets',
            'exerciseForm_reps',
            'exerciseForm_weight',
            'exerciseForm_duration_seconds',
            'exerciseForm_times_per_day',
            'exerciseForm_days_per_week',
            'exerciseForm_side',
            'exerciseForm_equipment',
            'exerciseForm_notes',
        ]);

        window.physioSessionExerciseLogModalPage = (boundSessionId = sessionId) => ({
            createExerciseModalOpen: false,
            createExerciseSubmitting: false,
            newExerciseModalOpen: false,
            newExerciseSubmitting: false,
            newExerciseDraftHadAttachments: false,
            sessionCreateExerciseDraftRestored: false,
            sessionCreateExerciseDraftNote: '',
            init() {
                if (typeof window.theralinkModalDraftMixin !== 'function') {
                    return;
                }
                Object.assign(this, window.theralinkModalDraftMixin({
                    prefix: 'addExercise',
                    key: `modal-add-session-exercise:${boundSessionId}`,
                    fields: exerciseFormFields,
                    alpineShow: 'createExerciseModalOpen',
                    wireResetMethod: 'resetCreateExerciseForm',
                    isSubmitting: (c) => c.createExerciseSubmitting,
                }));
                Object.assign(this, window.theralinkModalDraftMixin({
                    prefix: 'sessionCreateExercise',
                    key: `modal-create-exercise:session:${boundSessionId}`,
                    fields: [
                        'createData.name',
                        'createData.desc',
                        'createData.instructions',
                        'createData.video_url',
                        'createData.target_munscle',
                        'createData.body_area',
                        'createData.difficulety_klevel',
                        'createData.equipment_needed',
                        'createData.is_active',
                    ],
                    alpineShow: 'newExerciseModalOpen',
                    wireResetMethod: 'resetCreateForm',
                    isSubmitting: (c) => c.newExerciseSubmitting,
                    snapshotExtra: function (wire) {
                        return {
                            createDocumentsHadAttachments: Array.isArray(wire.createDocuments)
                                && wire.createDocuments.length > 0,
                        };
                    },
                    applyExtra: function (wire, draft, component) {
                        component.newExerciseDraftHadAttachments = !!draft.createDocumentsHadAttachments;
                    },
                }));
            },
            openAddExerciseModal(skipReset = false) {
                this.createExerciseSubmitting = false;
                this.createExerciseModalOpen = true;
                if (skipReset) {
                    return;
                }
                this.addExerciseDraftPrepareOpen($wire, async (hasDraft) => {
                    if (! hasDraft) {
                        await $wire.resetCreateExerciseForm();
                    }
                });
            },
            openNewExerciseModal() {
                this.newExerciseSubmitting = false;
                this.newExerciseDraftHadAttachments = false;
                this.newExerciseModalOpen = true;
                this.sessionCreateExerciseDraftPrepareOpen($wire, async (hasDraft) => {
                    if (! hasDraft) {
                        await $wire.resetCreateForm();
                    }
                });
            },
        });
    })();
    </script>
    @endscript

    @include('filament.physio.patients.sessions.partials.add-session-exercise-modal')
    @unless ($isCaseClosed)
    @include('filament.physio.pages.partials.create-exercise-modal', [
        'createExerciseModalShow' => 'newExerciseModalOpen',
        'createExerciseModalSubmitting' => 'newExerciseSubmitting',
        'createExerciseDraftPrefix' => 'sessionCreateExercise',
        'createExerciseDialogId' => 'create-session-exercise',
        'createExerciseFieldIdPrefix' => 'session-physio-exercise',
        'createExerciseDraftRestoredVar' => 'sessionCreateExerciseDraftRestored',
        'createExerciseDraftHadAttachmentsVar' => 'newExerciseDraftHadAttachments',
        // Nested under CaseSessionPanel — Alpine body teleport + Livewire morph flashes wire:id.
        'createExerciseTeleport' => false,
    ])
    @endunless
</div>
