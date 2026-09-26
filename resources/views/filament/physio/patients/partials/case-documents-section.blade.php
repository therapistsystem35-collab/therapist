@php
    $isCaseClosed = ($case->status ?? null) === 'closed';
    $deletingDocumentId = $this->deletingDocumentId;
@endphp

<div class="pcd-card pcd-card--table pcd-documents-card" aria-labelledby="pcd-documents-heading">
    <div class="pcd-section__body-pad">
        <div x-show="$wire.showDocumentUpload"
             x-cloak
             class="pcd-documents-upload">
            <div class="pcd-documents-upload__grid">
                <div>
                    <x-loading.upload-progress>
                        <label class="pcd-label">
                            File <span class="pcd-req">*</span>
                        </label>

                        <input type="file"
                               wire:model="caseUploadFile"
                               accept=".pdf,.jpg,.jpeg,.png,.webp"
                               class="pcd-input pcd-input--file">

                        @error('caseUploadFile')
                            <p class="pcd-field-error">{{ $message }}</p>
                        @enderror

                        <p class="pcd-field-hint">PDF, JPG, PNG — max 20MB</p>
                    </x-loading.upload-progress>
                </div>
                <div>
                    <label class="pcd-label">Category</label>
                    <select wire:model="caseUploadCategory" class="pcd-input">
                        <option value="">— Select —</option>
                        <option value="X-ray">X-ray</option>
                        <option value="MRI / CT scan">MRI / CT scan</option>
                        <option value="Lab result">Lab result</option>
                        <option value="Referral letter">Referral letter</option>
                        <option value="Insurance document">Insurance document</option>
                        <option value="Consent form">Consent form</option>
                        <option value="Progress report">Progress report</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
            </div>
            <div class="pcd-documents-upload__actions">
                <button type="button" wire:click="cancelDocumentUpload" class="pcd-btn pcd-btn--ghost">
                    Cancel
                </button>
                <button type="button"
                        wire:click="uploadCaseDocument"
                        wire:loading.attr="disabled"
                        wire:target="uploadCaseDocument"
                        class="pcd-btn pcd-btn--primary-sm">
                    <x-loading.busy-button wire-target="uploadCaseDocument" idle-label="Upload" busy-label="Uploading…" />
                </button>
            </div>
        </div>

        @if ($case->documents->count() > 0)
            <table class="pcd-table pcd-table--docs hidden md:table">
                <thead>
                    <tr>
                        <th class="pcd-table__th pcd-table__th--file">File</th>
                        <th class="pcd-table__th pcd-table__th--category">Category</th>
                        <th class="pcd-table__th pcd-table__th--type">Type</th>
                        <th class="pcd-table__th pcd-table__th--size">Size</th>
                        <th class="pcd-table__th pcd-table__th--date">Date</th>
                        <th class="pcd-table__th pcd-table__th--action">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($case->documents as $document)
                        @if ($deletingDocumentId === $document->id)
                            <tr class="pcd-table__row pcd-table__row--danger">
                                <td colspan="5" class="pcd-table__td">
                                    <p class="pcd-docs-delete-prompt">
                                        Delete <strong>{{ $document->file_name ?? 'Document' }}</strong>?
                                    </p>
                                </td>
                                <td class="pcd-table__td pcd-table__td--right">
                                    <div class="pcd-row-actions">
                                        <button type="button"
                                                wire:click="deleteCaseDocument"
                                                wire:loading.attr="disabled"
                                                wire:target="deleteCaseDocument"
                                                class="pcd-btn pcd-btn--danger-solid pcd-btn--compact">
                                            <x-loading.busy-button wire-target="deleteCaseDocument" idle-label="Delete" busy-label="Deleting…" />
                                        </button>
                                        <button type="button" wire:click="cancelDeleteDocument" class="pcd-btn pcd-btn--ghost pcd-btn--compact">
                                            Cancel
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @else
                            @php
                                $documentFileName = (string) ($document->file_name ?? 'Document');
                                $documentFileType = strtoupper((string) ($document->file_type ?: pathinfo($documentFileName, PATHINFO_EXTENSION) ?: '—'));
                                $documentCategory = $document->category;
                            @endphp
                            <tr class="pcd-table__row">
                                <td class="pcd-table__td pcd-table__td--truncate">
                                    <span class="pcd-table__truncate pcd-table__truncate--file"
                                          @if ($this->isFileNameTruncated($documentFileName)) title="{{ $documentFileName }}" @endif>
                                        {{ $this->formatFileNamePreview($documentFileName) }}
                                    </span>
                                </td>
                                <td class="pcd-table__td pcd-table__td--truncate">
                                    <span class="pcd-table__truncate"
                                          @if ($this->isCategoryTruncated($documentCategory)) title="{{ $documentCategory ?? '—' }}" @endif>
                                        {{ filled($documentCategory) ? $this->formatCategoryPreview($documentCategory) : '—' }}
                                    </span>
                                </td>
                                <td class="pcd-table__td pcd-table__td--type">
                                    {{ $documentFileType }}
                                </td>
                                <td class="pcd-table__td pcd-table__td--size">
                                    {{ $document->displayFileSize() }}
                                </td>
                                <td class="pcd-table__td pcd-table__td--nowrap">
                                    {{ $document->created_at->format('M d, Y') }}
                                </td>
                                <td class="pcd-table__td pcd-table__td--right">
                                    <div class="pcd-row-actions">
                                        <button type="button"
                                                wire:click="downloadCaseDocument('{{ \App\Core\Support\EncryptedId::encode($document->id) }}')"
                                                class="pcd-icon-btn pcd-icon-btn--download"
                                                aria-label="Download {{ $document->file_name ?? 'document' }}"
                                                title="Download">
                                            <x-physio.icon name="download" class="pcd-icon" aria-hidden="true" />
                                        </button>
                                        @unless ($isCaseClosed)
                                            <button type="button"
                                                    wire:click="confirmDeleteDocument({{ $document->id }})"
                                                    class="pcd-icon-btn pcd-icon-btn--danger"
                                                    aria-label="Delete {{ $document->file_name ?? 'document' }}"
                                                    title="Delete">
                                                <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                                            </button>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>

            <div class="block md:hidden pcd-documents-mobile">
                @foreach ($case->documents as $document)
                    @if ($deletingDocumentId === $document->id)
                        <div class="pcd-documents-mobile__item pcd-documents-mobile__item--danger">
                            <p class="pcd-docs-delete-prompt">Delete <strong>{{ $document->file_name ?? 'Document' }}</strong>?</p>
                            <div class="pcd-row-actions pcd-row-actions--stretch">
                                <button type="button"
                                        wire:click="deleteCaseDocument"
                                        wire:loading.attr="disabled"
                                        wire:target="deleteCaseDocument"
                                        class="pcd-btn pcd-btn--danger-solid pcd-btn--compact flex-1! min-h-[44px]!">
                                    <x-loading.busy-button wire-target="deleteCaseDocument" idle-label="Delete" busy-label="Deleting…" />
                                </button>
                                <button type="button" wire:click="cancelDeleteDocument" class="pcd-btn pcd-btn--ghost pcd-btn--compact flex-1! min-h-[44px]!">
                                    Cancel
                                </button>
                            </div>
                        </div>
                    @else
                        <div class="pcd-documents-mobile__item">
                            <div class="pcd-documents-mobile__main">
                                <x-physio.icon name="document" class="pcd-icon pcd-icon--md pcd-documents-mobile__icon" aria-hidden="true" />
                                <div class="pcd-documents-mobile__copy min-w-0">
                                    <p class="pcd-documents-mobile__name"
                                       @if ($this->isFileNameTruncated($document->file_name)) title="{{ $document->file_name ?? 'Document' }}" @endif>
                                        {{ $this->formatFileNamePreview($document->file_name) }}
                                    </p>
                                    <div class="pcd-documents-mobile__meta">
                                        @if ($document->category)
                                            <span class="pcd-documents-mobile__category"
                                                  @if ($this->isCategoryTruncated($document->category)) title="{{ $document->category }}" @endif>
                                                {{ $this->formatCategoryPreview($document->category) }}
                                            </span>
                                        @endif
                                        <span class="pcd-documents-mobile__type">{{ strtoupper((string) ($document->file_type ?: pathinfo((string) ($document->file_name ?? ''), PATHINFO_EXTENSION) ?: '—')) }}</span>
                                        <span class="pcd-documents-mobile__size">{{ $document->displayFileSize() }}</span>
                                        <span class="pcd-documents-mobile__date">{{ $document->created_at->format('M d, Y') }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="pcd-row-actions">
                                <button type="button"
                                        wire:click="downloadCaseDocument('{{ \App\Core\Support\EncryptedId::encode($document->id) }}')"
                                        class="pcd-icon-btn pcd-icon-btn--download min-h-[44px]! min-w-[44px]!"
                                        aria-label="Download {{ $document->file_name ?? 'document' }}"
                                        title="Download">
                                    <x-physio.icon name="download" class="pcd-icon" aria-hidden="true" />
                                </button>
                                @unless ($isCaseClosed)
                                    <button type="button"
                                            wire:click="confirmDeleteDocument({{ $document->id }})"
                                            class="pcd-icon-btn pcd-icon-btn--danger min-h-[44px]! min-w-[44px]!"
                                            aria-label="Delete {{ $document->file_name ?? 'document' }}"
                                            title="Delete">
                                        <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                                    </button>
                                @endunless
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
        @else
            <x-ui.empty-state
                x-show="! $wire.showDocumentUpload"
                x-cloak
                title="No documents yet"
                description="Upload X-rays, referrals, or other case files."
                icon="paper-clip"
            />
        @endif
    </div>
</div>
