{{--
    Export modal partial (Pattern A). Required variables:
      - $modalTitle         (string)
      - $modalSubtitle      (?string)
      - $exportRoute        (string) named route for POST form action
      - $encryptedPatientId (string)
      - $encryptedCaseId    (?string) required for case report export
      - $showScopeToggle    (bool) full record vs cases-only scope pills
--}}
@php
    $defaultScope = ! empty($showScopeToggle) ? 'full' : 'case';
@endphp
<x-form-modal
    :title="$modalTitle"
    :subtitle="$modalSubtitle ?? null"
    alpine-show="exportModalOpen"
    alpine-close-method="closeExportModal"
    dialog-id="export-record-modal"
>
    <form
        method="POST"
        action="{{ route($exportRoute) }}"
        x-data="{
            exporting: false,
            scope: @js($defaultScope),
            caseSections: ['cases', 'notes'],
            hasScopeToggle: @js((bool) ! empty($showScopeToggle)),
            setScope(newScope) {
                this.scope = newScope;
                this.$root.querySelectorAll('[data-export-section]').forEach((input) => {
                    const name = input.getAttribute('data-export-section');
                    // Case-detail modal has no Full/Cases toggle — every visible box stays editable.
                    if (! this.hasScopeToggle || newScope === 'full') {
                        input.disabled = false;
                        input.checked = true;
                        return;
                    }
                    // Profile Cases-only scope: sessions + notes exclusively.
                    const keep = this.caseSections.includes(name);
                    input.checked = keep;
                    input.disabled = ! keep;
                });
            },
            resetScope() {
                this.setScope(@js($defaultScope));
                this.exporting = false;
            },
        }"
        x-on:reset-export-modal.window="resetScope()"
        x-on:submit.prevent="
            if (exporting) return;
            exporting = true;
            const queue = window.__theralinkQueueExportForm;
            if (typeof queue !== 'function') {
                $el.submit();
                return;
            }
            queue($el, {
                title: 'Export PDF queued',
                body: 'We\'ll add a Download notification to your bell menu when it\'s ready.',
            })
                .then(() => { $dispatch('close-export-modal'); })
                .finally(() => { exporting = false; });
        "
    >
        @csrf
        <input type="hidden" name="patient_id" value="{{ $encryptedPatientId }}">
        @if (! empty($encryptedCaseId))
            <input type="hidden" name="case_id" value="{{ $encryptedCaseId }}">
        @endif

        <fieldset class="tm-form-body">
            <p class="tm-export-hint">
                @if (! empty($showScopeToggle))
                    Full record includes every section. Cases only exports sessions and clinical notes — uncheck anything you want omitted.
                @else
                    The case report includes the same clinical sections shown on this case page.
                @endif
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

            @if (empty($showScopeToggle))
                <input type="hidden" name="sections[]" value="cases">
            @endif

            @if (! empty($showScopeToggle))
            <div class="tm-export-sections">
                <label class="tm-export-check" @if (! empty($showScopeToggle)) x-show="scope === 'full'" x-cloak @endif>
                    <input type="checkbox" name="sections[]" value="personal_info" data-export-section="personal_info" checked>
                    <span>Personal information</span>
                </label>

                <label class="tm-export-check" @if (! empty($showScopeToggle)) x-show="scope === 'full'" x-cloak @endif>
                    <input type="checkbox" name="sections[]" value="referral" data-export-section="referral" checked>
                    <span>Referral, diagnosis &amp; health background</span>
                </label>

                @if (! empty($showScopeToggle))
                    <label class="tm-export-check" x-show="scope === 'full'" x-cloak>
                        <input type="checkbox" name="sections[]" value="medications" data-export-section="medications" checked>
                        <span>Medications</span>
                    </label>

                    <label class="tm-export-check" x-show="scope === 'full'" x-cloak>
                        <input type="checkbox" name="sections[]" value="medical_history" data-export-section="medical_history" checked>
                        <span>Medical history</span>
                    </label>

                    <label class="tm-export-check" x-show="scope === 'full'" x-cloak>
                        <input type="checkbox" name="sections[]" value="surgical_history" data-export-section="surgical_history" checked>
                        <span>Surgical history</span>
                    </label>

                    <label class="tm-export-check" x-show="scope === 'full'" x-cloak>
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
            @endif
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="exporting"
                x-on:click="resetScope(); $dispatch('close-export-modal')"
            >
                Cancel
            </button>
            {{--
                Do not resetScope() here, because resetting would re-check
                sections before the browser serializes the GET.
            --}}
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="exporting">
                <x-physio.icon name="download" class="pp-icon pp-icon--sm" aria-hidden="true" />
                <x-loading.busy-button alpine-busy="exporting" idle-label="Export PDF" busy-label="Exporting PDF…" />
            </button>
        </div>
    </form>
</x-form-modal>
