{{--
    Export modal partial (Pattern A). Required variables:
      - $modalTitle         (string)
      - $modalSubtitle      (?string)
      - $exportRoute        (string) named route for GET form action
      - $encryptedPatientId (string)
      - $encryptedCaseId    (?string) required for case report export
      - $showScopeToggle    (bool) full record vs cases-only scope pills
--}}
<x-form-modal
    :title="$modalTitle"
    :subtitle="$modalSubtitle ?? null"
    alpine-show="exportModalOpen"
    dialog-id="export-record-modal"
>
    <form
        method="GET"
        action="{{ route($exportRoute) }}"
        x-data="{
            scope: {{ ! empty($showScopeToggle) ? "'full'" : "'case'" }},
            setScope(newScope) {
                this.scope = newScope;
                const fullOnly = ['medications', 'medical_history', 'surgical_history', 'rehabilitation'];
                fullOnly.forEach((name) => {
                    const input = this.$root.querySelector('[data-export-section=\"' + name + '\"]');
                    if (! input) return;
                    input.checked = newScope === 'full';
                    input.disabled = newScope !== 'full';
                });
            },
            resetScope() {
                this.scope = {{ ! empty($showScopeToggle) ? "'full'" : "'case'" }};
                this.$root.querySelectorAll('[data-export-section]').forEach((input) => {
                    input.disabled = false;
                    input.checked = true;
                });
                @if (empty($showScopeToggle))
                this.setScope('case');
                @endif
            },
        }"
        x-on:close-export-modal.window="resetScope()"
    >
        <input type="hidden" name="patient_id" value="{{ $encryptedPatientId }}">
        @if (! empty($encryptedCaseId))
            <input type="hidden" name="case_id" value="{{ $encryptedCaseId }}">
        @endif

        <fieldset class="tm-form-body">
            <p class="tm-export-hint">
                Choose what to include. Full record exports every section of the patient file (profile, history, cases, examinations, sessions, and forms).
            </p>

            @if (! empty($showScopeToggle))
                <div class="tm-export-scope-grid">
                    <button
                        type="button"
                        class="tm-export-scope-card"
                        x-bind:class="{ 'is-selected': scope === 'full' }"
                        x-on:click="setScope('full')"
                    >
                        <span class="tm-export-scope-card__icon" aria-hidden="true">
                            <x-physio.icon name="file-text" class="pp-icon pp-icon--md" />
                        </span>
                        <span class="tm-export-scope-card__title">Full record</span>
                        <span class="tm-export-scope-card__desc">All sections &amp; history</span>
                        <span class="tm-export-scope-card__check" x-show="scope === 'full'" x-cloak aria-hidden="true">
                            <x-physio.icon name="check" class="pp-icon pp-icon--sm" />
                        </span>
                    </button>

                    <button
                        type="button"
                        class="tm-export-scope-card"
                        x-bind:class="{ 'is-selected': scope === 'case' }"
                        x-on:click="setScope('case')"
                    >
                        <span class="tm-export-scope-card__icon" aria-hidden="true">
                            <x-physio.icon name="folder-open" class="pp-icon pp-icon--md" />
                        </span>
                        <span class="tm-export-scope-card__title">Cases only</span>
                        <span class="tm-export-scope-card__desc">Sessions &amp; notes</span>
                        <span class="tm-export-scope-card__check" x-show="scope === 'case'" x-cloak aria-hidden="true">
                            <x-physio.icon name="check" class="pp-icon pp-icon--sm" />
                        </span>
                    </button>
                </div>
            @endif

            <div class="tm-export-sections">
                <label class="tm-export-check">
                    <input type="checkbox" name="sections[]" value="personal_info" data-export-section="personal_info" checked>
                    <span>Personal information</span>
                </label>

                <label class="tm-export-check">
                    <input type="checkbox" name="sections[]" value="referral" data-export-section="referral" checked>
                    <span>Referral, diagnosis &amp; health background</span>
                </label>

                @if (! empty($showScopeToggle))
                    <label class="tm-export-check" x-show="scope === 'full'">
                        <input type="checkbox" name="sections[]" value="medications" data-export-section="medications" checked>
                        <span>Medications</span>
                    </label>

                    <label class="tm-export-check" x-show="scope === 'full'">
                        <input type="checkbox" name="sections[]" value="medical_history" data-export-section="medical_history" checked>
                        <span>Medical history</span>
                    </label>

                    <label class="tm-export-check" x-show="scope === 'full'">
                        <input type="checkbox" name="sections[]" value="surgical_history" data-export-section="surgical_history" checked>
                        <span>Surgical history</span>
                    </label>

                    <label class="tm-export-check" x-show="scope === 'full'">
                        <input type="checkbox" name="sections[]" value="rehabilitation" data-export-section="rehabilitation" checked>
                        <span>Previous rehabilitation</span>
                    </label>
                @endif

                <label class="tm-export-check">
                    <input type="checkbox" name="sections[]" value="cases" data-export-section="cases" checked>
                    <span>Cases, sessions, examinations &amp; documents</span>
                </label>

                <label class="tm-export-check">
                    <input type="checkbox" name="sections[]" value="notes" data-export-section="notes" checked>
                    <span>Clinical notes &amp; assessment forms</span>
                </label>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="exportModalOpen = false; resetScope();"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-on:click="exportModalOpen = false"
            >
                <x-physio.icon name="download" class="pp-icon pp-icon--sm" aria-hidden="true" />
                Export PDF
            </button>
        </div>
    </form>
</x-form-modal>
