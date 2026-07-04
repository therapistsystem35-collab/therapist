{{--
    Export modal partial (Pattern A). Required variables:
      - $modalTitle      (string)
      - $modalSubtitle   (?string)
      - $exportAction    (string) Livewire method: exportRecord | exportCase
      - $showScopeToggle (bool) full record vs cases-only scope pills
--}}
<x-form-modal
    :title="$modalTitle"
    :subtitle="$modalSubtitle ?? null"
    alpine-show="exportModalOpen"
    wire-reset-method="resetExportForm"
    lock-when="exportSubmitting"
    dialog-id="export-record-modal"
>
    <div
        x-data="{
            scope: 'full',
            setScope(newScope) {
                this.scope = newScope;
                const fullOnly = ['medications', 'medical_history', 'surgical_history', 'rehabilitation'];
                fullOnly.forEach(k => $wire.set('exportSections.' + k, newScope === 'full'));
            },
        }"
        x-on:close-export-modal.window="scope = 'full'"
    >
        <fieldset class="tm-form-body" x-bind:disabled="exportSubmitting">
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
                    <input type="checkbox" wire:model="exportSections.personal_info">
                    <span>Personal information</span>
                </label>

                <label class="tm-export-check">
                    <input type="checkbox" wire:model="exportSections.referral">
                    <span>Referral, diagnosis &amp; health background</span>
                </label>

                <label class="tm-export-check" x-show="scope === 'full'">
                    <input type="checkbox" wire:model="exportSections.medications">
                    <span>Medications</span>
                </label>

                <label class="tm-export-check" x-show="scope === 'full'">
                    <input type="checkbox" wire:model="exportSections.medical_history">
                    <span>Medical history</span>
                </label>

                <label class="tm-export-check" x-show="scope === 'full'">
                    <input type="checkbox" wire:model="exportSections.surgical_history">
                    <span>Surgical history</span>
                </label>

                <label class="tm-export-check" x-show="scope === 'full'">
                    <input type="checkbox" wire:model="exportSections.rehabilitation">
                    <span>Previous rehabilitation</span>
                </label>

                <label class="tm-export-check">
                    <input type="checkbox" wire:model="exportSections.cases">
                    <span>Cases, sessions, examinations &amp; documents</span>
                </label>

                <label class="tm-export-check">
                    <input type="checkbox" wire:model="exportSections.notes">
                    <span>Clinical notes &amp; assessment forms</span>
                </label>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="exportSubmitting"
                x-on:click="if (!exportSubmitting) { exportModalOpen = false; scope = 'full'; $wire.resetExportForm(); }"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="exportSubmitting"
                x-on:click="
                    if (exportSubmitting) return;
                    exportSubmitting = true;
                    $wire.{{ $exportAction }}().finally(() => {
                        exportSubmitting = false;
                        exportModalOpen = false;
                        scope = 'full';
                    });
                "
            >
                <span x-show="! exportSubmitting">
                    <x-physio.icon name="download" class="pp-icon pp-icon--sm" aria-hidden="true" />
                    Download PDF
                </span>
                <span x-show="exportSubmitting" x-cloak>Generating PDF…</span>
            </button>
        </div>
    </div>
</x-form-modal>
