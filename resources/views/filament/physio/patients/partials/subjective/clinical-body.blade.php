@php
    $clinicalDraftFields = [
        'profileForm_profession',
        'profileForm_educational_level',
        'profileForm_marital_status',
        'profileForm_nb_children',
        'profileForm_mother_name',
        'profileForm_father_name',
        'profileForm_first_visit_date',
        'profileForm_workplace',
        'profileForm_work_phone',
        'profileForm_clinical_note',
    ];
@endphp

<div
    id="section-social"
    class="pp-card si-clinical-card"
    x-data="theralinkSubjectiveDraftForm({
        key: @js('subjective-clinical-intake:'.$patient->id),
        fields: @js($clinicalDraftFields),
        submitMethod: 'saveClinicalIntakeDetails',
    })"
    x-on:clinical-intake-form-saved.window="handleSaved()"
>
    <div class="pp-card-head">
        <div>
            <p class="pp-section-label">Demographic</p>
            <p class="pp-section-sub">Edit fields directly — save when something changes</p>
        </div>
    </div>

    <form
        class="si-clinical-form"
        x-on:submit.prevent="saveForm()"
        x-on:input="markDirty()"
        x-on:change="markDirty()"
    >
        <fieldset class="si-overview-form__body" x-bind:disabled="submitting">
            <div class="si-clinical-block" id="section-social-fields">
                <div class="si-clinical-block__head">
                    <p class="si-clinical-block__title">Social &amp; Background</p>
                    <p class="si-clinical-block__desc">Fill when clinically relevant</p>
                </div>

                <div class="si-overview-grid">
                    <div>
                        <label class="pp-inp-label" for="so-prof">Profession</label>
                        <input id="so-prof" type="text" class="pp-inp" wire:model="profileForm_profession" placeholder="e.g. Engineer">
                        @error('profileForm.profession')<p class="si-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="pp-inp-label" for="so-edu">Education level</label>
                        <select id="so-edu" class="pp-inp" wire:model="profileForm_educational_level">
                            <option value="">— Select —</option>
                            <option value="Primary">Primary</option>
                            <option value="Secondary">Secondary</option>
                            <option value="University">University</option>
                            <option value="Postgraduate">Postgraduate</option>
                        </select>
                        @error('profileForm.educational_level')<p class="si-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="pp-inp-label" for="so-marital">Social status</label>
                        <select id="so-marital" class="pp-inp" wire:model="profileForm_marital_status">
                            <option value="">— Select —</option>
                            <option value="single">Single</option>
                            <option value="married">Married</option>
                            <option value="divorced">Divorced</option>
                            <option value="widowed">Widowed</option>
                        </select>
                        @error('profileForm.marital_status')<p class="si-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="pp-inp-label" for="so-children">No. of children</label>
                        <input id="so-children" type="number" min="0" class="pp-inp" wire:model="profileForm_nb_children" placeholder="0">
                        @error('profileForm.nb_children')<p class="si-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="pp-inp-label" for="so-mother">Mother name</label>
                        <input id="so-mother" type="text" class="pp-inp" wire:model="profileForm_mother_name" placeholder="Mother's full name" x-name-capitalize>
                        @error('profileForm.mother_name')<p class="si-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="pp-inp-label" for="so-father">Father name</label>
                        <input id="so-father" type="text" class="pp-inp" wire:model="profileForm_father_name" placeholder="Father's full name" x-name-capitalize>
                        @error('profileForm.father_name')<p class="si-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="pp-inp-label" for="so-first-visit">Date of 1st visit</label>
                        <input id="so-first-visit" type="date" class="pp-inp" wire:model="profileForm_first_visit_date" max="{{ now()->toDateString() }}">
                        @error('profileForm.first_visit_date')<p class="si-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="pp-inp-label" for="so-workplace">Workplace / Employer</label>
                        <input id="so-workplace" type="text" class="pp-inp" wire:model="profileForm_workplace" placeholder="Company or employer name">
                        @error('profileForm.workplace')<p class="si-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="pp-inp-label" for="so-work-phone">Work phone</label>
                        <x-phone-country-input id="so-work-phone" model="profileForm_work_phone" :value="$profileForm_work_phone ?? ''" class="pp-inp" blur />
                        @error('profileForm.work_phone')<p class="si-field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            <div class="si-clinical-block" id="section-clinical-note">
                <div class="si-clinical-block__head">
                    <p class="si-clinical-block__title">Note</p>
                </div>
                <div class="si-overview-grid">
                    <div class="si-overview-grid__full">
                        <label class="pp-inp-label" for="clinical-note">Clinical note</label>
                        <textarea
                            id="clinical-note"
                            rows="5"
                            class="pp-inp"
                            wire:model="profileForm_clinical_note"
                            placeholder="General clinical observations, reminders, or context for this patient…"
                        ></textarea>
                        @error('profileForm.clinical_note')
                            <p class="si-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="pp-form-actions si-overview-form__actions" x-bind:class="{ 'is-active': dirty }">
            <p class="si-overview-form__hint" x-show="!dirty" x-cloak>No unsaved changes</p>
            <p class="si-overview-form__hint si-overview-form__hint--dirty" x-show="dirty" x-cloak>Unsaved changes</p>
            <p class="si-overview-form__hint" x-show="restored" x-cloak>Restored unsaved changes</p>
            <button
                type="button"
                class="pp-btn-cancel"
                x-show="dirty"
                x-cloak
                x-bind:disabled="submitting"
                x-on:click="discardChanges()"
            >
                Discard
            </button>
            <button
                type="submit"
                class="pp-btn-primary"
                x-bind:disabled="!dirty || submitting"
            >
                <x-loading.busy-button alpine-busy="submitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</div>
