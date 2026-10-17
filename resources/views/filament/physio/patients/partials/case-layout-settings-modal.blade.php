{{-- Pattern A: localStorage section visibility for case detail (no Livewire). --}}
<x-form-modal
    title="Page layout"
    subtitle="Choose which sections appear on this page. Saved in this browser."
    alpine-show="layoutSettingsModalOpen"
    alpine-close-method="closeLayoutSettingsModal"
    dialog-id="case-layout-settings"
    dirty-key="case.layout-settings"
    modal-class="pcd-layout-settings-modal"
>
    <div class="tm-form-body">
        <div class="tm-section">
            <p class="tm-section__title">Case page</p>
            <div class="tm-layout-prefs" role="group" aria-label="Case page sections">
                <div class="tm-layout-prefs__row">
                    <div class="tm-layout-prefs__copy">
                        <p class="tm-layout-prefs__label" id="layout-show-referral-label">Referral &amp; Assessment</p>
                        <p class="tm-hint tm-hint--tight">Referral details, clinical background, and assessment status</p>
                    </div>
                    <label class="tm-toggle" for="layout-show-referral">
                        <span class="sr-only">Show Referral &amp; Assessment</span>
                        <input
                            id="layout-show-referral"
                            type="checkbox"
                            x-model="layoutShowReferral"
                            x-bind:aria-checked="layoutShowReferral.toString()"
                            aria-labelledby="layout-show-referral-label"
                        />
                        <span class="tm-toggle__track" aria-hidden="true"></span>
                        <span class="tm-toggle__text" x-text="layoutShowReferral ? 'On' : 'Off'"></span>
                    </label>
                </div>
            </div>
        </div>

        <div class="tm-section">
            <p class="tm-section__title">Session body</p>
            <div class="tm-layout-prefs" role="group" aria-label="Session body sections">
                <div class="tm-layout-prefs__row">
                    <div class="tm-layout-prefs__copy">
                        <p class="tm-layout-prefs__label" id="layout-show-pain-progression-label">Pain progression</p>
                        <p class="tm-hint tm-hint--tight">Before/after pain chart across sessions</p>
                    </div>
                    <label class="tm-toggle" for="layout-show-pain-progression">
                        <span class="sr-only">Show Pain progression</span>
                        <input
                            id="layout-show-pain-progression"
                            type="checkbox"
                            x-model="layoutShowPainProgression"
                            x-bind:aria-checked="layoutShowPainProgression.toString()"
                            aria-labelledby="layout-show-pain-progression-label"
                        />
                        <span class="tm-toggle__track" aria-hidden="true"></span>
                        <span class="tm-toggle__text" x-text="layoutShowPainProgression ? 'On' : 'Off'"></span>
                    </label>
                </div>

                <div class="tm-layout-prefs__row">
                    <div class="tm-layout-prefs__copy">
                        <p class="tm-layout-prefs__label" id="layout-show-treatment-label">Treatment</p>
                        <p class="tm-hint tm-hint--tight">What was done in the selected session</p>
                    </div>
                    <label class="tm-toggle" for="layout-show-treatment">
                        <span class="sr-only">Show Treatment</span>
                        <input
                            id="layout-show-treatment"
                            type="checkbox"
                            x-model="layoutShowTreatment"
                            x-bind:aria-checked="layoutShowTreatment.toString()"
                            aria-labelledby="layout-show-treatment-label"
                        />
                        <span class="tm-toggle__track" aria-hidden="true"></span>
                        <span class="tm-toggle__text" x-text="layoutShowTreatment ? 'On' : 'Off'"></span>
                    </label>
                </div>

                <div class="tm-layout-prefs__row">
                    <div class="tm-layout-prefs__copy">
                        <p class="tm-layout-prefs__label" id="layout-show-exercises-label">Exercises</p>
                        <p class="tm-hint tm-hint--tight">Exercise assignments for the selected session</p>
                    </div>
                    <label class="tm-toggle" for="layout-show-exercises">
                        <span class="sr-only">Show Exercises</span>
                        <input
                            id="layout-show-exercises"
                            type="checkbox"
                            x-model="layoutShowExercises"
                            x-bind:aria-checked="layoutShowExercises.toString()"
                            aria-labelledby="layout-show-exercises-label"
                        />
                        <span class="tm-toggle__track" aria-hidden="true"></span>
                        <span class="tm-toggle__text" x-text="layoutShowExercises ? 'On' : 'Off'"></span>
                    </label>
                </div>

                <div class="tm-layout-prefs__row">
                    <div class="tm-layout-prefs__copy">
                        <p class="tm-layout-prefs__label" id="layout-show-templates-label">Templates</p>
                        <p class="tm-hint tm-hint--tight">Assigned re-assessment templates for the session</p>
                    </div>
                    <label class="tm-toggle" for="layout-show-templates">
                        <span class="sr-only">Show Templates</span>
                        <input
                            id="layout-show-templates"
                            type="checkbox"
                            x-model="layoutShowTemplates"
                            x-bind:aria-checked="layoutShowTemplates.toString()"
                            aria-labelledby="layout-show-templates-label"
                        />
                        <span class="tm-toggle__track" aria-hidden="true"></span>
                        <span class="tm-toggle__text" x-text="layoutShowTemplates ? 'On' : 'Off'"></span>
                    </label>
                </div>
            </div>
        </div>

        <p class="tm-hint">Overview and Sessions stay visible. Expand/collapse within a section is unchanged.</p>
    </div>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-on:click="closeLayoutSettingsModal()"
        >Done</button>
    </div>
</x-form-modal>
