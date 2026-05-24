{{--
    Export modal partial. Required variables:
      - $modalTitle      (string)   header title
      - $modalSubtitle   (?string)  subtitle (typically patient name + file no)
      - $exportAction    (string)   Livewire method name: 'exportRecord' or 'exportCase'
      - $showScopeToggle (bool)     whether the "Full record / This case only" pills are shown

    Visibility is driven by Alpine ($wire.showExportModal) so opening/closing is
    instant. The modal stays in the DOM. Centering uses .tl-modal-overlay class
    so Livewire morphdom never collapses inline display:flex during re-renders.

    Section state lives in the Livewire $exportSections property via wire:model.
    The scope toggle is Alpine-only UI: switching to "Cases only" calls $wire.set()
    to uncheck the full-record-only sections so the component state stays consistent.
--}}
<template x-teleport="body">
    <div
        class="tl-modal-overlay"
        x-data="{
            scope: 'full',
            setScope(newScope) {
                this.scope = newScope;
                const fullOnly = ['medications', 'medical_history', 'surgical_history', 'rehabilitation'];
                fullOnly.forEach(k => $wire.set('exportSections.' + k, newScope === 'full'));
            }
        }"
        x-bind:class="{ 'is-open': $wire.showExportModal }"
        x-cloak
        x-on:close-export-modal.window="scope = 'full';"
        wire:click.self="closeExportModal"
    >
        <div
            style="position: relative; width: 100%; max-width: 520px; background: #ffffff;
                   border-radius: 12px; padding: 24px; z-index: 10000;
                   box-shadow: 0 20px 60px rgba(0,0,0,0.2);
                   max-height: 90vh; overflow-y: auto;"
            wire:click.stop
            role="dialog"
            aria-modal="true"
            aria-labelledby="export-modal-title"
        >
            {{-- Header --}}
            <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom:6px;">
                <div>
                    <h3 id="export-modal-title" style="font-size:16px; font-weight:600; color:#111827; margin:0 0 4px 0;">
                        {{ $modalTitle }}
                    </h3>
                    @if (! empty($modalSubtitle))
                        <p style="font-size:12px; color:#6b7280; margin:0;">
                            {{ $modalSubtitle }}
                        </p>
                    @endif
                </div>
                <button
                    type="button"
                    wire:click="closeExportModal"
                    aria-label="Close"
                    style="background:transparent; border:none; cursor:pointer; color:#9ca3af; font-size:18px; line-height:1; padding:4px 6px;"
                >
                    &times;
                </button>
            </div>

            <p style="font-size:11px; color:#9ca3af; margin:0 0 16px 0;">
                Choose what to include in the export. All sections are selected by default.
            </p>

            {{-- Scope toggle (only on patient profile export) --}}
            @if (! empty($showScopeToggle))
                <div style="display:inline-flex; background:#f3f4f6; border:1px solid #e5e7eb;
                            border-radius:8px; padding:3px; gap:2px; margin-bottom:16px;">
                    <button
                        type="button"
                        x-on:click="setScope('full')"
                        :style="scope === 'full'
                            ? 'background:#ffffff; color:#111827; box-shadow:0 1px 2px rgba(0,0,0,0.06);'
                            : 'background:transparent; color:#6b7280;'"
                        style="font-size:12px; font-weight:500; padding:6px 14px;
                               border-radius:6px; border:none; cursor:pointer; transition:background .15s, color .15s, box-shadow .15s;"
                    >
                        Full record
                    </button>
                    <button
                        type="button"
                        x-on:click="setScope('case')"
                        :style="scope === 'case'
                            ? 'background:#ffffff; color:#111827; box-shadow:0 1px 2px rgba(0,0,0,0.06);'
                            : 'background:transparent; color:#6b7280;'"
                        style="font-size:12px; font-weight:500; padding:6px 14px;
                               border-radius:6px; border:none; cursor:pointer; transition:background .15s, color .15s, box-shadow .15s;"
                    >
                        Cases only
                    </button>
                </div>
            @endif

            {{-- Section checkboxes --}}
            <div style="display:flex; flex-direction:column; gap:8px; margin-bottom:20px;
                        border:1px solid #e5e7eb; border-radius:8px; padding:14px 16px;">

                <label style="display:flex; align-items:center; gap:10px; font-size:13px; color:#111827; cursor:pointer;">
                    <input type="checkbox" wire:model="exportSections.personal_info" style="accent-color:#185fa5;">
                    <span>Personal information</span>
                </label>

                <label style="display:flex; align-items:center; gap:10px; font-size:13px; color:#111827; cursor:pointer;">
                    <input type="checkbox" wire:model="exportSections.referral" style="accent-color:#185fa5;">
                    <span>Referral &amp; diagnosis</span>
                </label>

                <label
                    style="display:flex; align-items:center; gap:10px; font-size:13px; color:#111827; cursor:pointer;"
                    x-show="scope === 'full'"
                >
                    <input type="checkbox" wire:model="exportSections.medications" style="accent-color:#185fa5;">
                    <span>Medications</span>
                </label>

                <label
                    style="display:flex; align-items:center; gap:10px; font-size:13px; color:#111827; cursor:pointer;"
                    x-show="scope === 'full'"
                >
                    <input type="checkbox" wire:model="exportSections.medical_history" style="accent-color:#185fa5;">
                    <span>Medical history</span>
                </label>

                <label
                    style="display:flex; align-items:center; gap:10px; font-size:13px; color:#111827; cursor:pointer;"
                    x-show="scope === 'full'"
                >
                    <input type="checkbox" wire:model="exportSections.surgical_history" style="accent-color:#185fa5;">
                    <span>Surgical history</span>
                </label>

                <label
                    style="display:flex; align-items:center; gap:10px; font-size:13px; color:#111827; cursor:pointer;"
                    x-show="scope === 'full'"
                >
                    <input type="checkbox" wire:model="exportSections.rehabilitation" style="accent-color:#185fa5;">
                    <span>Previous rehabilitation</span>
                </label>

                <label style="display:flex; align-items:center; gap:10px; font-size:13px; color:#111827; cursor:pointer;">
                    <input type="checkbox" wire:model="exportSections.cases" style="accent-color:#185fa5;">
                    <span>Cases &amp; sessions</span>
                </label>

                <label style="display:flex; align-items:center; gap:10px; font-size:13px; color:#111827; cursor:pointer;">
                    <input type="checkbox" wire:model="exportSections.notes" style="accent-color:#185fa5;">
                    <span>Clinical notes</span>
                </label>
            </div>

            {{-- Footer --}}
            <div style="display:flex; gap:10px; justify-content:flex-end; flex-wrap:wrap;">
                <button
                    type="button"
                    wire:click="closeExportModal"
                    style="padding:8px 18px; font-size:13px; font-weight:500;
                           border:1px solid #e5e7eb; border-radius:8px;
                           background:#ffffff; color:#374151; cursor:pointer;"
                >
                    Cancel
                </button>

                <button
                    type="button"
                    wire:click="{{ $exportAction }}"
                    wire:loading.attr="disabled"
                    wire:target="{{ $exportAction }}"
                    style="padding:8px 18px; font-size:13px; font-weight:500;
                           border:none; border-radius:8px;
                           background:#185fa5; color:#ffffff; cursor:pointer;
                           display:inline-flex; align-items:center; gap:6px;"
                >
                    <span wire:loading.remove wire:target="{{ $exportAction }}">
                        <i class="ti ti-download" style="font-size:13px" aria-hidden="true"></i>
                        Download PDF
                    </span>
                    <span wire:loading wire:target="{{ $exportAction }}">
                        Generating PDF…
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>
