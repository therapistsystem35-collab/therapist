<div class="pcd-session-panel"
     x-data="window.physioCaseSessionPanelPage ? physioCaseSessionPanelPage() : {
         createExerciseModalOpen: false,
         createExerciseSubmitting: false,
         newExerciseModalOpen: false,
         newExerciseSubmitting: false,
         paymentModalOpen: false,
         paymentSubmitting: false,
         editSessionModalOpen: false,
         editSessionSubmitting: false,
         updateExerciseSubmitting: false,
         removeExerciseSubmitting: false,
         assignTemplateModalOpen: false,
         assignTemplateSubmitting: false,
         removeAssignedTemplateModalOpen: false,
         removeAssignedTemplateSubmitting: false,
         sessionInfoOpen: true,
         sessionTreatmentOpen: true,
         treatmentEditing: false,
         treatmentSaving: false,
         sessionExercisesOpen: true,
         sessionTextPreviewOpen: false,
         sessionTextPreviewTitle: '',
         sessionTextPreviewBody: '',
         openTreatmentEditor() {
             this.treatmentSaving = false;
             this.sessionTreatmentOpen = true;
             this.$wire.startTreatmentEdit().then(() => {
                 this.treatmentEditing = true;
                 this.$nextTick(() => {
                     document.getElementById('psd-session-treatment-draft')?.focus({ preventScroll: true });
                 });
             });
         },
         cancelTreatmentEditor() {
             this.$wire.cancelTreatmentEdit();
             this.treatmentEditing = false;
         },
         saveTreatmentEditor() {
             if (this.treatmentSaving) {
                 return;
             }
             this.treatmentSaving = true;
             this.$wire.saveTreatment()
                 .then(() => { this.treatmentEditing = false; })
                 .finally(() => { this.treatmentSaving = false; });
         },
         openPaymentModal() {
             this.paymentSubmitting = false;
             this.paymentModalOpen = true;
             if (typeof this.addPaymentDraftPrepareOpen === 'function') {
                 this.addPaymentDraftPrepareOpen(this.$wire, async (hasDraft) => {
                     if (! hasDraft) {
                         await this.$wire.resetPaymentForm();
                     }
                 });
             } else {
                 this.$wire.resetPaymentForm();
             }
         },
     }"
     x-on:close-add-session-exercise-modal.window="createExerciseModalOpen = false; typeof addExerciseDraftHandleSaved === 'function' && addExerciseDraftHandleSaved($wire)"
     x-on:close-session-create-exercise-modal.window="newExerciseModalOpen = false; typeof sessionCreateExerciseDraftHandleSaved === 'function' && sessionCreateExerciseDraftHandleSaved($wire)"
     x-on:open-add-session-exercise-modal.window="openAddExerciseModal(true)"
     x-on:open-session-payment-modal.window="if (($event.detail.sessionId ?? null) === @js($sessionId)) { openPaymentModal() }"
     x-on:close-session-payment-modal.window="paymentModalOpen = false; typeof addPaymentDraftHandleSaved === 'function' && addPaymentDraftHandleSaved($wire)"
     x-on:close-edit-session-modal.window="editSessionModalOpen = false; editSessionSubmitting = false; typeof editSessionDraftHandleSaved === 'function' && editSessionDraftHandleSaved($wire)"
     x-on:close-assign-template-modal.window="assignTemplateModalOpen = false; typeof assignTemplateDraftHandleSaved === 'function' && assignTemplateDraftHandleSaved($wire)"
     x-on:open-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'session') removeAssignedTemplateModalOpen = true"
     x-on:close-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'session') { removeAssignedTemplateModalOpen = false; removeAssignedTemplateSubmitting = false }"
     x-on:open-fill-template-modal.window="$nextTick(() => { $store.fillTemplateModal.open = true })"
     x-on:close-fill-template-modal.window="$store.fillTemplateModal.open = false"
     x-on:session-treatment-focus.window="if (($event.detail.sessionId ?? null) === @js($sessionId)) { $nextTick(() => document.getElementById('psd-session-treatment-draft-{{ $sessionId }}')?.focus({ preventScroll: true })) }"
     x-effect="window.theralinkBodyScrollLock?.syncOwner('session-panel', (createExerciseModalOpen || newExerciseModalOpen || paymentModalOpen || editSessionModalOpen || sessionTextPreviewOpen || $wire.showDeleteSessionModal || assignTemplateModalOpen || removeAssignedTemplateModalOpen || ($store.fillTemplateModal && $store.fillTemplateModal.open)))">
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $case = $this->case;
    $session = $this->session;
    $exercises = $this->exercises;
    $paginatedExercises = $this->paginatedExercises;
    $exercisesTotal = $this->exercisesTotal;
    $availableExercisesForCreate = $this->availableExercisesForCreate;
    $rowOffset = ($this->effectiveExercisePage - 1) * $this->exercisePerPage;
    $isCaseClosed = ($case?->status ?? '') === 'closed';
@endphp

@include('filament.physio.patients.partials.fill-template-modal-store')

@php
    $sessionPanelSessionId = (int) ($session?->id ?? 0);
@endphp

@if ($session !== null)
@script
<script>
(() => {
    const sessionId = @js($sessionPanelSessionId);
    const sessionEditFields = @js([
        'sessionEdit_date',
        'sessionEdit_duration',
        'sessionEdit_pain_before',
        'sessionEdit_pain_after',
        'sessionEdit_progression',
        'sessionEdit_notes',
        'sessionEdit_feedback',
        'sessionEdit_treatment',
    ]);
    const exerciseFormFields = @js([
        'exerciseForm_exercise_id',
        'exerciseForm_sets',
        'exerciseForm_reps',
        'exerciseForm_weight',
        'exerciseForm_duration_seconds',
        'exerciseForm_equipment',
        'exerciseForm_notes',
    ]);

    window.physioCaseSessionPanelPage = () => ({
        createExerciseModalOpen: false,
        createExerciseSubmitting: false,
        newExerciseModalOpen: false,
        newExerciseSubmitting: false,
        newExerciseDraftHadAttachments: false,
        paymentModalOpen: false,
        paymentSubmitting: false,
        editSessionModalOpen: false,
        editSessionSubmitting: false,
        updateExerciseSubmitting: false,
        removeExerciseSubmitting: false,
        assignTemplateModalOpen: false,
        assignTemplateSubmitting: false,
        removeAssignedTemplateModalOpen: false,
        removeAssignedTemplateSubmitting: false,
        sessionInfoOpen: true,
        sessionExercisesOpen: true,
        sessionTextPreviewOpen: false,
        sessionTextPreviewTitle: '',
        sessionTextPreviewBody: '',
        init() {
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'editSession',
                key: `modal-edit-session:${sessionId}`,
                fields: sessionEditFields,
                alpineShow: 'editSessionModalOpen',
                wireResetMethod: 'resetEditSessionForm',
                isSubmitting: (c) => c.editSessionSubmitting,
            }));
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'addExercise',
                key: `modal-add-session-exercise:${sessionId}`,
                fields: exerciseFormFields,
                alpineShow: 'createExerciseModalOpen',
                wireResetMethod: 'resetCreateExerciseForm',
                isSubmitting: (c) => c.createExerciseSubmitting,
            }));
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'sessionCreateExercise',
                key: `modal-create-exercise:session:${sessionId}`,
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
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'addPayment',
                key: `modal-add-session-payment:${sessionId}`,
                fields: ['paymentForm.amount', 'paymentForm.transactionDate'],
                alpineShow: 'paymentModalOpen',
                wireResetMethod: 'resetPaymentForm',
                isSubmitting: (c) => c.paymentSubmitting,
            }));
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'assignTemplate',
                key: `modal-assign-template:session:${sessionId}`,
                fields: ['assignPickerTemplateId'],
                alpineShow: 'assignTemplateModalOpen',
                wireResetMethod: 'resetAssignTemplateModal',
                isSubmitting: (c) => c.assignTemplateSubmitting,
            }));

            const prefs = window.theralinkPhysioUiPrefs;
            if (! prefs) {
                return;
            }
            this.sessionInfoOpen = prefs.getBool(prefs.KEYS.sessionPanelInfoOpen, true);
            this.sessionExercisesOpen = prefs.getBool(prefs.KEYS.sessionPanelExercisesOpen, true);
            this.$watch('sessionInfoOpen', (value) => prefs.setBool(prefs.KEYS.sessionPanelInfoOpen, value));
            this.$watch('sessionExercisesOpen', (value) => prefs.setBool(prefs.KEYS.sessionPanelExercisesOpen, value));
        },
        openSessionTextPreview(title, body, event) {
            this._sessionTextPreviewReturnFocus = event?.currentTarget ?? null;
            this.sessionTextPreviewTitle = title;
            this.sessionTextPreviewBody = body;
            this.sessionTextPreviewOpen = true;
        },
        closeSessionTextPreview() {
            const returnFocus = this._sessionTextPreviewReturnFocus;
            this.sessionTextPreviewOpen = false;
            this.sessionTextPreviewTitle = '';
            this.sessionTextPreviewBody = '';
            this._sessionTextPreviewReturnFocus = null;
            this.$nextTick(() => {
                returnFocus?.focus?.({ preventScroll: true });
            });
        },
        runWire(flag, callback) {
            return window.tlRunWire(this, flag, callback);
        },
        @unless ($isCaseClosed)
        openPaymentModal() {
            this.paymentSubmitting = false;
            this.paymentModalOpen = true;
            this.addPaymentDraftPrepareOpen($wire, async (hasDraft) => {
                if (! hasDraft) {
                    await $wire.resetPaymentForm();
                }
            });
        },
        @endunless
        openEditSessionModal() {
            this.editSessionSubmitting = false;
            const draftKey = `modal-edit-session:${sessionId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
            $wire.editSession().then(() => {
                this.editSessionModalOpen = true;
                if (hasDraft) {
                    this.$nextTick(() => this.editSessionDraftRestore($wire));
                }
            });
        },
        openTreatmentEditor() {
            this.treatmentSaving = false;
            this.sessionTreatmentOpen = true;
            $wire.startTreatmentEdit().then(() => {
                this.treatmentEditing = true;
                this.$nextTick(() => {
                    document.getElementById('psd-session-treatment-draft')?.focus({ preventScroll: true });
                });
            });
        },
        cancelTreatmentEditor() {
            $wire.cancelTreatmentEdit();
            this.treatmentEditing = false;
        },
        saveTreatmentEditor() {
            if (this.treatmentSaving) {
                return;
            }

            this.treatmentSaving = true;
            $wire.saveTreatment()
                .then(() => {
                    this.treatmentEditing = false;
                })
                .finally(() => {
                    this.treatmentSaving = false;
                });
        },
        openAddExerciseModal(skipReset = false) {
            this.sessionExercisesOpen = true;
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
            this.sessionExercisesOpen = true;
            this.newExerciseSubmitting = false;
            this.newExerciseDraftHadAttachments = false;
            this.newExerciseModalOpen = true;
            this.sessionCreateExerciseDraftPrepareOpen($wire, async (hasDraft) => {
                if (! hasDraft) {
                    await $wire.resetCreateForm();
                }
            });
        },
        openAssignTemplateModal() {
            this.assignTemplateSubmitting = false;
            this.assignTemplateModalOpen = true;
            this.assignTemplateDraftPrepareOpen($wire, async (hasDraft) => {
                if (! hasDraft) {
                    await $wire.openAssignTemplateModal();
                }
            });
        },
    });
})();
</script>
@endscript
@endif

  @if ($session === null)
    <div class="pcd-empty-cell py-10 text-center">
      <p class="pcd-empty-title">Session not found</p>
      <p class="pcd-empty-sub">Select another session from the list above.</p>
    </div>
  @else
  @php
      $paymentSummary = $this->sessionPaymentSummary;
      $sessionNotesDisplay = filled($session->notes) ? $session->notes : 'No notes for this session.';
      $sessionFeedbackDisplay = filled($session->feedback) ? $session->feedback : 'No feedback recorded for this session.';
      $sessionTreatmentDisplay = filled($session->treatment) ? $session->treatment : 'No treatment notes yet.';
  @endphp

  <header class="pcd-session-panel__toolbar">
    <div class="pcd-header-actions flex-col! md:flex-row! w-full md:w-auto">
      @unless ($isCaseClosed)
      <button
        type="button"
        wire:click="preparePaymentModal"
        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-amber pcd-btn--section-edit w-full! md:w-auto!"
      >
        <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
        <span class="pcd-btn__label">Add Payment</span>
      </button>
      <button
        type="button"
        x-on:click="openEditSessionModal()"
        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!"
      >
        <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
        <span class="pcd-btn__label">Edit Session</span>
      </button>
      <button
        type="button"
        wire:click="openDeleteSessionModal"
        class="pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit w-full! md:w-auto!"
      >
        <x-physio.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
        <span class="pcd-btn__label">Delete Session</span>
      </button>
      @endunless
    </div>
  </header>

  {{-- SESSION INFO --}}
  <section
    class="pcd-card pcd-card--table pcd-section-card psd-session-info-card"
    aria-labelledby="psd-session-info-heading"
  >
    <div class="pcd-section__head pcd-section__toolbar-row">
      <button
        type="button"
        class="pcd-section__toggle pcd-section__toggle--inline"
        x-on:click="sessionInfoOpen = !sessionInfoOpen"
        :aria-expanded="sessionInfoOpen.toString()"
        aria-controls="psd-session-info-body"
      >
        <div class="pcd-section__titles">
          <p id="psd-session-info-heading" class="pcd-section-label">Session Info</p>
          <p class="pcd-section__sub" x-text="sessionInfoOpen ? 'Date, duration, notes, feedback, and payment status' : 'Tap to expand'"></p>
        </div>
      </button>
      <button
        type="button"
        class="pcd-section__chevron"
        :class="{ 'pcd-section__chevron--open': sessionInfoOpen }"
        x-on:click="sessionInfoOpen = !sessionInfoOpen"
        :aria-expanded="sessionInfoOpen.toString()"
        aria-controls="psd-session-info-body"
        aria-label="Toggle Session Info"
      >
        <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
      </button>
    </div>

    <div
      id="psd-session-info-body"
      class="pcd-section-collapse"
      :class="{ 'pcd-section-collapse--open': sessionInfoOpen }"
      x-bind:inert="!sessionInfoOpen"
      role="region"
      aria-labelledby="psd-session-info-heading"
    >
      <div class="pcd-section-collapse__inner">
        <div class="pcd-section__body-pad">
          <div class="psd-session-facts" role="list">
            <div class="psd-session-fact" role="listitem">
              <span class="psd-session-fact__k">Date</span>
              <span class="psd-session-fact__v">{{ $session->session_date->format('M d, Y') }}</span>
            </div>
            <div class="psd-session-fact" role="listitem">
              <span class="psd-session-fact__k">Duration</span>
              <span class="psd-session-fact__v {{ $session->duration_minutes ? '' : 'is-empty' }}">
                {{ $session->duration_minutes ? $session->duration_minutes.' min' : '—' }}
              </span>
            </div>
            <div class="psd-session-fact psd-session-fact--payment" role="listitem">
              <span class="psd-session-fact__k">Payment</span>
              @if ($paymentSummary['count'] > 0)
                <span class="psd-session-fact__v psd-session-fact__v--payment">
                  <span class="psd-payment-badge psd-payment-badge--paid">
                    Paid: {{ $this->formatSessionPaymentTotal((float) $paymentSummary['total']) }}
                    ({{ $paymentSummary['count'] }} {{ $paymentSummary['count'] === 1 ? 'payment' : 'payments' }})
                  </span>
                </span>
              @else
                <span class="psd-session-fact__v psd-session-fact__v--payment is-empty">
                  <span class="psd-payment-badge psd-payment-badge--unpaid">Not paid yet</span>
                </span>
              @endif
            </div>
            <div class="psd-session-fact psd-session-fact--notes" role="listitem">
              <div class="psd-session-fact__head">
                <span class="psd-session-fact__k">Feedback</span>
                <button
                  type="button"
                  class="psd-session-fact__view"
                  x-on:click="openSessionTextPreview('Feedback', {{ \Illuminate\Support\Js::from($sessionFeedbackDisplay) }}, $event)"
                  aria-label="View full feedback"
                  title="View full feedback"
                >
                  <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                </button>
              </div>
              <p class="psd-session-fact__v psd-session-fact__v--clamp {{ filled($session->feedback) ? '' : 'is-empty' }}">
                {{ $sessionFeedbackDisplay }}
              </p>
            </div>
            <div class="psd-session-fact psd-session-fact--notes" role="listitem">
              <div class="psd-session-fact__head">
                <span class="psd-session-fact__k">Notes</span>
                <button
                  type="button"
                  class="psd-session-fact__view"
                  x-on:click="openSessionTextPreview('Notes', {{ \Illuminate\Support\Js::from($sessionNotesDisplay) }}, $event)"
                  aria-label="View full notes"
                  title="View full notes"
                >
                  <x-physio.icon name="eye" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                </button>
              </div>
              <p class="psd-session-fact__v psd-session-fact__v--clamp {{ filled($session->notes) ? '' : 'is-empty' }}">
                {{ $sessionNotesDisplay }}
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  {{-- TREATMENT --}}
  <section
    class="pcd-card pcd-card--table pcd-section-card psd-session-treatment-card"
    aria-labelledby="psd-session-treatment-heading"
  >
    <div class="pcd-section__head pcd-section__toolbar-row">
      <button
        type="button"
        class="pcd-section__toggle pcd-section__toggle--inline"
        wire:click="$toggle('sessionTreatmentOpen')"
        aria-expanded="{{ $sessionTreatmentOpen ? 'true' : 'false' }}"
        aria-controls="psd-session-treatment-body"
      >
        <div class="pcd-section__titles">
          <p id="psd-session-treatment-heading" class="pcd-section-label">Treatment</p>
          <p class="pcd-section__sub">
            @if ($treatmentEditing)
              Save or cancel your changes below
            @elseif ($sessionTreatmentOpen)
              {{ filled($session->treatment) ? 'Treatment recorded for this session' : 'What was done in this session' }}
            @else
              Tap to expand
            @endif
          </p>
        </div>
      </button>
      <div class="pcd-section__actions flex flex-wrap items-center gap-2">
        @unless ($isCaseClosed)
          @if (! $treatmentEditing)
            <button
              type="button"
              wire:click="startTreatmentEdit"
              class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
            >
              <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
              <span class="pcd-btn__label">{{ filled($session->treatment) ? 'Edit' : 'Write treatment' }}</span>
            </button>
          @endif
        @endunless
      </div>
      <button
        type="button"
        class="pcd-section__chevron @if ($sessionTreatmentOpen) pcd-section__chevron--open @endif"
        wire:click="$toggle('sessionTreatmentOpen')"
        aria-expanded="{{ $sessionTreatmentOpen ? 'true' : 'false' }}"
        aria-controls="psd-session-treatment-body"
        aria-label="Toggle Treatment"
      >
        <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
      </button>
    </div>

    <div
      id="psd-session-treatment-body"
      class="pcd-section-collapse @if ($sessionTreatmentOpen) pcd-section-collapse--open @endif"
      @if (! $sessionTreatmentOpen) inert @endif
      role="region"
      aria-labelledby="psd-session-treatment-heading"
    >
      <div class="pcd-section-collapse__inner">
        <div class="pcd-section__body-pad psd-treatment-body">
          @if ($treatmentEditing)
            <div class="psd-treatment-editor">
              <textarea
                id="psd-session-treatment-draft-{{ $sessionId }}"
                wire:model="sessionTreatmentDraft"
                class="psd-treatment-editor__input @error('sessionTreatmentDraft') is-invalid @enderror"
                rows="5"
                maxlength="5000"
                placeholder="e.g. Electrotherapy, dumbbell exercises, 5 sets, leg strengthening…"
                wire:loading.attr="disabled"
                wire:target="saveTreatment,cancelTreatmentEdit"
              ></textarea>
              @error('sessionTreatmentDraft')
                <p class="pcd-field-error">{{ $message }}</p>
              @enderror
              <div class="psd-treatment-editor__footer">
                <button
                  type="button"
                  wire:click="cancelTreatmentEdit"
                  class="pcd-btn pcd-btn--secondary"
                  wire:loading.attr="disabled"
                  wire:target="saveTreatment,cancelTreatmentEdit"
                >
                  Cancel
                </button>
                <button
                  type="button"
                  wire:click="saveTreatment"
                  class="pcd-btn pcd-btn--primary"
                  wire:loading.attr="disabled"
                  wire:target="saveTreatment"
                >
                  <span wire:loading.remove wire:target="saveTreatment">Save treatment</span>
                  <span wire:loading wire:target="saveTreatment">Saving…</span>
                </button>
              </div>
            </div>
          @elseif (filled($session->treatment))
            <div class="psd-treatment-content">
              <p class="psd-treatment-content__text">{{ $session->treatment }}</p>
              @if (strlen($session->treatment) > 140)
                <button
                  type="button"
                  class="psd-treatment-content__more"
                  x-on:click="openSessionTextPreview('Treatment', {{ \Illuminate\Support\Js::from($session->treatment) }}, $event)"
                >
                  View full
                </button>
              @endif
            </div>
          @else
            <div class="psd-treatment-empty">
              <div class="psd-treatment-empty__icon" aria-hidden="true">
                <x-physio.icon name="document" class="pcd-icon pcd-icon--md" />
              </div>
              <p class="psd-treatment-empty__title">No treatment recorded</p>
              <p class="psd-treatment-empty__sub">
                @if ($isCaseClosed)
                  Nothing was documented for this session.
                @else
                  Document techniques, equipment, and interventions for this session.
                @endif
              </p>
              @unless ($isCaseClosed)
                <button
                  type="button"
                  wire:click="startTreatmentEdit"
                  class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue"
                >
                  <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                  <span class="pcd-btn__label">Write treatment</span>
                </button>
              @endunless
            </div>
          @endif
        </div>
      </div>
    </div>
  </section>

  {{-- EXERCISES CARD --}}
  <section
    class="pcd-card pcd-card--table pcd-section-card psd-exercises-card"
    aria-labelledby="psd-exercises-heading"
  >
    <div class="pcd-section__head pcd-section__toolbar-row">
      <button
        type="button"
        class="pcd-section__toggle pcd-section__toggle--inline"
        x-on:click="sessionExercisesOpen = !sessionExercisesOpen"
        :aria-expanded="sessionExercisesOpen.toString()"
        aria-controls="psd-exercises-body"
      >
        <div class="pcd-section__titles">
          <p id="psd-exercises-heading" class="pcd-section-label">Exercises</p>
          <p class="pcd-section__sub" x-text="sessionExercisesOpen ? 'Exercise assignments for this patient' : 'Tap to expand'"></p>
        </div>
      </button>
      <div class="pcd-section__actions flex flex-wrap items-center gap-2">
        @unless ($isCaseClosed)
          <button
            type="button"
            x-on:click="openNewExerciseModal()"
            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
          >
            <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
            <span class="pcd-btn__label">Create exercise</span>
          </button>
          <button
            type="button"
            x-on:click="openAddExerciseModal()"
            class="pcd-btn pcd-btn--primary pcd-btn--section-edit"
          >
            <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
            <span class="pcd-btn__label">Add Exercise</span>
          </button>
        @endunless
      </div>
      <button
        type="button"
        class="pcd-section__chevron"
        :class="{ 'pcd-section__chevron--open': sessionExercisesOpen }"
        x-on:click="sessionExercisesOpen = !sessionExercisesOpen"
        :aria-expanded="sessionExercisesOpen.toString()"
        aria-controls="psd-exercises-body"
        aria-label="Toggle Exercises"
      >
        <x-physio.icon name="chevron-down" class="pcd-icon pcd-icon--sm" />
      </button>
    </div>

    <div
      id="psd-exercises-body"
      class="pcd-section-collapse"
      :class="{ 'pcd-section-collapse--open': sessionExercisesOpen }"
      x-bind:inert="!sessionExercisesOpen"
      role="region"
      aria-labelledby="psd-exercises-heading"
    >
      <div class="pcd-section-collapse__inner">

    @if($exercisesTotal > 0)
    <div class="psd-exercises-toolbar">
      <p class="psd-exercises-toolbar__count">
        {{ $exercisesTotal }} {{ $exercisesTotal === 1 ? 'exercise' : 'exercises' }}
      </p>
      <label class="psd-exercises-toolbar__per-page" for="session-exercises-per-page">
        <span class="psd-exercises-toolbar__per-page-label">Rows</span>
        <select id="session-exercises-per-page" wire:model.live="exercisePerPage" class="psd-exercises-toolbar__select">
          @foreach ($this->exercisePerPageOptions as $option)
            <option value="{{ $option }}">{{ $option }}</option>
          @endforeach
        </select>
      </label>
    </div>
    @endif

    <table class="pcd-table psd-exercises-table hidden md:table">
      <thead>
        <tr>
          <th class="pcd-table__th pcd-table__th--num">#</th>
          <th class="pcd-table__th">Exercise</th>
          <th class="pcd-table__th">Sets</th>
          <th class="pcd-table__th">Reps</th>
          <th class="pcd-table__th hidden xl:table-cell">Weight</th>
          <th class="pcd-table__th">Duration</th>
          <th class="pcd-table__th hidden xl:table-cell">Notes</th>
          <th class="pcd-table__th pcd-table__th--action">Actions</th>
        </tr>
      </thead>
      <tbody>

        @forelse($paginatedExercises as $index => $ex)

          @if($editingExerciseId === $ex->id)
          {{-- EDIT ROW --}}
          <tr wire:key="session-exercise-row-{{ $ex->id }}-edit" class="psd-exercises-table__row psd-exercises-table__row--edit">
            <td class="psd-exercises-table__cell psd-exercises-table__cell--num">
              {{ $rowOffset + $index + 1 }}
            </td>
            <td class="psd-exercises-table__cell">
              <select wire:model="exerciseEditForm_exercise_id"
                class="psd-exercises-table__field psd-exercises-table__field--full">
                <option value="">Select exercise</option>
                @foreach($this->availableExercisesForSelect($ex->exercise_id) as $availEx)
                  <option value="{{ $availEx->id }}">
                    {{ $availEx->name }}
                  </option>
                @endforeach
              </select>
              @error('exerciseEditForm_exercise_id')
                <p class="psd-exercises-table__field-error">{{ $message }}</p>
              @enderror
            </td>
            <td class="psd-exercises-table__cell">
              <input type="number" wire:model="exerciseEditForm_sets"
                min="1" max="20" placeholder="Sets"
                class="psd-exercises-table__field psd-exercises-table__field--narrow">
            </td>
            <td class="psd-exercises-table__cell">
              <input type="number" wire:model="exerciseEditForm_reps"
                min="1" max="500" placeholder="Reps"
                class="psd-exercises-table__field psd-exercises-table__field--narrow">
            </td>
            <td class="hidden xl:table-cell psd-exercises-table__cell">
              <input type="number" wire:model="exerciseEditForm_weight"
                min="0" max="1000" step="0.5" placeholder="kg"
                class="psd-exercises-table__field psd-exercises-table__field--medium">
            </td>
            <td class="psd-exercises-table__cell">
              <input type="number" wire:model="exerciseEditForm_duration_seconds"
                min="1" max="86400" placeholder="sec"
                class="psd-exercises-table__field psd-exercises-table__field--medium">
            </td>
            <td class="hidden xl:table-cell psd-exercises-table__cell">
              <input type="text" wire:model="exerciseEditForm_notes"
                maxlength="1000"
                placeholder="Notes..."
                class="psd-exercises-table__field psd-exercises-table__field--full">
            </td>
            <td class="psd-exercises-table__cell">
              <div class="pcd-row-actions">
                <button type="button"
                        x-bind:disabled="updateExerciseSubmitting"
                        x-on:click="runWire('updateExerciseSubmitting', () => $wire.updateExercise())"
                        class="pcd-btn pcd-btn--primary-sm pcd-btn--compact">
                  <x-loading.busy-button alpine-busy="updateExerciseSubmitting" idle-label="Save" busy-label="Saving…" />
                </button>
                <button type="button"
                        wire:click="cancelEditExercise"
                        class="pcd-btn pcd-btn--ghost pcd-btn--compact">
                  Cancel
                </button>
              </div>
            </td>
          </tr>

          @elseif($deletingExerciseId === $ex->id)
          {{-- DELETE CONFIRMATION ROW --}}
          <tr wire:key="session-exercise-row-{{ $ex->id }}-delete" class="psd-exercises-table__row psd-exercises-table__row--delete">
            <td colspan="7" class="psd-exercises-table__cell psd-exercises-table__cell--delete-message">
              <p class="psd-exercises-table__delete-message">
                Remove <strong>{{ $ex->exercise?->name }}</strong>
                from this session?
              </p>
            </td>
            <td class="psd-exercises-table__cell psd-exercises-table__cell--delete-actions">
              <div class="pcd-row-actions">
                <button type="button"
                        x-bind:disabled="removeExerciseSubmitting"
                        x-on:click="runWire('removeExerciseSubmitting', () => $wire.removeExercise())"
                        class="pcd-btn pcd-btn--danger-solid pcd-btn--compact">
                  <x-loading.busy-button alpine-busy="removeExerciseSubmitting" idle-label="Remove" busy-label="Removing…" />
                </button>
                <button type="button"
                        wire:click="cancelRemoveExercise"
                        class="pcd-btn pcd-btn--ghost pcd-btn--compact">
                  Cancel
                </button>
              </div>
            </td>
          </tr>

          @else
          {{-- READ ROW --}}
          <tr wire:key="session-exercise-row-{{ $ex->id }}" class="psd-exercises-table__row" style="border-bottom:1px solid #f9fafb;">
            <td style="padding:12px 24px; font-size:12px; color:var(--physio-muted);">
              {{ $rowOffset + $index + 1 }}
            </td>
            <td style="padding:12px; font-size:13px;
                       font-weight:500; color:var(--physio-text);">
              {{ $ex->exercise?->name ?? '—' }}
              @if($ex->exercise?->body_area)
                <span style="font-size:11px; color:var(--physio-muted); margin-left:6px;">
                  {{ $ex->exercise->body_area }}
                </span>
              @endif
            </td>
            <td style="padding:12px; font-size:13px; color:var(--physio-text);">
              {{ $ex->sets ?? '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:var(--physio-text);">
              {{ $ex->reps ?? '—' }}
            </td>
            <td class="hidden xl:table-cell" style="padding:12px; font-size:13px; color:var(--physio-text);">
              {{ $ex->weight ? $ex->weight . ' kg' : '—' }}
            </td>
            <td style="padding:12px; font-size:13px; color:var(--physio-text);">
              {{ $ex->duration_seconds ? $ex->duration_seconds . ' sec' : '—' }}
            </td>
            <td class="hidden xl:table-cell" style="padding:12px; font-size:13px; color:var(--physio-text);">
              {{ $ex->notes
                 ? \Illuminate\Support\Str::limit($ex->notes, 30)
                 : '—' }}
            </td>
            <td class="pcd-table__td pcd-table__td--right">
              @unless ($isCaseClosed)
              <div class="pcd-row-actions">
                <button type="button"
                        wire:click="editExercise({{ $ex->id }})"
                        class="pcd-icon-btn pcd-icon-btn--edit"
                        aria-label="Edit {{ $ex->exercise?->name ?? 'exercise' }}"
                        title="Edit">
                  <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                </button>
                <button type="button"
                        wire:click="confirmRemoveExercise({{ $ex->id }})"
                        class="pcd-icon-btn pcd-icon-btn--danger"
                        aria-label="Remove {{ $ex->exercise?->name ?? 'exercise' }}"
                        title="Remove">
                  <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                </button>
              </div>
              @endunless
            </td>
          </tr>
          @endif

        @empty
          <tr>
            <td colspan="8"
              style="padding:32px 24px; text-align:center;
                     font-size:12px; color:var(--physio-muted);">
              No exercises added yet.
            </td>
          </tr>
        @endforelse

      </tbody>
    </table>

    {{-- Mobile exercise card list — replaces table below md. --}}
    <div class="block md:hidden divide-y divide-gray-100">
      @forelse($paginatedExercises as $index => $ex)
        @if($editingExerciseId === $ex->id || $deletingExerciseId === $ex->id)
          {{-- Skip on mobile when editing/deleting; user must use desktop for inline editing.
               Avoids broken table-row layout on mobile. --}}
        @else
          <div wire:key="exercise-card-{{ $ex->id }}" class="p-4 flex flex-col gap-2">
            <div class="flex items-start justify-between gap-3">
              <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-900">
                  {{ $ex->exercise?->name ?? '—' }}
                </p>
                @if($ex->exercise?->body_area)
                  <p class="text-xs text-gray-500 mt-0.5">{{ $ex->exercise->body_area }}</p>
                @endif
              </div>
              <span class="text-xs font-medium text-gray-700 whitespace-nowrap">
                {{ $ex->sets ?? '—' }} × {{ $ex->reps ?? '—' }}
              </span>
            </div>
            <div class="flex items-center gap-3 text-xs text-gray-600">
              @if($ex->weight)
                <span>{{ $ex->weight }} kg</span>
              @endif
              @if($ex->duration_seconds)
                <span>{{ $ex->duration_seconds }} sec</span>
              @endif
            </div>
            <div class="pcd-row-actions">
              @unless ($isCaseClosed)
              <button type="button"
                      wire:click="editExercise({{ $ex->id }})"
                      class="pcd-icon-btn pcd-icon-btn--edit min-h-[44px]! min-w-[44px]!"
                      aria-label="Edit {{ $ex->exercise?->name ?? 'exercise' }}"
                      title="Edit">
                <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
              </button>
              <button type="button"
                      wire:click="confirmRemoveExercise({{ $ex->id }})"
                      class="pcd-icon-btn pcd-icon-btn--danger min-h-[44px]! min-w-[44px]!"
                      aria-label="Remove {{ $ex->exercise?->name ?? 'exercise' }}"
                      title="Remove">
                <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
              </button>
              @endunless
            </div>
          </div>
        @endif
      @empty
          <div class="p-6 text-center">
            <p class="text-sm text-gray-400">No exercises added yet.</p>
          </div>
      @endforelse
    </div>

    @if($exercisesTotal > 0)
    <div class="psd-exercises-pagination">
      <x-ui.pagination-numbered
        :total="$exercisesTotal"
        :per-page="$this->exercisePerPage"
        :current-page="$this->effectiveExercisePage"
        :last-page="$this->exercisesLastPage"
        on-page="gotoExercisePage"
        label="exercises"
      />
    </div>
    @endif
      </div>
    </div>
  </section>

  @include('filament.physio.patients.partials.assigned-templates-section', [
      'sectionThemeClass' => 'psd-templates-card',
      'anchorId' => 'session-assigned-templates',
      'scrollEvent' => 'scroll-to-session-templates',
  ])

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
      'createExerciseTeleport' => true,
  ])
  @include('filament.physio.patients.sessions.partials.add-session-payment-modal')
  @include('filament.physio.patients.sessions.partials.edit-session-modal')
  @endunless
  @include('filament.physio.patients.sessions.partials.session-text-preview-modal')

  @unless ($isCaseClosed)
  {{-- U3 + P1: Alpine-driven visibility AND Alpine-driven confirm text. --}}
  {{-- Server-side guard in deleteSession() still validates as defence- --}}
  {{-- in-depth; the per-keystroke wire trip is gone.                   --}}
  {{--                                                                  --}}
  {{-- Centering uses .tl-modal-overlay class (display:flex !important  --}}
  {{-- when .is-open) instead of inline style + x-show, because         --}}
  {{-- Livewire morphdom can strip inline display:flex during           --}}
  {{-- re-renders and collapse the flex centering. Toggling a class via --}}
  {{-- x-bind:class never touches inline style and survives morphs.     --}}
  {{--                                                                  --}}
  {{-- Teleported to body so position:fixed escapes any Filament parent --}}
  {{-- with `transform` / `filter` (those break fixed positioning).     --}}
  <template x-teleport="body">
    <div
      class="tl-modal-overlay"
      x-data="{
          confirmText: '',
          deleteSessionSubmitting: false,
          runWire(flag, callback) {
              return window.tlRunWire(this, flag, callback);
          },
      }"
      x-bind:class="{ 'is-open': $wire.showDeleteSessionModal }"
      x-cloak
      x-on:close-delete-session-modal.window="confirmText = ''"
      x-effect="if (! $wire.showDeleteSessionModal) confirmText = ''"
      wire:click.self="closeDeleteSessionModal"
    >
      <div
        class="mx-4 md:mx-0"
        style="position: relative; width: 100%; max-width: 480px; background: #ffffff; border-radius: 12px; padding: 24px; z-index: 10000; box-shadow: 0 20px 60px rgba(0,0,0,0.2);"
        wire:click.stop
      >
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;">
          <div style="width:40px;height:40px;border-radius:50%;background:#fef2f2;display:flex;align-items:center;justify-content:center;">
            <svg width="20" height="20" fill="none" stroke="#ef4444" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
            </svg>
          </div>
          <div>
            <div style="font-size:16px;font-weight:600;color:var(--physio-text);">Delete Session</div>
            <div style="font-size:13px; color:var(--physio-muted);">This action cannot be undone</div>
          </div>
        </div>

        <p style="font-size:13px;margin-bottom:20px;line-height:1.6;color:var(--physio-text);">
          This will permanently delete the session and all its exercises.
          Type <strong style="color:var(--physio-danger);">DELETE</strong> to confirm.
        </p>

        <input
          type="text"
          x-model="confirmText"
          wire:model="deleteSessionConfirmText"
          placeholder="Type DELETE here"
          style="width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:10px 14px;font-size:14px;margin-bottom:20px;outline:none;box-sizing:border-box;font-family:monospace;letter-spacing:0.05em;"
        >

        <div class="pcd-modal-footer flex-col-reverse! md:flex-row!">
          <button
            type="button"
            wire:click="closeDeleteSessionModal"
            class="pcd-btn pcd-btn--ghost w-full! md:w-auto! min-h-[44px] md:min-h-0"
          >
            Cancel
          </button>
          <button
            type="button"
            x-bind:disabled="confirmText !== 'DELETE' || deleteSessionSubmitting"
            x-on:click="runWire('deleteSessionSubmitting', () => $wire.deleteSession())"
            class="pcd-btn pcd-btn--danger-solid w-full! md:w-auto! min-h-[44px] md:min-h-0"
            x-bind:class="{ 'opacity-50 cursor-not-allowed': confirmText !== 'DELETE' }"
          >
            <x-loading.busy-button alpine-busy="deleteSessionSubmitting" idle-label="Delete Session" busy-label="Deleting…" />
          </button>
        </div>
      </div>
    </div>
  </template>
  @endunless

  @if ($fillingEntryId)
    @include('filament.physio.patients.partials.fill-template-modal', ['case' => $case])
  @endif

  @endif {{-- $session !== null --}}

</div>
