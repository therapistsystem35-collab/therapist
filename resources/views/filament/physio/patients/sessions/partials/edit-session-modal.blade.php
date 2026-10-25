<x-form-modal
    title="Edit Session"
    subtitle="Update the details for this treatment session."
    alpine-show="editSessionModalOpen"
    alpine-close-method="editSessionDraftAccidentalClose($wire)"
    lock-when="editSessionSubmitting"
    dialog-id="session-edit"
    dirty-key="case.edit-session"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (editSessionSubmitting) return;
            if (! $el.reportValidity()) return;
            editSessionSubmitting = true;
            const pushPain = typeof window.theralinkPushSessionPainSliders === 'function'
                ? window.theralinkPushSessionPainSliders($wire, {
                    beforeId: 'session-edit-pain-before',
                    afterId: 'session-edit-pain-after',
                    beforeProp: 'sessionEdit_pain_before',
                    afterProp: 'sessionEdit_pain_after',
                })
                : Promise.resolve();
            pushPain
                .then(() => $wire.saveSession())
                .then(() => {
                    editSessionModalOpen = false;
                    if (typeof editSessionDraftHandleSaved === 'function') {
                        editSessionDraftHandleSaved($wire);
                    }
                })
                .catch(() => {})
                .finally(() => { editSessionSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="editSession" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="editSessionSubmitting"
            x-on:input.debounce.400ms="editSessionDraftQueueSave($wire)"
            x-on:change="editSessionDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Session details</p>

                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="session-edit-date" class="tm-label">
                            Date <span class="tm-required">*</span>
                        </label>
                        <input
                            id="session-edit-date"
                            type="date"
                            required
                            wire:model.blur="sessionEdit_date"
                            class="tm-input @error('sessionEdit_date') is-invalid @enderror"
                        />
                        @error('sessionEdit_date')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-edit-duration" class="tm-label">Duration (minutes)</label>
                        <input
                            id="session-edit-duration"
                            type="number"
                            min="1"
                            max="480"
                            wire:model.blur="sessionEdit_duration"
                            class="tm-input @error('sessionEdit_duration') is-invalid @enderror"
                            placeholder="e.g. 45"
                        />
                        @error('sessionEdit_duration')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-edit-progression" class="tm-label">Progression evaluation</label>
                        <select
                            id="session-edit-progression"
                            wire:model.blur="sessionEdit_progression"
                            class="tm-input @error('sessionEdit_progression') is-invalid @enderror"
                        >
                            <option value="">Select progression</option>
                            @foreach (\App\Domains\Sessions\Support\SessionProgressionEvaluations::optionsFor($sessionEdit_progression) as $progression)
                                <option value="{{ $progression }}">{{ $progression }}</option>
                            @endforeach
                        </select>
                        @error('sessionEdit_progression')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <div
                            class="pcd-pain-slider"
                            x-data="{
                                v: Number(@js($sessionEdit_pain_before ?? 0)),
                                pullFromWire() {
                                    const n = Number($wire.sessionEdit_pain_before ?? 0);
                                    this.v = Number.isFinite(n) ? n : 0;
                                },
                            }"
                            x-init="$watch(() => editSessionModalOpen, (open) => { if (open) pullFromWire(); })"
                            x-on:theralink-sync-session-pain-sliders.window="pullFromWire()"
                        >
                            <div class="pcd-pain-slider__head">
                                <label class="tm-label" for="session-edit-pain-before">Pain level before</label>
                                <span class="pcd-pain-slider__value" aria-live="polite" x-text="v"></span>
                            </div>
                            <input
                                id="session-edit-pain-before"
                                class="pcd-pain-slider__input @error('sessionEdit_pain_before') is-invalid @enderror"
                                type="range"
                                x-model.number="v"
                                min="0"
                                max="10"
                                step="1"
                                aria-valuemin="0"
                                aria-valuemax="10"
                                x-bind:aria-valuenow="v"
                            />
                            <div class="pcd-pain-slider__ticks" aria-hidden="true">
                                @foreach (range(0, 10) as $tick)
                                    <span x-bind:class="{ 'is-active': Number(v) === {{ $tick }} }">{{ $tick }}</span>
                                @endforeach
                            </div>
                            @error('sessionEdit_pain_before')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>

                    <div class="tm-field tm-field--full">
                        <div
                            class="pcd-pain-slider"
                            x-data="{
                                v: Number(@js($sessionEdit_pain_after ?? 0)),
                                pullFromWire() {
                                    const n = Number($wire.sessionEdit_pain_after ?? 0);
                                    this.v = Number.isFinite(n) ? n : 0;
                                },
                            }"
                            x-init="$watch(() => editSessionModalOpen, (open) => { if (open) pullFromWire(); })"
                            x-on:theralink-sync-session-pain-sliders.window="pullFromWire()"
                        >
                            <div class="pcd-pain-slider__head">
                                <label class="tm-label" for="session-edit-pain-after">Pain level after</label>
                                <span class="pcd-pain-slider__value" aria-live="polite" x-text="v"></span>
                            </div>
                            <input
                                id="session-edit-pain-after"
                                class="pcd-pain-slider__input @error('sessionEdit_pain_after') is-invalid @enderror"
                                type="range"
                                x-model.number="v"
                                min="0"
                                max="10"
                                step="1"
                                aria-valuemin="0"
                                aria-valuemax="10"
                                x-bind:aria-valuenow="v"
                            />
                            <div class="pcd-pain-slider__ticks" aria-hidden="true">
                                @foreach (range(0, 10) as $tick)
                                    <span x-bind:class="{ 'is-active': Number(v) === {{ $tick }} }">{{ $tick }}</span>
                                @endforeach
                            </div>
                            @error('sessionEdit_pain_after')
                                <span class="tm-error">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="session-edit-notes" class="tm-label">Notes</label>
                        <textarea
                            id="session-edit-notes"
                            rows="4"
                            maxlength="5000"
                            wire:model.blur="sessionEdit_notes"
                            class="tm-input tm-input--textarea @error('sessionEdit_notes') is-invalid @enderror"
                            placeholder="Session notes, observations…"
                        ></textarea>
                        @error('sessionEdit_notes')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="session-edit-feedback" class="tm-label">Feedback</label>
                        <textarea
                            id="session-edit-feedback"
                            rows="4"
                            maxlength="5000"
                            wire:model.blur="sessionEdit_feedback"
                            class="tm-input tm-input--textarea @error('sessionEdit_feedback') is-invalid @enderror"
                            placeholder="Patient feedback, response to treatment…"
                        ></textarea>
                        @error('sessionEdit_feedback')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="session-edit-treatment" class="tm-label">Treatment</label>
                        <textarea
                            id="session-edit-treatment"
                            rows="4"
                            maxlength="5000"
                            wire:model.blur="sessionEdit_treatment"
                            class="tm-input tm-input--textarea @error('sessionEdit_treatment') is-invalid @enderror"
                            placeholder="Treatment provided, techniques used, plan adjustments…"
                        ></textarea>
                        @error('sessionEdit_treatment')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="editSessionSubmitting"
                x-on:click="if (!editSessionSubmitting) editSessionDraftCancel($wire)"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="editSessionSubmitting"
            >
                <x-loading.busy-button alpine-busy="editSessionSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
