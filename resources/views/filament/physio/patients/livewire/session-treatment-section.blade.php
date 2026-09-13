{{-- Inline treatment notes island (H6 Phase 7). --}}
@php
    $session = $this->session;
    $case = $this->case;
    $sessionId = (int) $this->sessionId;
    $isCaseClosed = ($case?->status ?? '') === 'closed';
@endphp

@if ($session !== null)
<div
    class="psd-session-treatment-island"
    wire:key="session-treatment-section-{{ $sessionId }}"
    x-data="window.physioSessionTreatmentSectionPage
        ? physioSessionTreatmentSectionPage(@js($sessionId))
        : {
            treatmentSaving: false,
            sessionTextPreviewOpen: false,
            sessionTextPreviewTitle: '',
            sessionTextPreviewBody: '',
            cancelTreatmentEditor() {
                this.$wire.cancelTreatmentEdit();
            },
            saveTreatmentEditor() {
                if (this.treatmentSaving) {
                    return;
                }
                this.treatmentSaving = true;
                this.$wire.saveTreatment().finally(() => { this.treatmentSaving = false; });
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
        }"
    x-on:session-treatment-focus.window="if (($event.detail.sessionId ?? null) === @js($sessionId)) { $nextTick(() => document.getElementById('psd-session-treatment-draft-{{ $sessionId }}')?.focus({ preventScroll: true })) }"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('session-treatment-preview-{{ $sessionId }}', sessionTextPreviewOpen)"
>
@script
<script>
(() => {
    const sessionId = @js($sessionId);

    window.physioSessionTreatmentSectionPage = (boundSessionId = sessionId) => ({
        treatmentSaving: false,
        sessionTextPreviewOpen: false,
        sessionTextPreviewTitle: '',
        sessionTextPreviewBody: '',
        cancelTreatmentEditor() {
            $wire.cancelTreatmentEdit();
        },
        saveTreatmentEditor() {
            if (this.treatmentSaving) {
                return;
            }
            this.treatmentSaving = true;
            $wire.saveTreatment().finally(() => {
                this.treatmentSaving = false;
            });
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
    });
})();
</script>
@endscript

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
                x-bind:disabled="treatmentSaving"
              ></textarea>
              @error('sessionTreatmentDraft')
                <p class="pcd-field-error">{{ $message }}</p>
              @enderror
              <div class="psd-treatment-editor__footer">
                <button
                  type="button"
                  x-on:click="cancelTreatmentEditor()"
                  class="pcd-btn pcd-btn--secondary"
                  x-bind:disabled="treatmentSaving"
                >
                  Cancel
                </button>
                <button
                  type="button"
                  x-on:click="saveTreatmentEditor()"
                  class="pcd-btn pcd-btn--primary"
                  x-bind:disabled="treatmentSaving"
                >
                  <x-loading.busy-button alpine-busy="treatmentSaving" idle-label="Save treatment" busy-label="Saving…" />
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
            <x-ui.empty-state
                title="No treatment recorded"
                :description="$isCaseClosed
                    ? 'Nothing was documented for this session.'
                    : 'Document techniques, equipment, and interventions for this session.'"
                size="compact"
            >
                <x-slot:icon>
                    <x-physio.icon name="document" class="tl-empty-state__icon" />
                </x-slot:icon>
                @unless ($isCaseClosed)
                    <x-slot:actions>
                        <button
                            type="button"
                            wire:click="startTreatmentEdit"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue"
                        >
                            <x-physio.icon name="pencil" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Write treatment</span>
                        </button>
                    </x-slot:actions>
                @endunless
            </x-ui.empty-state>
          @endif
        </div>
      </div>
    </div>
  </section>

  @include('filament.physio.patients.sessions.partials.session-text-preview-modal')
</div>
@endif
