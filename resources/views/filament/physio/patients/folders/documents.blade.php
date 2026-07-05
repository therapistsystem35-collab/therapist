@php
    $docFileIcon = static function (?string $type, ?string $name = null): array {
        $ext = strtolower((string) ($type ?: pathinfo((string) $name, PATHINFO_EXTENSION)));
        if ($ext === 'pdf') {
            return ['ti-file-type-pdf', '#dc2626'];
        }
        if (in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            return ['ti-photo', '#2563eb'];
        }

        return ['ti-file', '#9ca3af'];
    };
@endphp
<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@@tabler/icons-webfont@@3.26.0/dist/tabler-icons.min.css">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientDocuments.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientDocuments.css')) }}">

<div class="doc-page p-4! md:px-8! md:py-4!"
     x-data="{
         showUpload: @entangle('showUploadForm').live,
         uploadSubmitting: false,
         filePreparing: false,
         saveSubmitting: false,
         runWire(flag, callback) { return window.tlRunWire(this, flag, callback); },
     }"
     x-on:livewire-upload-start="filePreparing = true"
     x-on:livewire-upload-finish="filePreparing = false"
     x-on:livewire-upload-error="filePreparing = false">
  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

  <p class="doc-title">Documents</p>

  <div class="doc-card">
    <div class="doc-card-head">
      <p class="doc-section-label">Patient Documents</p>
      @if (! $editingDocumentId)
        <button type="button"
                wire:click="openUploadForm"
                x-show="!showUpload"
                x-cloak
                class="doc-btn-primary w-full! md:w-auto! min-h-[44px] md:min-h-0">
          + Upload Document
        </button>
      @endif
    </div>

    <div x-show="showUpload" x-cloak class="doc-upload-panel">
        <p class="doc-upload-title">Upload New Document</p>
        <div class="doc-upload-grid">
          <div>
            <x-loading.upload-progress>
              <label class="doc-field-label">
                File <span class="doc-field-required">*</span>
              </label>
              <input type="file" class="doc-inp" wire:model="uploadFile" accept=".pdf,.jpg,.jpeg,.png,.webp">
              @error('uploadFile')<p class="doc-field-error">{{ $message }}</p>@enderror
              <p class="doc-field-hint">PDF, JPG, PNG, WEBP — max 25MB</p>
            </x-loading.upload-progress>
          </div>
          <div>
            <label class="doc-field-label">Category</label>
            <select wire:model="uploadCategory" class="doc-select">
              <option value="">— Select category —</option>
              @foreach ($this->documentCategories() as $category)
                <option value="{{ $category }}">{{ $category }}</option>
              @endforeach
            </select>
            @error('uploadCategory')<p class="doc-field-error">{{ $message }}</p>@enderror
          </div>
        </div>
        <div class="doc-upload-actions">
          <button type="button"
                  class="pcd-btn pcd-btn--secondary w-full! md:w-auto! min-h-[44px] md:min-h-0"
                  wire:click="cancelUpload"
                  x-on:click="uploadSubmitting = false; filePreparing = false; showUpload = false">
            Cancel
          </button>
          <button type="button"
                  class="pcd-btn pcd-btn--primary-sm w-full! md:w-auto! min-h-[44px] md:min-h-0"
                  x-bind:disabled="uploadSubmitting || filePreparing"
                  x-on:click="runWire('uploadSubmitting', () => $wire.uploadDocument())">
            <span class="tl-loading-busy-label" x-show="!uploadSubmitting && !filePreparing">Upload</span>
            <span class="tl-loading-busy-label" x-show="filePreparing && !uploadSubmitting" x-cloak>Preparing…</span>
            <span class="tl-loading-busy-label" x-show="uploadSubmitting" x-cloak>Uploading…</span>
          </button>
        </div>
    </div>

    @if ($documents->count() > 0)
      <div class="doc-table-wrap hidden md:block">
        <table class="doc-table">
          <thead>
            <tr>
              <th class="doc-table__file">File name</th>
              <th>Category</th>
              <th>Type</th>
              <th class="hidden xl:table-cell">Size</th>
              <th>Date</th>
              <th class="doc-table__actions"></th>
            </tr>
          </thead>
          <tbody>
            @foreach ($documents as $document)
              @if ($deletingDocumentId === $document->id)
                <tr class="doc-row--delete">
                  <td colspan="5" class="doc-delete-msg">
                    Delete <strong>{{ $document->file_name }}</strong>? This cannot be undone.
                  </td>
                  <td style="padding:12px 24px;">
                    <div class="pcd-row-actions">
                      <button type="button"
                              class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                              wire:click="deleteDocument({{ $document->id }})">
                        Delete
                      </button>
                      <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDelete">Cancel</button>
                    </div>
                  </td>
                </tr>
              @elseif ($editingDocumentId === $document->id)
                <tr class="doc-row--edit">
                  <td class="doc-table__file">
                    <div class="doc-edit-name">
                      <input type="text"
                             class="doc-inp"
                             wire:model="editFileName"
                             maxlength="{{ $this->fileNameMaxLength() }}"
                             autofocus
                             style="width:180px;">
                      <span class="doc-edit-ext">{{ $editFileExtension }}</span>
                    </div>
                    @error('editFileName')<p class="doc-field-error">{{ $message }}</p>@enderror
                  </td>
                  <td>
                    <select wire:model="editCategory" class="doc-select" style="width:140px;">
                      <option value="">— No category —</option>
                      @foreach ($this->documentCategories() as $category)
                        <option value="{{ $category }}">{{ $category }}</option>
                      @endforeach
                    </select>
                    @error('editCategory')<p class="doc-field-error">{{ $message }}</p>@enderror
                  </td>
                  <td style="text-transform:uppercase;">{{ $document->file_type ?? '—' }}</td>
                  <td class="hidden xl:table-cell">{{ $document->displayFileSize() }}</td>
                  <td style="color:#6b7280;">{{ $document->created_at->format('M d, Y') }}</td>
                  <td style="padding:14px 24px;">
                    <div class="pcd-row-actions">
                      <button type="button"
                              class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                              x-bind:disabled="saveSubmitting"
                              x-on:click="runWire('saveSubmitting', () => $wire.saveDocumentEdit())">
                        <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                      </button>
                      <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEditDocument">Cancel</button>
                    </div>
                  </td>
                </tr>
              @else
                <tr>
                  <td class="doc-table__file">
                    @php [$docIcon, $docIconColor] = $docFileIcon($document->file_type, $document->file_name); @endphp
                    <div class="doc-file-cell">
                      <i class="ti {{ $docIcon }}" style="font-size:20px; color:{{ $docIconColor }}; flex-shrink:0;" aria-hidden="true"></i>
                      <p class="doc-file-name"
                         @if ($this->isFileNameTruncated($document->file_name)) title="{{ $document->file_name }}" @endif>
                        {{ $this->formatFileNamePreview($document->file_name) }}
                      </p>
                    </div>
                  </td>
                  <td>
                    @if ($document->category)
                      <span class="doc-category-badge"
                            @if ($this->isCategoryTruncated($document->category)) title="{{ $document->category }}" @endif>
                        {{ $this->formatCategoryPreview($document->category) }}
                      </span>
                    @else
                      <span style="color:#d1d5db;">—</span>
                    @endif
                  </td>
                  <td style="text-transform:uppercase;">{{ $document->file_type ?? '—' }}</td>
                  <td class="hidden xl:table-cell">{{ $document->displayFileSize() }}</td>
                  <td style="color:#6b7280;">{{ $document->created_at->format('M d, Y') }}</td>
                  <td style="padding:14px 24px;">
                    <div class="pcd-row-actions">
                      <button type="button"
                              class="pcd-icon-btn pcd-icon-btn--download"
                              wire:click="downloadDocument({{ $document->id }})"
                              aria-label="Download {{ $document->file_name }}"
                              title="Download">
                        <x-physio.icon name="download" class="pcd-icon" aria-hidden="true" />
                      </button>
                      <button type="button"
                              class="pcd-icon-btn pcd-icon-btn--edit"
                              wire:click="startEditDocument({{ $document->id }})"
                              aria-label="Edit {{ $document->file_name }}"
                              title="Edit">
                        <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                      </button>
                      <button type="button"
                              class="pcd-icon-btn pcd-icon-btn--danger"
                              wire:click="confirmDelete({{ $document->id }})"
                              aria-label="Delete {{ $document->file_name }}"
                              title="Delete">
                        <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                      </button>
                    </div>
                  </td>
                </tr>
              @endif
            @endforeach
          </tbody>
        </table>
      </div>

      <div class="block md:hidden divide-y divide-gray-100">
        @foreach ($documents as $document)
          @if ($deletingDocumentId === $document->id)
            <div class="doc-mobile-card doc-mobile-card--delete">
              <p class="text-sm text-red-600">Delete <strong>{{ $document->file_name }}</strong>? This cannot be undone.</p>
              <div class="flex gap-2">
                <button type="button" wire:click="deleteDocument({{ $document->id }})" class="pcd-btn pcd-btn--danger-solid pcd-btn--compact flex-1 min-h-[44px]">Delete</button>
                <button type="button" wire:click="cancelDelete" class="pcd-btn pcd-btn--ghost pcd-btn--compact flex-1 min-h-[44px]">Cancel</button>
              </div>
            </div>
          @elseif ($editingDocumentId === $document->id)
            <div class="doc-mobile-card doc-mobile-card--edit">
              <div class="flex items-center gap-1">
                <input type="text" wire:model="editFileName" maxlength="{{ $this->fileNameMaxLength() }}" autofocus class="doc-inp flex-1 min-w-0">
                <span class="doc-edit-ext">{{ $editFileExtension }}</span>
              </div>
              @error('editFileName')<p class="doc-field-error">{{ $message }}</p>@enderror
              <select wire:model="editCategory" class="doc-select">
                <option value="">— No category —</option>
                @foreach ($this->documentCategories() as $category)
                  <option value="{{ $category }}">{{ $category }}</option>
                @endforeach
              </select>
              @error('editCategory')<p class="doc-field-error">{{ $message }}</p>@enderror
              <div class="flex gap-2">
                <button type="button"
                        class="pcd-btn pcd-btn--primary-sm pcd-btn--compact flex-1 min-h-[44px]"
                        x-bind:disabled="saveSubmitting"
                        x-on:click="runWire('saveSubmitting', () => $wire.saveDocumentEdit())">
                  <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                </button>
                <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact flex-1 min-h-[44px]" wire:click="cancelEditDocument">Cancel</button>
              </div>
            </div>
          @else
            <div class="doc-mobile-card">
              <div class="flex items-center gap-2">
                @php [$docIcon, $docIconColor] = $docFileIcon($document->file_type, $document->file_name); @endphp
                <i class="ti {{ $docIcon }}" style="font-size:20px; color:{{ $docIconColor }};" aria-hidden="true"></i>
                <p class="flex-1 min-w-0 text-sm font-medium text-gray-900 truncate doc-file-name"
                   @if ($this->isFileNameTruncated($document->file_name)) title="{{ $document->file_name }}" @endif>
                  {{ $this->formatFileNamePreview($document->file_name) }}
                </p>
              </div>
              <div class="flex items-center gap-2 flex-wrap">
                @if ($document->category)
                  <span class="doc-category-badge"
                        @if ($this->isCategoryTruncated($document->category)) title="{{ $document->category }}" @endif>
                    {{ $this->formatCategoryPreview($document->category) }}
                  </span>
                @endif
                @if ($document->file_type)
                  <span class="text-xs text-gray-500 uppercase">{{ $document->file_type }}</span>
                @endif
                <span class="text-xs text-gray-500 ml-auto">{{ $document->created_at->format('M d, Y') }}</span>
              </div>
              <div class="flex gap-2 justify-end">
                <button type="button"
                        class="pcd-icon-btn pcd-icon-btn--download min-h-[44px]! min-w-[44px]!"
                        wire:click="downloadDocument({{ $document->id }})"
                        aria-label="Download {{ $document->file_name }}"
                        title="Download">
                  <x-physio.icon name="download" class="pcd-icon" aria-hidden="true" />
                </button>
                <button type="button"
                        class="pcd-icon-btn pcd-icon-btn--edit min-h-[44px]! min-w-[44px]!"
                        wire:click="startEditDocument({{ $document->id }})"
                        aria-label="Edit {{ $document->file_name }}"
                        title="Edit">
                  <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                </button>
                <button type="button"
                        class="pcd-icon-btn pcd-icon-btn--danger min-h-[44px]! min-w-[44px]!"
                        wire:click="confirmDelete({{ $document->id }})"
                        aria-label="Delete {{ $document->file_name }}"
                        title="Delete">
                  <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                </button>
              </div>
            </div>
          @endif
        @endforeach
      </div>
    @else
      @if (! $showUploadForm)
        <div class="doc-empty">
          <i class="ti ti-files doc-empty__icon" aria-hidden="true"></i>
          <p class="doc-empty__title">No documents uploaded yet.</p>
          <p class="doc-empty__desc">Upload X-rays, referral letters, scan results, or any relevant files.</p>
        </div>
      @endif
    @endif
  </div>
</div>
</x-filament::page>
