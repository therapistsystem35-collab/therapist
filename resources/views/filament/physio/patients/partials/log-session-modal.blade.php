{{-- Pattern A — always rendered; Livewire owns open via showSessionModal. --}}
<x-form-modal
    title="Log Session"
    subtitle="New Session"
    alpine-show="$wire.showSessionModal"
    alpine-close-method="newSessionDraftAccidentalClose($wire)"
    lock-when="sessionSubmitting"
    dialog-id="log-session"
    modal-class="tm-modal--wide"
>
    <x-modal-draft-restored prefix="newSession" />

    <fieldset
        class="tm-form-body"
        wire:ignore
        x-bind:disabled="sessionSubmitting"
        x-on:input.debounce.400ms="newSessionDraftQueueSave($wire)"
        x-on:change="newSessionDraftQueueSave($wire)"
    >
        <div class="tm-section">
        <div class="pcd-modal-field">
            <label class="pcd-label" for="pcd-session-date">Session date <span class="pcd-req">*</span></label>
            <input
                id="pcd-session-date"
                class="pcd-input @error('sessionForm_date') is-invalid @enderror"
                type="date"
                wire:model="sessionForm_date"
            >
            @error('sessionForm_date')
                <p class="pcd-field-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="pcd-modal-row2">
            <div>
                <label class="pcd-label" for="pcd-session-duration">Duration (minutes)</label>
                <input
                    id="pcd-session-duration"
                    class="pcd-input @error('sessionForm_duration') is-invalid @enderror"
                    type="number"
                    wire:model="sessionForm_duration"
                    min="1"
                    max="480"
                    placeholder="e.g. 45"
                >
                @error('sessionForm_duration')
                    <p class="pcd-field-error">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="pcd-label" for="pcd-session-progression">Progression evaluation</label>
                <select
                    id="pcd-session-progression"
                    class="pcd-input @error('sessionForm_progression') is-invalid @enderror"
                    wire:model="sessionForm_progression"
                >
                    <option value="">Select progression</option>
                    @foreach (\App\Domains\Sessions\Support\SessionProgressionEvaluations::values() as $progression)
                        <option value="{{ $progression }}">{{ $progression }}</option>
                    @endforeach
                </select>
                @error('sessionForm_progression')
                    <p class="pcd-field-error">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="pcd-modal-field">
            <div class="pcd-pain-slider">
                <div class="pcd-pain-slider__head">
                    <label class="pcd-label" for="pcd-session-pain-before">Pain level before</label>
                    <span class="pcd-pain-slider__value" aria-live="polite">{{ $sessionForm_pain_before ?? 0 }}</span>
                </div>
                <input
                    id="pcd-session-pain-before"
                    class="pcd-pain-slider__input @error('sessionForm_pain_before') is-invalid @enderror"
                    type="range"
                    wire:model.live="sessionForm_pain_before"
                    min="0"
                    max="10"
                    step="1"
                    aria-valuemin="0"
                    aria-valuemax="10"
                    aria-valuenow="{{ $sessionForm_pain_before ?? 0 }}"
                >
                <div class="pcd-pain-slider__ticks" aria-hidden="true">
                    @foreach (range(0, 10) as $tick)
                        <span @class(['is-active' => (int) ($sessionForm_pain_before ?? 0) === $tick])>{{ $tick }}</span>
                    @endforeach
                </div>
                @error('sessionForm_pain_before')
                    <p class="pcd-field-error">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="pcd-modal-field">
            <div class="pcd-pain-slider">
                <div class="pcd-pain-slider__head">
                    <label class="pcd-label" for="pcd-session-pain-after">Pain level after</label>
                    <span class="pcd-pain-slider__value" aria-live="polite">{{ $sessionForm_pain_after ?? 0 }}</span>
                </div>
                <input
                    id="pcd-session-pain-after"
                    class="pcd-pain-slider__input @error('sessionForm_pain_after') is-invalid @enderror"
                    type="range"
                    wire:model.live="sessionForm_pain_after"
                    min="0"
                    max="10"
                    step="1"
                    aria-valuemin="0"
                    aria-valuemax="10"
                    aria-valuenow="{{ $sessionForm_pain_after ?? 0 }}"
                >
                <div class="pcd-pain-slider__ticks" aria-hidden="true">
                    @foreach (range(0, 10) as $tick)
                        <span @class(['is-active' => (int) ($sessionForm_pain_after ?? 0) === $tick])>{{ $tick }}</span>
                    @endforeach
                </div>
                @error('sessionForm_pain_after')
                    <p class="pcd-field-error">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="pcd-modal-field">
            <label class="pcd-label" for="pcd-session-notes">Notes</label>
            <textarea
                id="pcd-session-notes"
                class="pcd-textarea pcd-textarea--tall @error('sessionForm_notes') is-invalid @enderror"
                wire:model="sessionForm_notes"
                rows="4"
                maxlength="5000"
                placeholder="Session notes, observations..."
            ></textarea>
            @error('sessionForm_notes')
                <p class="pcd-field-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="pcd-modal-field">
            <label class="pcd-label" for="pcd-session-feedback">Feedback</label>
            <textarea
                id="pcd-session-feedback"
                class="pcd-textarea pcd-textarea--tall @error('sessionForm_feedback') is-invalid @enderror"
                wire:model="sessionForm_feedback"
                rows="4"
                maxlength="5000"
                placeholder="Patient feedback, response to treatment..."
            ></textarea>
            @error('sessionForm_feedback')
                <p class="pcd-field-error">{{ $message }}</p>
            @enderror
        </div>
        </div>
    </fieldset>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--cancel"
            x-bind:disabled="sessionSubmitting"
            x-on:click="if (!sessionSubmitting) newSessionDraftCancel($wire)"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-bind:disabled="sessionSubmitting"
            x-on:click="submitNewSession()"
        >
            <x-loading.busy-button
                alpine-busy="sessionSubmitting"
                idle-label="Save session"
                busy-label="Saving…"
            />
        </button>
    </div>
</x-form-modal>
