{{-- Pattern A — always rendered; Livewire owns open via showSessionModal. --}}
<x-form-modal
    title="Log Session"
    subtitle="New Session"
    alpine-show="$wire.showSessionModal"
    alpine-close-method="newSessionDraftAccidentalClose($wire)"
    lock-when="sessionSubmitting"
    dialog-id="log-session"
    dirty-key="case.new-session"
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
            <div
                class="pcd-pain-slider"
                x-data="{
                    v: Number(@js($sessionForm_pain_before ?? 0)),
                    pullFromWire() {
                        const n = Number($wire.sessionForm_pain_before ?? 0);
                        this.v = Number.isFinite(n) ? n : 0;
                    },
                    pushToWire() {
                        $wire.set('sessionForm_pain_before', Number(this.v), false);
                    },
                }"
                x-init="$watch(() => $wire.showSessionModal, (open) => { if (open) pullFromWire(); })"
                x-on:theralink-sync-session-pain-sliders.window="pullFromWire()"
            >
                <div class="pcd-pain-slider__head">
                    <label class="pcd-label" for="pcd-session-pain-before">Pain level before</label>
                    <span class="pcd-pain-slider__value" aria-live="polite" x-text="v"></span>
                </div>
                <input
                    id="pcd-session-pain-before"
                    class="pcd-pain-slider__input @error('sessionForm_pain_before') is-invalid @enderror"
                    type="range"
                    x-model.number="v"
                    x-on:input="pushToWire()"
                    min="0"
                    max="10"
                    step="1"
                    aria-valuemin="0"
                    aria-valuemax="10"
                    x-bind:aria-valuenow="v"
                >
                <div class="pcd-pain-slider__ticks" aria-hidden="true">
                    @foreach (range(0, 10) as $tick)
                        <span x-bind:class="{ 'is-active': Number(v) === {{ $tick }} }">{{ $tick }}</span>
                    @endforeach
                </div>
                @error('sessionForm_pain_before')
                    <p class="pcd-field-error">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="pcd-modal-field">
            <div
                class="pcd-pain-slider"
                x-data="{
                    v: Number(@js($sessionForm_pain_after ?? 0)),
                    pullFromWire() {
                        const n = Number($wire.sessionForm_pain_after ?? 0);
                        this.v = Number.isFinite(n) ? n : 0;
                    },
                    pushToWire() {
                        $wire.set('sessionForm_pain_after', Number(this.v), false);
                    },
                }"
                x-init="$watch(() => $wire.showSessionModal, (open) => { if (open) pullFromWire(); })"
                x-on:theralink-sync-session-pain-sliders.window="pullFromWire()"
            >
                <div class="pcd-pain-slider__head">
                    <label class="pcd-label" for="pcd-session-pain-after">Pain level after</label>
                    <span class="pcd-pain-slider__value" aria-live="polite" x-text="v"></span>
                </div>
                <input
                    id="pcd-session-pain-after"
                    class="pcd-pain-slider__input @error('sessionForm_pain_after') is-invalid @enderror"
                    type="range"
                    x-model.number="v"
                    x-on:input="pushToWire()"
                    min="0"
                    max="10"
                    step="1"
                    aria-valuemin="0"
                    aria-valuemax="10"
                    x-bind:aria-valuenow="v"
                >
                <div class="pcd-pain-slider__ticks" aria-hidden="true">
                    @foreach (range(0, 10) as $tick)
                        <span x-bind:class="{ 'is-active': Number(v) === {{ $tick }} }">{{ $tick }}</span>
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
