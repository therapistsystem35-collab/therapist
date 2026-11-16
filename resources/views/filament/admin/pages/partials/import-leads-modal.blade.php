{{--
    Import the weekly lead workbook. Step 1 uploads and previews the file, step 2 confirms. The import
    re-reads the uploaded file on the server; the preview below is for display only.
--}}
@php
    $importMaxKb = max(1, (int) config('therapist_leads.import.max_file_kb', 5120));
    $importSheet = (string) config('therapist_leads.import.sheet', 'New leads');
    $previewGroups = [
        'new' => ['title' => 'New', 'hint' => 'Will be added as Not contacted.', 'reason' => false],
        'duplicates' => ['title' => 'Duplicates', 'hint' => 'Skipped. Empty fields on the existing lead are filled in.', 'reason' => true],
        'already_therapist' => ['title' => 'Already a therapist', 'hint' => 'Skipped. This phone or email belongs to a therapist account.', 'reason' => false],
        'invalid' => ['title' => 'Invalid', 'hint' => 'Skipped. Fix the row in the file and import it again.', 'reason' => true],
    ];
    $previewCountKeys = ['new' => 'new', 'duplicates' => 'duplicate', 'already_therapist' => 'already_therapist', 'invalid' => 'invalid'];
@endphp

<x-form-modal
    title="Import leads"
    subtitle="Upload an .xlsx lead file. The {{ $importSheet }} sheet is read if present, otherwise the sheet with lead columns."
    alpine-show="importModalOpen"
    wire-reset-method="resetImport"
    alpine-close-method="closeImportModal"
    dialog-id="import-leads-modal"
    modal-class="leads-page__import-modal"
>
    <div class="tm-form-body">
        <section class="tm-section leads-page__import">
        <div class="leads-page__import-status" aria-live="polite" role="status">
            @if ($importResult !== null)
                <section class="leads-page__import-result" aria-labelledby="leads-import-result-title">
                    <h3 id="leads-import-result-title" class="tm-section__title">Import finished</h3>
                    <p class="leads-page__import-file">{{ $importResult['file'] }} (batch {{ $importResult['batch'] }})</p>
                    <dl class="leads-page__import-counts">
                        <div><dt>Created</dt><dd>{{ number_format((int) $importResult['created']) }}</dd></div>
                        <div><dt>Existing leads filled in</dt><dd>{{ number_format((int) $importResult['filled']) }}</dd></div>
                        <div><dt>Skipped duplicates</dt><dd>{{ number_format((int) $importResult['skipped_duplicates']) }}</dd></div>
                        <div><dt>Skipped, already a therapist</dt><dd>{{ number_format((int) $importResult['skipped_already_therapist']) }}</dd></div>
                        <div><dt>Invalid rows</dt><dd>{{ number_format((int) $importResult['invalid']) }}</dd></div>
                    </dl>
                </section>
            @elseif ($importError !== null)
                <p class="leads-page__import-error" role="alert">{{ $importError }}</p>
            @endif
        </div>

        @if ($importResult === null && $importPreview === null)
            <div class="tm-field tm-field--full">
                <label for="leads-import-file" class="tm-label">
                    Lead file
                    <span class="tm-hint">.xlsx, up to {{ number_format($importMaxKb) }} KB</span>
                </label>
                <input
                    id="leads-import-file"
                    type="file"
                    class="tm-input leads-page__file-input @error('importFile') is-invalid @enderror"
                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    wire:model="importFile"
                    @error('importFile') aria-invalid="true" aria-describedby="leads-import-file-error" @enderror
                >
                @error('importFile')
                    <span id="leads-import-file-error" class="tm-error">{{ $message }}</span>
                @enderror
                <p class="leads-page__import-progress" wire:loading wire:target="importFile,previewImport">Reading the file…</p>
            </div>
        @endif

        @if ($importPreview !== null)
            <section class="leads-page__import-preview" aria-labelledby="leads-import-preview-title">
                <h3 id="leads-import-preview-title" class="tm-section__title">Preview</h3>
                <p class="leads-page__import-file">
                    {{ $importPreview['file'] }}:
                    {{ number_format((int) $importPreview['counts']['total']) }} {{ \Illuminate\Support\Str::plural('row', (int) $importPreview['counts']['total']) }} read. Batch {{ $importPreview['batch'] }}.
                </p>

                <dl class="leads-page__import-counts">
                    @foreach ($previewGroups as $groupKey => $group)
                        <div class="leads-page__import-count leads-page__import-count--{{ $groupKey }}">
                            <dt>{{ $group['title'] }}</dt>
                            <dd>{{ number_format((int) $importPreview['counts'][$previewCountKeys[$groupKey]]) }}</dd>
                        </div>
                    @endforeach
                </dl>

                @foreach ($previewGroups as $groupKey => $group)
                    @php
                        $groupRows = $importPreview[$groupKey];
                        $groupTotal = (int) $importPreview['counts'][$previewCountKeys[$groupKey]];
                    @endphp
                    @if ($groupTotal > 0)
                        <details class="leads-page__import-group" @if ($groupKey === 'invalid' || $groupKey === 'new') open @endif>
                            <summary>
                                {{ $group['title'] }} ({{ number_format($groupTotal) }})
                                <span class="leads-page__import-hint">{{ $group['hint'] }}</span>
                            </summary>
                            <ul class="leads-page__import-rows">
                                @foreach ($groupRows as $previewRow)
                                    <li>
                                        <span class="leads-page__import-row-number">Row {{ $previewRow['row'] }}</span>
                                        <span class="leads-page__import-row-name">{{ $previewRow['name'] !== '' ? $previewRow['name'] : 'No name' }}</span>
                                        @if ($previewRow['contact'] !== '')
                                            <span class="leads-page__import-row-contact">{{ $previewRow['contact'] }}</span>
                                        @endif
                                        @if ($group['reason'] && ($previewRow['reason'] ?? '') !== '')
                                            <span class="leads-page__import-row-reason">{{ $previewRow['reason'] }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            @if ($groupTotal > count($groupRows))
                                <p class="leads-page__import-more">Showing the first {{ number_format(count($groupRows)) }} of {{ number_format($groupTotal) }}.</p>
                            @endif
                        </details>
                    @endif
                @endforeach

                @if ((int) $importPreview['warning_count'] > 0)
                    <details class="leads-page__import-group leads-page__import-group--warnings" open>
                        <summary>
                            Imported with a field left out ({{ number_format((int) $importPreview['warning_count']) }})
                            <span class="leads-page__import-hint">These rows are added. Check the note below for what was changed or left out.</span>
                        </summary>
                        <ul class="leads-page__import-rows">
                            @foreach ($importPreview['warnings'] as $warningRow)
                                <li>
                                    <span class="leads-page__import-row-number">Row {{ $warningRow['row'] }}</span>
                                    <span class="leads-page__import-row-name">{{ $warningRow['name'] !== '' ? $warningRow['name'] : 'No name' }}</span>
                                    @foreach ($warningRow['warnings'] as $warning)
                                        <span class="leads-page__import-row-reason">{{ $warning }}</span>
                                    @endforeach
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @endif
        </section>
    </div>

    <div class="tm-footer">
        @if ($importResult !== null)
            <button type="button" class="tm-btn tm-btn--primary" x-on:click="closeImportModal()">Done</button>
        @else
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="closeImportModal()"
                wire:loading.attr="disabled"
                wire:target="confirmImport"
            >
                Cancel
            </button>
            @if ($importPreview !== null)
                <button
                    type="button"
                    class="tm-btn tm-btn--secondary"
                    wire:click="resetImport"
                    wire:loading.attr="disabled"
                    wire:target="confirmImport"
                >
                    Choose another file
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    wire:click="confirmImport"
                    wire:loading.attr="disabled"
                    wire:target="confirmImport"
                    @disabled((int) $importPreview['counts']['new'] === 0 && (int) $importPreview['counts']['duplicate'] === 0)
                >
                    <span wire:loading.remove wire:target="confirmImport">Import {{ number_format((int) $importPreview['counts']['new']) }} new {{ \Illuminate\Support\Str::plural('lead', (int) $importPreview['counts']['new']) }}</span>
                    <span wire:loading wire:target="confirmImport">Importing…</span>
                </button>
            @endif
        @endif
    </div>
</x-form-modal>
