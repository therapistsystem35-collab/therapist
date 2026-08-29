<x-form-modal
    title="Edit Activities"
    subtitle="Activity limits apply to this case only."
    alpine-show="editCaseActivitiesModalOpen"
    alpine-close-method="editActivitiesDraftAccidentalClose($wire)"
    lock-when="editCaseActivitiesSubmitting"
    dialog-id="edit-case-activities"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (editCaseActivitiesSubmitting) return;
            if (! $el.reportValidity()) return;
            editCaseActivitiesSubmitting = true;
            $wire.saveCaseActivities().finally(() => { editCaseActivitiesSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="editActivities" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="editCaseActivitiesSubmitting"
            x-on:input.debounce.400ms="editActivitiesDraftQueueSave($wire)"
            x-on:change="editActivitiesDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Activities</p>

                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="edit-case-activities-personal" class="tm-label">Personal Activities</label>
                        <textarea
                            id="edit-case-activities-personal"
                            rows="3"
                            wire:model.blur="caseActivitiesEdit_activities_personal"
                            class="tm-input tm-input--textarea @error('caseActivitiesEdit_activities_personal') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseActivitiesEdit_activities_personal')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-activities-work" class="tm-label">Occupational / Work Activities</label>
                        <textarea
                            id="edit-case-activities-work"
                            rows="3"
                            wire:model.blur="caseActivitiesEdit_activities_work"
                            class="tm-input tm-input--textarea @error('caseActivitiesEdit_activities_work') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseActivitiesEdit_activities_work')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-activities-leisure" class="tm-label">Leisure Activities</label>
                        <textarea
                            id="edit-case-activities-leisure"
                            rows="3"
                            wire:model.blur="caseActivitiesEdit_activities_leisure"
                            class="tm-input tm-input--textarea @error('caseActivitiesEdit_activities_leisure') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseActivitiesEdit_activities_leisure')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-activities-devices" class="tm-label">Assistive / Adaptive Devices</label>
                        <textarea
                            id="edit-case-activities-devices"
                            rows="3"
                            wire:model.blur="caseActivitiesEdit_activities_devices"
                            class="tm-input tm-input--textarea @error('caseActivitiesEdit_activities_devices') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseActivitiesEdit_activities_devices')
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
                x-bind:disabled="editCaseActivitiesSubmitting"
                x-on:click="if (!editCaseActivitiesSubmitting) editActivitiesDraftCancel($wire)"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="editCaseActivitiesSubmitting"
            >
                <x-loading.busy-button alpine-busy="editCaseActivitiesSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
