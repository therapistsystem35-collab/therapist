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
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:20px;">

                    {{-- Full record card --}}
                    <button
                        type="button"
                        x-on:click="setScope('full')"
                        :style="scope === 'full'
                            ? 'border-color:#185fa5; background:linear-gradient(135deg,#eaf2fb 0%,#f0f7ff 100%); box-shadow:0 0 0 3px rgba(24,95,165,.12), 0 2px 8px rgba(24,95,165,.10);'
                            : 'border-color:#e5e7eb; background:#fafafa; box-shadow:none;'"
                        style="position:relative; display:flex; flex-direction:column; align-items:flex-start;
                               gap:6px; padding:14px 14px 12px;
                               border:2px solid; border-radius:12px; cursor:pointer;
                               text-align:left; transition:all .2s ease;"
                    >
                        {{-- Icon badge --}}
                        <span
                            :style="scope === 'full'
                                ? 'background:#185fa5; color:#fff;'
                                : 'background:#e5e7eb; color:#6b7280;'"
                            style="display:inline-flex; align-items:center; justify-content:center;
                                   width:30px; height:30px; border-radius:8px; transition:all .2s ease;"
                        >
                            <i class="ti ti-file-text" style="font-size:15px;" aria-hidden="true"></i>
                        </span>

                        <span
                            :style="scope === 'full' ? 'color:#185fa5;' : 'color:#374151;'"
                            style="font-size:13px; font-weight:600; line-height:1.2; transition:color .2s ease;"
                        >Full record</span>

                        <span style="font-size:10.5px; color:#9ca3af; font-weight:400; line-height:1.35;">
                            All sections &amp; history
                        </span>

                        {{-- Active check mark --}}
                        <span
                            x-show="scope === 'full'"
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 scale-75"
                            x-transition:enter-end="opacity-100 scale-100"
                            style="position:absolute; top:10px; right:10px;
                                   width:18px; height:18px; border-radius:50%;
                                   background:#185fa5; display:flex; align-items:center; justify-content:center;"
                        >
                            <i class="ti ti-check" style="font-size:11px; color:#fff;" aria-hidden="true"></i>
                        </span>
                    </button>

                    {{-- Cases only card --}}
                    <button
                        type="button"
                        x-on:click="setScope('case')"
                        :style="scope === 'case'
                            ? 'border-color:#185fa5; background:linear-gradient(135deg,#eaf2fb 0%,#f0f7ff 100%); box-shadow:0 0 0 3px rgba(24,95,165,.12), 0 2px 8px rgba(24,95,165,.10);'
                            : 'border-color:#e5e7eb; background:#fafafa; box-shadow:none;'"
                        style="position:relative; display:flex; flex-direction:column; align-items:flex-start;
                               gap:6px; padding:14px 14px 12px;
                               border:2px solid; border-radius:12px; cursor:pointer;
                               text-align:left; transition:all .2s ease;"
                    >
                        {{-- Icon badge --}}
                        <span
                            :style="scope === 'case'
                                ? 'background:#185fa5; color:#fff;'
                                : 'background:#e5e7eb; color:#6b7280;'"
                            style="display:inline-flex; align-items:center; justify-content:center;
                                   width:30px; height:30px; border-radius:8px; transition:all .2s ease;"
                        >
                            <i class="ti ti-folders" style="font-size:15px;" aria-hidden="true"></i>
                        </span>

                        <span
                            :style="scope === 'case' ? 'color:#185fa5;' : 'color:#374151;'"
                            style="font-size:13px; font-weight:600; line-height:1.2; transition:color .2s ease;"
                        >Cases only</span>

                        <span style="font-size:10.5px; color:#9ca3af; font-weight:400; line-height:1.35;">
                            Sessions &amp; notes
                        </span>

                        {{-- Active check mark --}}
                        <span
                            x-show="scope === 'case'"
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 scale-75"
                            x-transition:enter-end="opacity-100 scale-100"
                            style="position:absolute; top:10px; right:10px;
                                   width:18px; height:18px; border-radius:50%;
                                   background:#185fa5; display:flex; align-items:center; justify-content:center;"
                        >
                            <i class="ti ti-check" style="font-size:11px; color:#fff;" aria-hidden="true"></i>
                        </span>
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
