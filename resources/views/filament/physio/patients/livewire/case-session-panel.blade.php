<div class="pcd-session-panel"
     x-data="window.physioCaseSessionPanelPage ? physioCaseSessionPanelPage() : {
         editSessionModalOpen: false,
         editSessionSubmitting: false,
         updateExerciseSubmitting: false,
         removeExerciseSubmitting: false,
         sessionInfoOpen: true,
         sessionExercisesOpen: true,
         layoutShowTreatment: true,
         layoutShowExercises: true,
         layoutShowTemplates: true,
         sessionTextPreviewOpen: false,
         sessionTextPreviewTitle: '',
         sessionTextPreviewBody: '',
         openAddExerciseFromToolbar() {},
         openCreateExerciseFromToolbar() {},
         openPaymentFromToolbar() {},
         openEditSessionModal() {},
     }"
     x-on:close-edit-session-modal.window="editSessionModalOpen = false; editSessionSubmitting = false; typeof editSessionDraftHandleSaved === 'function' && editSessionDraftHandleSaved($wire)"
     x-effect="window.theralinkBodyScrollLock?.syncOwner('session-panel', (editSessionModalOpen || sessionTextPreviewOpen || $wire.showDeleteSessionModal))">
@include('filament.physio.patients._responsive-utils')
@php
    $patient = $this->patient;
    $case = $this->case;
    $session = $this->session;
    $exercises = $this->exercises;
    $paginatedExercises = $this->paginatedExercises;
    $exercisesTotal = $this->exercisesTotal;
    $exercisesWithoutDoseCount = $this->exercisesWithoutDoseCount;
    $rowOffset = ($this->effectiveExercisePage - 1) * $this->exercisePerPage;
    $isCaseClosed = ($case?->status ?? '') === 'closed';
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

    window.physioCaseSessionPanelPage = () => ({
        editSessionModalOpen: false,
        editSessionSubmitting: false,
        updateExerciseSubmitting: false,
        removeExerciseSubmitting: false,
        sessionInfoOpen: true,
        sessionExercisesOpen: true,
        layoutShowTreatment: true,
        layoutShowExercises: true,
        layoutShowTemplates: true,
        sessionTextPreviewOpen: false,
        sessionTextPreviewTitle: '',
        sessionTextPreviewBody: '',
        init() {
            // Drop orphaned Alpine body-teleports from older renders (morph leaves
            // stale overlays that flash wire:id HTML into the session panel).
            document.querySelectorAll('body > .tl-modal-overlay, body > .tm-overlay').forEach((overlay) => {
                if (
                    overlay.querySelector('[wire\\:model="assignPickerTemplateId"]')
                    || overlay.querySelector('#add-session-exercise-title, #create-session-exercise-title, #session-add-payment-title, #session-edit-title')
                    || overlay.classList.contains('exercise-create-overlay')
                    || overlay.querySelector('#create-physio-exercise-title, #physio-edit-exercise-library-title')
                ) {
                    overlay.remove();
                }
            });

            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'editSession',
                key: `modal-edit-session:${sessionId}`,
                fields: sessionEditFields,
                alpineShow: 'editSessionModalOpen',
                wireResetMethod: 'resetEditSessionForm',
                isSubmitting: (c) => c.editSessionSubmitting,
                snapshotExtra() {
                    return typeof window.theralinkReadSessionPainSliders === 'function'
                        ? window.theralinkReadSessionPainSliders({
                            beforeId: 'session-edit-pain-before',
                            afterId: 'session-edit-pain-after',
                            beforeProp: 'sessionEdit_pain_before',
                            afterProp: 'sessionEdit_pain_after',
                        })
                        : {};
                },
                onAfterRestore() {
                    window.dispatchEvent(new CustomEvent('theralink-sync-session-pain-sliders'));
                },
            }));

            const prefs = window.theralinkPhysioUiPrefs;
            if (prefs) {
                this.sessionInfoOpen = prefs.getBool(prefs.KEYS.sessionPanelInfoOpen, true);
                this.sessionExercisesOpen = prefs.getBool(prefs.KEYS.sessionPanelExercisesOpen, true);
                this.$watch('sessionInfoOpen', (value) => prefs.setBool(prefs.KEYS.sessionPanelInfoOpen, value));
                this.$watch('sessionExercisesOpen', (value) => prefs.setBool(prefs.KEYS.sessionPanelExercisesOpen, value));
                this.applyLayoutPrefs(
                    typeof prefs.readCaseLayoutVisibility === 'function'
                        ? prefs.readCaseLayoutVisibility()
                        : null
                );

                const eventName = prefs.LAYOUT_CHANGED_EVENT || 'theralink-case-layout-changed';
                this._onCaseLayoutChanged = (event) => {
                    this.applyLayoutPrefs(event?.detail ?? null);
                };
                window.addEventListener(eventName, this._onCaseLayoutChanged);
            }
        },
        applyLayoutPrefs(detail) {
            const prefs = window.theralinkPhysioUiPrefs;
            const layout = detail && typeof detail === 'object'
                ? detail
                : (typeof prefs?.readCaseLayoutVisibility === 'function'
                    ? prefs.readCaseLayoutVisibility()
                    : null);
            if (! layout) {
                return;
            }
            if (typeof layout.showTreatment === 'boolean') {
                this.layoutShowTreatment = layout.showTreatment;
            }
            if (typeof layout.showExercises === 'boolean') {
                this.layoutShowExercises = layout.showExercises;
            }
            if (typeof layout.showTemplates === 'boolean') {
                this.layoutShowTemplates = layout.showTemplates;
            }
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
        findSessionChildWire(selector) {
            if (typeof Livewire === 'undefined') {
                return null;
            }

            const root = document.querySelector(selector);
            const wireId = root?.getAttribute?.('wire:id');

            return wireId ? window.Livewire.find(wireId) : null;
        },
        async waitForSessionChildWire(selector, maxAttempts = 40) {
            for (let attempt = 0; attempt < maxAttempts; attempt += 1) {
                const wire = this.findSessionChildWire(selector);
                if (wire) {
                    return wire;
                }

                await new Promise((resolve) => {
                    window.requestAnimationFrame(() => resolve());
                });
            }

            throw new Error(`Session child Livewire not found: ${selector}`);
        },
        async ensureExerciseLogReady() {
            if (! $wire.sessionExerciseLogModalMounted) {
                await $wire.ensureSessionExerciseLogModalMounted();
            }

            return this.waitForSessionChildWire(`[data-session-exercise-log-modal="${sessionId}"]`);
        },
        async ensurePaymentModalReady() {
            if (! $wire.sessionPaymentModalMounted) {
                await $wire.ensureSessionPaymentModalMounted();
            }

            return this.waitForSessionChildWire(`[data-tl-session-payment="${sessionId}"]`);
        },
        async openAddExerciseFromToolbar() {
            this.sessionExercisesOpen = true;
            const child = await this.ensureExerciseLogReady();
            await child.call('prepareAddExerciseModal');
        },
        async openCreateExerciseFromToolbar() {
            this.sessionExercisesOpen = true;
            const child = await this.ensureExerciseLogReady();
            await child.call('prepareCreateExerciseModal');
        },
        async openPaymentFromToolbar() {
            const child = await this.ensurePaymentModalReady();
            await child.call('preparePaymentModal', sessionId);
        },
        openEditSessionModal() {
            this.editSessionSubmitting = false;
            const draftKey = `modal-edit-session:${sessionId}`;
            const hasDraft = Alpine.store('formDrafts')?.get(draftKey) != null;
            $wire.editSession().then(() => {
                this.editSessionModalOpen = true;
                this.$nextTick(() => {
                    if (hasDraft) {
                        this.editSessionDraftRestore($wire);
                    }
                    window.dispatchEvent(new CustomEvent('theralink-sync-session-pain-sliders'));
                });
            });
        },
    });
})();
</script>
@endscript
@endif

  @if ($session === null)
    <x-ui.empty-state
        title="Session not found"
        description="Select another session from the list above."
        icon="calendar-days"
        size="compact"
    />
  @else
  @php
      $paymentSummary = $this->sessionPaymentSummary;
      $sessionNotesDisplay = filled($session->notes) ? $session->notes : 'No notes for this session.';
      $sessionFeedbackDisplay = filled($session->feedback) ? $session->feedback : 'No feedback recorded for this session.';
  @endphp

  <header class="pcd-session-panel__toolbar">
    <div class="pcd-header-actions flex-col! md:flex-row! w-full md:w-auto">
      @unless ($isCaseClosed)
      <button
        type="button"
        x-on:click="openPaymentFromToolbar()"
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

  <div
    class="psd-layout-slot"
    x-show="layoutShowTreatment"
    x-cloak
    x-bind:inert="!layoutShowTreatment"
  >
  @livewire(\App\Filament\Physio\Patients\Livewire\SessionTreatmentSection::class, [
      'patientId' => $this->patientId,
      'caseId' => $this->caseId,
      'sessionId' => $this->sessionId,
  ], key('session-treatment-section-'.$this->sessionId))
  </div>

  {{-- EXERCISES CARD --}}
  <section
    class="pcd-card pcd-card--table pcd-section-card psd-exercises-card"
    aria-labelledby="psd-exercises-heading"
    x-show="layoutShowExercises"
    x-cloak
    x-bind:inert="!layoutShowExercises"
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
        @if ($exercisesTotal > 0)
          <button
            type="button"
            @if ($exercisesWithoutDoseCount > 0)
              x-on:click="$dispatch('open-exercise-program-confirm')"
            @else
              wire:click="downloadExerciseProgram"
            @endif
            wire:loading.attr="disabled"
            wire:target="downloadExerciseProgram"
            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
          >
            <x-physio.icon name="download" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
            <span class="pcd-btn__label">Download PDF</span>
          </button>
        @endif
        @unless ($isCaseClosed)
          <button
            type="button"
            x-on:click="openCreateExerciseFromToolbar()"
            class="pcd-btn pcd-btn--secondary pcd-btn--section-edit"
          >
            <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
            <span class="pcd-btn__label">Create exercise</span>
          </button>
          <button
            type="button"
            x-on:click="openAddExerciseFromToolbar()"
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

    <table class="patient-mobile-table pcd-table psd-exercises-table">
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

        @foreach($paginatedExercises as $index => $ex)

          @if($editingExerciseId === $ex->id)
          {{-- EDIT ROW --}}
          <tr wire:key="session-exercise-row-{{ $ex->id }}-edit" class="psd-exercises-table__row psd-exercises-table__row--edit" data-unsaved-key="case.edit-session-exercise.{{ $ex->id }}" data-unsaved-page="1">
            <td class="psd-exercises-table__cell psd-exercises-table__cell--num" data-label="#">
              {{ $rowOffset + $index + 1 }}
            </td>
            <td class="psd-exercises-table__cell" data-label="Exercise">
              <input
                type="search"
                wire:model.live.debounce.300ms="exercisePickerSearch"
                class="psd-exercises-table__field psd-exercises-table__field--full mb-1"
                placeholder="Search exercises…"
                autocomplete="off"
              />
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
            <td class="psd-exercises-table__cell" data-label="Sets">
              <input type="number" wire:model="exerciseEditForm_sets"
                min="1" max="20" placeholder="Sets"
                class="psd-exercises-table__field psd-exercises-table__field--narrow">
            </td>
            <td class="psd-exercises-table__cell" data-label="Reps">
              <input type="number" wire:model="exerciseEditForm_reps"
                min="1" max="500" placeholder="Reps"
                class="psd-exercises-table__field psd-exercises-table__field--narrow">
            </td>
            <td class="hidden xl:table-cell psd-exercises-table__cell" data-label="Weight">
              <input type="number" wire:model="exerciseEditForm_weight"
                min="0" max="1000" step="0.5" placeholder="kg"
                class="psd-exercises-table__field psd-exercises-table__field--medium">
            </td>
            <td class="psd-exercises-table__cell" data-label="Duration">
              <input type="number" wire:model="exerciseEditForm_duration_seconds"
                min="1" max="86400" placeholder="sec"
                class="psd-exercises-table__field psd-exercises-table__field--medium">
            </td>
            <td class="hidden xl:table-cell psd-exercises-table__cell" data-label="Notes">
              <input type="text" wire:model="exerciseEditForm_notes"
                maxlength="1000"
                placeholder="Notes..."
                class="psd-exercises-table__field psd-exercises-table__field--full">
            </td>
            <td class="psd-exercises-table__cell" data-label="Actions">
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
          <tr wire:key="session-exercise-row-{{ $ex->id }}-frequency" class="psd-exercises-table__row">
            <td colspan="7" class="psd-exercises-table__cell" data-label="How often">
              <div class="pcd-row-actions">
                <input type="number" wire:model="exerciseEditForm_times_per_day"
                  min="1" max="10" placeholder="Times a day" aria-label="Times per day"
                  class="psd-exercises-table__field psd-exercises-table__field--medium">
                <input type="number" wire:model="exerciseEditForm_days_per_week"
                  min="1" max="7" placeholder="Days a week" aria-label="Days per week"
                  class="psd-exercises-table__field psd-exercises-table__field--medium">
                <select wire:model="exerciseEditForm_side" aria-label="Side"
                  class="psd-exercises-table__field psd-exercises-table__field--medium">
                  <option value="">Side: not set</option>
                  @foreach (\App\Domains\Sessions\Enums\ExerciseSide::cases() as $side)
                    <option value="{{ $side->value }}">{{ $side->label() }}</option>
                  @endforeach
                </select>
              </div>
              @foreach (['times_per_day', 'days_per_week', 'side'] as $freqField)
                @error('exerciseEditForm_'.$freqField)
                  <p class="psd-exercises-table__field-error">{{ $message }}</p>
                @enderror
              @endforeach
            </td>
          </tr>

          @elseif($deletingExerciseId === $ex->id)
          {{-- DELETE CONFIRMATION ROW --}}
          <tr wire:key="session-exercise-row-{{ $ex->id }}-delete" class="psd-exercises-table__row psd-exercises-table__row--delete">
            <td colspan="7" class="psd-exercises-table__cell psd-exercises-table__cell--delete-message" data-label="">
              <p class="psd-exercises-table__delete-message">
                Remove <strong>{{ $ex->exercise?->name }}</strong>
                from this session?
              </p>
            </td>
            <td class="psd-exercises-table__cell psd-exercises-table__cell--delete-actions" data-label="Actions">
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
          <tr wire:key="session-exercise-row-{{ $ex->id }}" class="psd-exercises-table__row border-b border-gray-100 dark:border-white/5">
            <td class="py-3 px-6 text-xs text-gray-500 dark:text-gray-400" data-label="#">
              {{ $rowOffset + $index + 1 }}
            </td>
            <td class="p-3 text-[13px] font-medium text-gray-900 dark:text-white" data-label="Exercise">
              {{ $ex->exercise?->name ?? '—' }}
              @if($ex->exercise?->body_area)
                <span class="text-[11px] text-gray-500 dark:text-gray-400 ml-1.5">
                  {{ $ex->exercise->body_area }}
                </span>
              @endif
            </td>
            <td class="p-3 text-[13px] text-gray-900 dark:text-white" data-label="Sets">
              {{ $ex->sets ?? '—' }}
            </td>
            <td class="p-3 text-[13px] text-gray-900 dark:text-white" data-label="Reps">
              {{ $ex->reps ?? '—' }}
            </td>
            <td class="hidden xl:table-cell p-3 text-[13px] text-gray-900 dark:text-white" data-label="Weight">
              {{ $ex->weight ? $ex->weight . ' kg' : '—' }}
            </td>
            <td class="p-3 text-[13px] text-gray-900 dark:text-white" data-label="Duration">
              {{ $ex->duration_seconds ? $ex->duration_seconds . ' sec' : '—' }}
              @if ($ex->frequencyParts() !== [])
                <span class="block text-[12px] text-gray-500">{{ implode(' · ', $ex->frequencyParts()) }}</span>
              @endif
            </td>
            <td class="hidden xl:table-cell p-3 text-[13px] text-gray-900 dark:text-white" data-label="Notes">
              {{ $ex->notes
                 ? \Illuminate\Support\Str::limit($ex->notes, 30)
                 : '—' }}
            </td>
            <td class="pcd-table__td pcd-table__td--right" data-label="Actions">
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

        @endforeach

      </tbody>
    </table>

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
    @else
    <div class="psd-exercises-empty">
      <x-ui.empty-state
        title="No exercises yet"
        description="Add an exercise to this session to track sets, reps, and notes."
        icon="queue-list"
        size="compact"
      />
    </div>
    @endif
      </div>
    </div>
  </section>

  <div
    class="psd-layout-slot"
    x-show="layoutShowTemplates"
    x-cloak
    x-bind:inert="!layoutShowTemplates"
  >
  @livewire(\App\Filament\Physio\Patients\Livewire\SessionAssignedTemplates::class, [
      'patientId' => $this->patientId,
      'caseId' => $this->caseId,
      'sessionId' => $this->sessionId,
  ], key('session-assigned-templates-'.$this->sessionId))
  </div>

  @unless ($isCaseClosed)
  {{-- B1: Pattern A shells mount on first open (ensure*Ready → ensure*Mounted). --}}
  <div wire:key="session-exercise-log-modal-host-{{ $this->sessionId }}">
    @if ($this->sessionExerciseLogModalMounted)
      @livewire(\App\Filament\Physio\Patients\Livewire\SessionExerciseLogModal::class, [
          'patientId' => $this->patientId,
          'caseId' => $this->caseId,
          'sessionId' => $this->sessionId,
      ], key('session-exercise-log-modal-'.$this->sessionId))
    @endif
  </div>
  <div wire:key="session-payment-modal-host-{{ $this->sessionId }}">
    @if ($this->sessionPaymentModalMounted)
      @livewire(\App\Filament\Physio\Patients\Livewire\SessionPaymentModal::class, [
          'patientId' => $this->patientId,
          'caseId' => $this->caseId,
          'sessionId' => $this->sessionId,
      ], key('session-payment-modal-'.$this->sessionId))
    @endif
  </div>
  @include('filament.physio.patients.sessions.partials.edit-session-modal')
  @endunless
  @include('filament.physio.patients.sessions.partials.session-text-preview-modal')

  @unless ($isCaseClosed)
  <div
    x-data="{
      confirmText: '',
      deleteSessionSubmitting: false,
      runWire(flag, callback) {
        return window.tlRunWire(this, flag, callback);
      },
    }"
    x-on:close-delete-session-modal.window="confirmText = ''"
    x-effect="if (! $wire.showDeleteSessionModal) confirmText = ''"
  >
    <x-confirm-modal
      title="Delete Session"
      subtitle="This action cannot be undone"
      alpine-show="$wire.showDeleteSessionModal"
      alpine-close-method="$wire.closeDeleteSessionModal()"
      lock-when="deleteSessionSubmitting"
      dialog-id="delete-session"
      variant="alert"
    >
      <p class="tm-confirm-text">
        This will permanently delete the session and all its exercises.
        Type <strong class="tm-required">DELETE</strong> to confirm.
      </p>

      <div class="tm-field mt-3">
        <label for="delete-session-confirm-input" class="tm-label">Confirmation</label>
        <input
          id="delete-session-confirm-input"
          type="text"
          x-model="confirmText"
          wire:model="deleteSessionConfirmText"
          class="tm-input font-mono tracking-wider"
          placeholder="Type DELETE here"
          autocomplete="off"
          x-bind:disabled="deleteSessionSubmitting"
        >
      </div>

      <x-slot:footer>
        <button
          type="button"
          class="tm-btn tm-btn--cancel"
          wire:click="closeDeleteSessionModal"
          x-bind:disabled="deleteSessionSubmitting"
        >
          Cancel
        </button>
        <button
          type="button"
          class="tm-btn tm-btn--danger"
          x-bind:disabled="confirmText !== 'DELETE' || deleteSessionSubmitting"
          x-on:click="runWire('deleteSessionSubmitting', () => $wire.deleteSession())"
        >
          <x-loading.busy-button alpine-busy="deleteSessionSubmitting" idle-label="Delete Session" busy-label="Deleting…" />
        </button>
      </x-slot:footer>
    </x-confirm-modal>
  </div>
  @endunless

  @if ($exercisesWithoutDoseCount > 0)
    @include('filament.physio.patients.partials.exercise-program-confirm-modal', ['missingDoseCount' => $exercisesWithoutDoseCount])
  @endif

  @endif {{-- $session !== null --}}

</div>
