<x-form-modal
    title="Edit Case"
    subtitle="Update clinical details for this case."
    alpine-show="editCaseModalOpen"
    alpine-close-method="editCaseDetailDraftAccidentalClose($wire)"
    lock-when="editCaseSubmitting"
    dialog-id="edit-case-info"
    dirty-key="case.info"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (editCaseSubmitting) return;
            if (! $el.reportValidity()) return;
            editCaseSubmitting = true;
            $wire.saveCaseInfo().finally(() => { editCaseSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="editCaseDetail" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="editCaseSubmitting"
            x-on:input.debounce.400ms="editCaseDetailDraftQueueSave($wire)"
            x-on:change="editCaseDetailDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Classification</p>

                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="edit-case-status" class="tm-label">Status <span class="tm-required">*</span></label>
                        <select
                            id="edit-case-status"
                            required
                            wire:model.blur="caseEdit_status"
                            class="tm-input @error('caseEdit_status') is-invalid @enderror"
                        >
                            <option value="active">Active</option>
                            <option value="on_hold">On hold</option>
                        </select>
                        @error('caseEdit_status')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <p class="tm-hint">Use Close Case to discharge and close this case.</p>
                    </div>

                    <div class="tm-field">
                        <label for="edit-case-body-area" class="tm-label">Body area <span class="tm-required">*</span></label>
                        <select
                            id="edit-case-body-area"
                            required
                            wire:model.blur="caseEdit_body_area"
                            class="tm-input @error('caseEdit_body_area') is-invalid @enderror"
                        >
                            <option value="">Select body area</option>
                            @foreach (\App\Domains\Injuries\Support\CaseBodyAreas::values() as $bodyArea)
                                <option value="{{ $bodyArea }}">{{ $bodyArea }}</option>
                            @endforeach
                        </select>
                        @error('caseEdit_body_area')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <span class="tm-label" id="edit-case-severity-label">Severity</span>
                        <div
                            class="tm-type-grid case-sev-toggle @error('caseEdit_severity') is-invalid @enderror"
                            x-data="{ selectedSeverity: @js($caseEdit_severity) }"
                            x-on:case-edit-severity-sync.window="selectedSeverity = $wire.get('caseEdit_severity') ?? null"
                            role="radiogroup"
                            aria-labelledby="edit-case-severity-label"
                        >
                            @foreach (['mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe'] as $value => $label)
                                @php
                                    $isSelected = $caseEdit_severity === $value;
                                @endphp
                                <button
                                    type="button"
                                    wire:key="edit-case-severity-{{ $value }}"
                                    class="tm-choice-btn case-sev-toggle__btn case-sev-toggle__btn--{{ $value }} {{ $isSelected ? 'is-selected' : '' }}"
                                    x-bind:class="{ 'is-selected': selectedSeverity === '{{ $value }}' }"
                                    x-on:click.stop="
                                        selectedSeverity = selectedSeverity === '{{ $value }}' ? null : '{{ $value }}';
                                        $wire.set('caseEdit_severity', selectedSeverity, false);
                                        if (typeof editCaseDetailDraftQueueSave === 'function') editCaseDetailDraftQueueSave($wire);
                                    "
                                    role="radio"
                                    x-bind:aria-checked="selectedSeverity === '{{ $value }}' ? 'true' : 'false'"
                                >{{ $label }}</button>
                            @endforeach
                        </div>
                        @error('caseEdit_severity')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="tm-section">
                <p class="tm-section__title">Clinical</p>

                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="edit-case-injury-type" class="tm-label">Case type</label>
                        <input
                            id="edit-case-injury-type"
                            type="text"
                            wire:model.blur="caseEdit_injury_type"
                            class="tm-input @error('caseEdit_injury_type') is-invalid @enderror"
                            placeholder="e.g. Sports injury"
                            maxlength="255"
                        />
                        @error('caseEdit_injury_type')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="edit-case-cause" class="tm-label">Cause</label>
                        <input
                            id="edit-case-cause"
                            type="text"
                            wire:model.blur="caseEdit_cause"
                            class="tm-input @error('caseEdit_cause') is-invalid @enderror"
                            placeholder="e.g. Fall, accident…"
                            maxlength="255"
                        />
                        @error('caseEdit_cause')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="tm-section">
                <p class="tm-section__title">Clinical notes</p>

                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="edit-case-diagnose" class="tm-label">Diagnosis</label>
                        <textarea
                            id="edit-case-diagnose"
                            rows="3"
                            wire:model.blur="caseEdit_diagnose"
                            class="tm-input tm-input--textarea @error('caseEdit_diagnose') is-invalid @enderror"
                            placeholder="Write the diagnosis after completing the physical assessment…"
                            maxlength="5000"
                        ></textarea>
                        @error('caseEdit_diagnose')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-notes" class="tm-label">Notes</label>
                        <textarea
                            id="edit-case-notes"
                            rows="3"
                            wire:model.blur="caseEdit_notes"
                            class="tm-input tm-input--textarea @error('caseEdit_notes') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseEdit_notes')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-discharge-summary" class="tm-label">Discharge summary</label>
                        <textarea
                            id="edit-case-discharge-summary"
                            rows="3"
                            wire:model.blur="caseEdit_discharge_summary"
                            class="tm-input tm-input--textarea @error('caseEdit_discharge_summary') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseEdit_discharge_summary')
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
                x-bind:disabled="editCaseSubmitting"
                x-on:click="if (!editCaseSubmitting) editCaseDetailDraftCancel($wire)"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="editCaseSubmitting"
            >
                <x-loading.busy-button alpine-busy="editCaseSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
