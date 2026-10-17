<x-filament::page>
@include('filament.physio.partials.modal-draft-js')
@include('filament.physio.patients._responsive-utils')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientMedicalHistory.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientMedicalHistory.css')) }}">
@endpush

@php
    $mhDraftPatientKey = \App\Core\Support\EncryptedId::encode((int) $this->patient->id);
@endphp

<div class="mh-page"
     x-data="{
         activeTab: @entangle('selectedTab'),
         activeSection: @entangle('activeSection').live,
         sectionLoading: null,
         saveSubmitting: false,
         updateSubmitting: false,
         deleteSubmitting: false,
         uploadSubmitting: false,
         filePreparing: false,
         showUpload: @entangle('showUploadForm').live,
         init() {
             Object.assign(this, window.theralinkModalDraftMixin({
                 prefix: 'mhUpload',
                 key: @js('mh-doc-upload:'.$mhDraftPatientKey),
                 fields: ['uploadCategory'],
                 alpineShow: 'showUpload',
                 wireResetMethod: 'cancelUpload',
                 isSubmitting: (c) => c.uploadSubmitting || c.filePreparing,
             }));
             const registerMhDraftListeners = () => {
                 Livewire.on('mh-upload-saved', () => this.mhUploadDraftHandleSaved($wire));
             };
             if (typeof Livewire !== 'undefined') {
                 registerMhDraftListeners();
             } else {
                 document.addEventListener('livewire:init', registerMhDraftListeners, { once: true });
             }
         },
         async openMhUpload() {
             const hasDraft = this.mhUploadDraftHasStored($wire);
             await $wire.openUploadForm();
             if (hasDraft) {
                 await this.$nextTick();
                 this.mhUploadDraftRestore($wire);
             }
         },
         cancelMhUpload() {
             this.mhUploadDraftClear($wire);
             this.uploadSubmitting = false;
             this.filePreparing = false;
             $wire.cancelUpload();
         },
         async goToTab(tab) {
             if (this.activeTab === tab) return;
             if (Alpine.store('unsavedChanges')?.isDirty()) {
                 Alpine.store('unsavedChanges').requestAction(() => this.goToTab(tab));
                 return;
             }
             this.activeTab = tab;
             await $wire.cancelAddForTabSwitch(tab);
             const needsSectionLoad = tab === 'rehab' || tab === 'surgical' || tab === 'medications' || tab === 'documents';
             if (needsSectionLoad) {
                 this.sectionLoading = tab;
             }
             await $wire.ensureTabMounted(tab);
             if (tab === 'documents') {
                 await $wire.loadSection('documents');
             }
             if (this.activeTab === tab) {
                 this.sectionLoading = null;
             }
         },
         runWire(flag, callback) { return window.tlRunWire(this, flag, callback); },
     }"
     x-on:livewire-upload-start="filePreparing = true"
     x-on:livewire-upload-finish="filePreparing = false"
     x-on:livewire-upload-error="filePreparing = false"
     x-on:input.debounce.400ms="showUpload && mhUploadDraftQueueSave($wire)"
     x-on:change="showUpload && mhUploadDraftQueueSave($wire)">

  <x-modal-draft-restored prefix="mhUpload" />

  @php
      $mhQuickAddBlocked = $editingDocumentId
          || $showUploadForm
          || $editingSleepPattern;
  @endphp

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />
    @include('filament.physio.patients.partials.mobile-record-nav')

  <p class="mh-title">Health Profile</p>

  <nav class="mh-tabs" role="tablist" aria-label="Medical history sections" wire:ignore>
    <button type="button" role="tab"
            @class(['mh-tab', 'mh-tab--active' => $selectedTab === 'chronic'])
            :class="{ 'mh-tab--active': $wire.selectedTab === 'chronic' }"
            :aria-selected="($wire.selectedTab === 'chronic').toString()"
            aria-controls="mh-panel-chronic"
            id="mh-tab-chronic"
            x-on:click="goToTab('chronic')">Chronic Conditions</button>
    <button type="button" role="tab"
            @class(['mh-tab', 'mh-tab--active' => $selectedTab === 'allergy'])
            :class="{ 'mh-tab--active': $wire.selectedTab === 'allergy' }"
            :aria-selected="($wire.selectedTab === 'allergy').toString()"
            aria-controls="mh-panel-allergy"
            id="mh-tab-allergy"
            x-on:click="goToTab('allergy')">Allergies</button>
    <button type="button" role="tab"
            @class(['mh-tab', 'mh-tab--active' => $selectedTab === 'rehab'])
            :class="{ 'mh-tab--active': $wire.selectedTab === 'rehab' }"
            :aria-selected="($wire.selectedTab === 'rehab').toString()"
            aria-controls="mh-panel-rehab"
            id="mh-tab-rehab"
            x-on:click="goToTab('rehab')">Rehabilitation</button>
    <button type="button" role="tab"
            @class(['mh-tab', 'mh-tab--active' => $selectedTab === 'surgical'])
            :class="{ 'mh-tab--active': $wire.selectedTab === 'surgical' }"
            :aria-selected="($wire.selectedTab === 'surgical').toString()"
            aria-controls="mh-panel-surgical"
            id="mh-tab-surgical"
            x-on:click="goToTab('surgical')">Surgical History</button>
    <button type="button" role="tab"
            @class(['mh-tab', 'mh-tab--active' => $selectedTab === 'medications'])
            :class="{ 'mh-tab--active': $wire.selectedTab === 'medications' }"
            :aria-selected="($wire.selectedTab === 'medications').toString()"
            aria-controls="mh-panel-medications"
            id="mh-tab-medications"
            x-on:click="goToTab('medications')">Chronic medication</button>
    <button type="button" role="tab"
            @class(['mh-tab', 'mh-tab--active' => $selectedTab === 'documents'])
            :class="{ 'mh-tab--active': $wire.selectedTab === 'documents' }"
            :aria-selected="($wire.selectedTab === 'documents').toString()"
            aria-controls="mh-panel-documents"
            id="mh-tab-documents"
            x-on:click="goToTab('documents')">Documents</button>
  </nav>



  {{-- Tab: Chronic Conditions --}}
  <div
    id="mh-panel-chronic"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-chronic"
    x-show="activeTab === 'chronic'"
    x-cloak
  >
    @if ($loadedTabs['chronic'] ?? false)
      @livewire(\App\Filament\Physio\Patients\Livewire\PatientGeneralMedicalHistorySection::class, [
          'encryptedPatientId' => $encryptedPatientId,
          'panel' => 'chronic',
      ], key('mh-general-chronic-'.$encryptedPatientId))
    @endif
  </div>

  {{-- Tab: Allergies --}}
  <div
    id="mh-panel-allergy"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-allergy"
    x-show="activeTab === 'allergy'"
    x-cloak
  >
    @if ($loadedTabs['allergy'] ?? false)
      @livewire(\App\Filament\Physio\Patients\Livewire\PatientGeneralMedicalHistorySection::class, [
          'encryptedPatientId' => $encryptedPatientId,
          'panel' => 'allergy',
      ], key('mh-general-allergy-'.$encryptedPatientId))
    @endif
  </div>

  {{-- Tab: Previous Rehabilitation --}}
  <div
    id="mh-panel-rehab"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-rehab"
    x-show="activeTab === 'rehab'"
    x-cloak
  >
    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'rehab'" variant="spinner" message="Loading records…" />
      @if ($loadedTabs['rehab'] ?? false)
        @livewire(\App\Filament\Physio\Patients\Livewire\PatientRehabilitationSection::class, [
            'encryptedPatientId' => $encryptedPatientId,
            'eagerLoad' => true,
        ], key('mh-rehab-'.$encryptedPatientId))
      @endif
    </div>
  </div>

  {{-- Tab: Surgical History --}}
  <div
    id="mh-panel-surgical"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-surgical"
    x-show="activeTab === 'surgical'"
    x-cloak
  >
    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'surgical'" variant="spinner" message="Loading records…" />
      @if ($loadedTabs['surgical'] ?? false)
        @livewire(\App\Filament\Physio\Patients\Livewire\PatientSurgicalHistorySection::class, [
            'encryptedPatientId' => $encryptedPatientId,
            'eagerLoad' => true,
        ], key('mh-surgical-'.$encryptedPatientId))
      @endif
    </div>
  </div>

  {{-- Tab: Medications --}}
  <div
    id="mh-panel-medications"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-medications"
    x-show="activeTab === 'medications'"
    x-cloak
  >
    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'medications'" variant="spinner" message="Loading records…" />
      @if ($loadedTabs['medications'] ?? false)
        @livewire(\App\Filament\Physio\Patients\Livewire\PatientMedicationsSection::class, [
            'encryptedPatientId' => $encryptedPatientId,
            'eagerLoad' => true,
        ], key('mh-medications-'.$encryptedPatientId))
      @endif
    </div>
  </div>

  {{-- Tab: Documents (stays on parent — no Livewire island) --}}
  @php
      $docFileIcon = static function (?string $type, ?string $name = null): array {
          $ext = strtolower((string) ($type ?: pathinfo((string) $name, PATHINFO_EXTENSION)));
          if ($ext === 'pdf') {
              return ['file-text', 'text-red-500 dark:text-red-400'];
          }
          if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
              return ['photo', 'mh-doc-icon--image'];
          }

          return ['document', 'text-gray-400 dark:text-gray-500'];
      };
  @endphp
  <div
    id="mh-panel-documents"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-documents"
    x-show="activeTab === 'documents'"
    x-cloak
  >
  <div class="mh-card mh-card--documents">
    <div class="mh-card-head">
      <p class="mh-section-label" id="mh-documents-heading">
        Documents
      </p>
      <div x-show="!showUpload" x-cloak>
        @if (! $mhQuickAddBlocked)
          <button type="button" class="mh-btn-primary" x-on:click="openMhUpload()">+ Upload Document</button>
        @endif
      </div>
    </div>

    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'documents'" variant="spinner" message="Loading documents…" />

        <div x-show="showUpload" x-cloak class="doc-upload-panel" data-unsaved-key="health.document-upload" data-unsaved-page="1"
             x-on:input.debounce.400ms="showUpload && mhUploadDraftQueueSave($wire)"
             x-on:change="showUpload && mhUploadDraftQueueSave($wire)">
          <p class="doc-upload-title">Upload New Document</p>
          <div class="doc-upload-grid">
            <div>
              <x-loading.upload-progress>
                <label class="doc-field-label">
                  File <span class="doc-field-required">*</span>
                </label>
                <input type="file" class="doc-inp" wire:model="uploadFile" accept=".pdf,.jpg,.jpeg,.png,.webp">
                @error('uploadFile')<p class="doc-field-error">{{ $message }}</p>@enderror
                <p class="doc-field-hint">PDF, JPG, PNG, WEBP — max 20MB</p>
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
                    x-on:click="cancelMhUpload()">
              Cancel
            </button>
            <button type="button"
                    class="pcd-btn pcd-btn--primary-sm w-full! md:w-auto! min-h-[44px] md:min-h-0"
                    x-bind:disabled="uploadSubmitting || filePreparing"
                    x-on:click="runWire('uploadSubmitting', () => $wire.uploadDocument())">
              <x-loading.busy-button
                  alpine-busy="uploadSubmitting || filePreparing"
                  idle-label="Upload"
                  busy-label="Uploading…"
              />
            </button>
          </div>
        </div>

        @if ($loadedSections['documents'] ?? false)
        @if ($documents->count() > 0)
          <div class="doc-table-wrap">
            <table class="patient-mobile-table doc-table">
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
                    <tr wire:key="document-row-{{ $document->id }}-delete" class="doc-row--delete">
                      <td colspan="5" class="doc-delete-msg" data-label="">
                        Delete <strong>{{ $document->file_name }}</strong>? This cannot be undone.
                      </td>
                      <td class="py-3 px-6" data-label="Actions">
                        <div class="pcd-row-actions">
                          <button type="button"
                                  class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                                  wire:click="deleteDocument({{ $document->id }})">
                            Delete
                          </button>
                          <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDeleteDocument">Cancel</button>
                        </div>
                      </td>
                    </tr>
                  @elseif ($editingDocumentId === $document->id)
                    <tr wire:key="document-row-{{ $document->id }}-edit" class="doc-row--edit">
                      <td class="doc-table__file" data-label="File name">
                        <div class="doc-edit-name">
                          <input type="text"
                                 class="doc-inp w-[180px]"
                                 wire:model="editFileName"
                                 maxlength="{{ $this->documentFileNameMaxLength() }}"
                                 autofocus>
                          <span class="doc-edit-ext">{{ $editFileExtension }}</span>
                        </div>
                        @error('editFileName')<p class="doc-field-error">{{ $message }}</p>@enderror
                      </td>
                      <td data-label="Category">
                        <select wire:model="editCategory" class="doc-select w-[140px]">
                          <option value="">— No category —</option>
                          @foreach ($this->documentCategories() as $category)
                            <option value="{{ $category }}">{{ $category }}</option>
                          @endforeach
                        </select>
                        @error('editCategory')<p class="doc-field-error">{{ $message }}</p>@enderror
                      </td>
                      <td class="uppercase" data-label="Type">{{ $document->file_type ?? '—' }}</td>
                      <td class="hidden xl:table-cell" data-label="Size">{{ $document->displayFileSize() }}</td>
                      <td class="text-gray-500 dark:text-gray-400" data-label="Date">{{ $document->created_at->format('M d, Y') }}</td>
                      <td class="py-3.5 px-6" data-label="Actions">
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
                    <tr wire:key="document-row-{{ $document->id }}">
                      <td class="doc-table__file" data-label="File name">
                        @php [$docIcon, $docIconColor] = $docFileIcon($document->file_type, $document->file_name); @endphp
                        <div class="doc-file-cell">
                          <x-physio.icon :name="$docIcon" class="size-5 shrink-0 {{ $docIconColor }}" aria-hidden="true" />
                          <p class="doc-file-name"
                             @if ($this->isFileNameTruncated($document->file_name)) title="{{ $document->file_name }}" @endif>
                            {{ $this->formatFileNamePreview($document->file_name) }}
                          </p>
                        </div>
                      </td>
                      <td data-label="Category">
                        @if ($document->category)
                          <span class="doc-category-badge"
                                @if ($this->isCategoryTruncated($document->category)) title="{{ $document->category }}" @endif>
                            {{ $this->formatCategoryPreview($document->category) }}
                          </span>
                        @else
                          <span class="text-gray-400 dark:text-gray-500">—</span>
                        @endif
                      </td>
                      <td class="uppercase" data-label="Type">{{ $document->file_type ?? '—' }}</td>
                      <td class="hidden xl:table-cell" data-label="Size">{{ $document->displayFileSize() }}</td>
                      <td class="text-gray-500 dark:text-gray-400" data-label="Date">{{ $document->created_at->format('M d, Y') }}</td>
                      <td class="py-3.5 px-6" data-label="Actions">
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
                                  wire:click="confirmDeleteDocument({{ $document->id }})"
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

          {{-- Labeled rows come from .patient-mobile-table + mobile-flow.css (≤1023); legacy card list kept for reference only. --}}
          <div class="hidden divide-y divide-gray-100">
            @foreach ($documents as $document)
              @if ($deletingDocumentId === $document->id)
                <div wire:key="document-mobile-row-{{ $document->id }}-delete" class="doc-mobile-card doc-mobile-card--delete">
                  <p class="text-sm text-red-600">Delete <strong>{{ $document->file_name }}</strong>? This cannot be undone.</p>
                  <div class="flex gap-2">
                    <button type="button" wire:click="deleteDocument({{ $document->id }})" class="pcd-btn pcd-btn--danger-solid pcd-btn--compact flex-1 min-h-[44px]">Delete</button>
                    <button type="button" wire:click="cancelDeleteDocument" class="pcd-btn pcd-btn--ghost pcd-btn--compact flex-1 min-h-[44px]">Cancel</button>
                  </div>
                </div>
              @elseif ($editingDocumentId === $document->id)
                <div wire:key="document-mobile-row-{{ $document->id }}-edit" class="doc-mobile-card doc-mobile-card--edit">
                  <div class="flex items-center gap-1">
                    <input type="text" wire:model="editFileName" maxlength="{{ $this->documentFileNameMaxLength() }}" autofocus class="doc-inp flex-1 min-w-0">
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
                <div wire:key="document-mobile-row-{{ $document->id }}" class="doc-mobile-card">
                  <div class="flex items-center gap-2">
                    @php [$docIcon, $docIconColor] = $docFileIcon($document->file_type, $document->file_name); @endphp
                    <x-physio.icon :name="$docIcon" class="size-5 shrink-0 {{ $docIconColor }}" aria-hidden="true" />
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
                            wire:click="confirmDeleteDocument({{ $document->id }})"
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
            <x-ui.empty-state
                title="No documents uploaded yet."
                description="Upload X-rays, referral letters, scan results, or any relevant files."
                size="compact"
            >
                <x-slot:icon>
                    <x-physio.icon name="files" class="tl-empty-state__icon" />
                </x-slot:icon>
            </x-ui.empty-state>
          @endif
        @endif
        @endif

        @if (($loadedSections['documents'] ?? false) && $this->documentsLastPage > 1)
          <div class="mh-table-pagination">
            <x-ui.pagination-numbered
              :total="$documentTotal"
              :per-page="$documentsPerPage"
              :current-page="$this->effectiveDocumentsPage"
              :last-page="$this->documentsLastPage"
              on-page="gotoDocumentsPage"
              label="documents"
              :show-summary="false"
            />
          </div>
        @endif
    </div>
  </div>
  </div>

</div>
</x-filament::page>
