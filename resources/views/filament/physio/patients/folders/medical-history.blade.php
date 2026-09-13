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
         activeTab: 'chronic',
         activeSection: @entangle('activeSection').live,
         sectionLoading: null,
         saveSubmitting: false,
         showAddForm: @entangle('showAddForm').live,
         updateSubmitting: false,
         deleteSubmitting: false,
         uploadSubmitting: false,
         filePreparing: false,
         showUpload: @entangle('showUploadForm').live,
         init() {
             const mhAddFields = @js([
                 'form_chronic_disease', 'form_allergies', 'form_chronic_notes', 'form_allergy_notes',
                 'form_chronic_since', 'form_allergy_since', 'form_rehab_notes', 'form_condition',
                 'form_treatment_type', 'form_duration', 'form_clinic', 'form_surgery_name',
                 'form_surgery_date', 'form_hospital', 'form_surgeon', 'form_surgical_notes',
             ]);
             Object.assign(this, window.theralinkModalDraftMixin({
                 prefix: 'mhAdd',
                 key: @js('mh-inline-add:'.$mhDraftPatientKey),
                 fields: mhAddFields,
                 alpineShow: 'showAddForm',
                 wireResetMethod: 'resetAddForm',
                 isSubmitting: (c) => c.saveSubmitting,
                 snapshotExtra: (wire) => ({ activeSection: wire.activeSection }),
                 applyExtra: (wire, draft) => {
                     if (Object.prototype.hasOwnProperty.call(draft, 'activeSection')) {
                         wire.set('activeSection', draft.activeSection, false);
                     }
                 },
             }));
             Object.assign(this, window.theralinkModalDraftMixin({
                 prefix: 'mhUpload',
                 key: @js('mh-doc-upload:'.$mhDraftPatientKey),
                 fields: ['uploadCategory'],
                 alpineShow: 'showUpload',
                 wireResetMethod: 'cancelUpload',
                 isSubmitting: (c) => c.uploadSubmitting || c.filePreparing,
             }));
             const registerMhDraftListeners = () => {
                 Livewire.on('mh-add-saved', () => this.mhAddDraftHandleSaved($wire));
                 Livewire.on('mh-upload-saved', () => this.mhUploadDraftHandleSaved($wire));
             };
             if (typeof Livewire !== 'undefined') {
                 registerMhDraftListeners();
             } else {
                 document.addEventListener('livewire:init', registerMhDraftListeners, { once: true });
             }
         },
         async openMhAdd(section) {
             const hasDraft = this.mhAddDraftHasStored($wire);
             await $wire.showAdd(section);
             if (hasDraft) {
                 await this.$nextTick();
                 this.mhAddDraftRestore($wire);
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
         cancelMhAdd() {
             this.mhAddDraftClear($wire);
             $wire.cancelAdd();
         },
         cancelMhUpload() {
             this.mhUploadDraftClear($wire);
             this.uploadSubmitting = false;
             this.filePreparing = false;
             $wire.cancelUpload();
         },
         async goToTab(tab) {
             if (this.activeTab === tab) return;
             if (this.showAddForm && this.activeSection !== tab) {
                 this.mhAddDraftFlush($wire);
                 await $wire.cancelAddForTabSwitch(tab);
             }
             this.activeTab = tab;
             if (tab === 'rehab' || tab === 'surgical' || tab === 'medications' || tab === 'documents') {
                 this.sectionLoading = tab;
                 $wire.loadSection(tab).finally(() => {
                     if (this.activeTab === tab) {
                         this.sectionLoading = null;
                     }
                 });
             }
         },
         runWire(flag, callback) { return window.tlRunWire(this, flag, callback); },
     }"
     x-on:livewire-upload-start="filePreparing = true"
     x-on:livewire-upload-finish="filePreparing = false"
     x-on:livewire-upload-error="filePreparing = false"
     x-on:input.debounce.400ms="showAddForm && mhAddDraftQueueSave($wire)"
     x-on:change="(showAddForm || showUpload) && (showUpload ? mhUploadDraftQueueSave($wire) : mhAddDraftQueueSave($wire))">

  <x-modal-draft-restored prefix="mhAdd" />
  <x-modal-draft-restored prefix="mhUpload" />

  @php
      $mhQuickAddBlocked = $showAddForm
          || $editingId
          || $rehabEditingId
          || $surgicalEditingId
          || $editingDocumentId
          || $showUploadForm
          || $showAddMedication
          || $editingMedicationId
          || $deletingMedicationId
          || $editingSleepPattern;
  @endphp

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />
    @include('filament.physio.patients.partials.mobile-record-nav')

  <p class="mh-title">Health Profile</p>

  <nav class="mh-tabs" role="tablist" aria-label="Medical history sections">
    <button type="button" role="tab" class="mh-tab"
            :class="{ 'mh-tab--active': activeTab === 'chronic' }"
            :aria-selected="(activeTab === 'chronic').toString()"
            aria-controls="mh-panel-chronic"
            id="mh-tab-chronic"
            x-on:click="goToTab('chronic')">Chronic Conditions</button>
    <button type="button" role="tab" class="mh-tab"
            :class="{ 'mh-tab--active': activeTab === 'allergy' }"
            :aria-selected="(activeTab === 'allergy').toString()"
            aria-controls="mh-panel-allergy"
            id="mh-tab-allergy"
            x-on:click="goToTab('allergy')">Allergies</button>
    <button type="button" role="tab" class="mh-tab"
            :class="{ 'mh-tab--active': activeTab === 'rehab' }"
            :aria-selected="(activeTab === 'rehab').toString()"
            aria-controls="mh-panel-rehab"
            id="mh-tab-rehab"
            x-on:click="goToTab('rehab')">Rehabilitation</button>
    <button type="button" role="tab" class="mh-tab"
            :class="{ 'mh-tab--active': activeTab === 'surgical' }"
            :aria-selected="(activeTab === 'surgical').toString()"
            aria-controls="mh-panel-surgical"
            id="mh-tab-surgical"
            x-on:click="goToTab('surgical')">Surgical History</button>
    <button type="button" role="tab" class="mh-tab"
            :class="{ 'mh-tab--active': activeTab === 'medications' }"
            :aria-selected="(activeTab === 'medications').toString()"
            aria-controls="mh-panel-medications"
            id="mh-tab-medications"
            x-on:click="goToTab('medications')">Chronic medication</button>
    <button type="button" role="tab" class="mh-tab"
            :class="{ 'mh-tab--active': activeTab === 'documents' }"
            :aria-selected="(activeTab === 'documents').toString()"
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
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label" id="mh-chronic-heading">
        Chronic Conditions
      </p>
      @if (! $mhQuickAddBlocked)
        <button type="button" class="mh-btn-primary" x-on:click="openMhAdd('chronic')">+ Add condition</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="patient-mobile-table mh-table">
        <thead>
          <tr>
            <th class="w-10">#</th>
            <th class="w-[180px]">Condition name</th>
            <th class="w-[140px]">Since</th>
            <th>Notes</th>
            <th class="w-[190px]"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($chronicRecords as $index => $record)
            @if ($editingId === $record->id)
              <tr wire:key="chronic-row-{{ $record->id }}-edit" class="bg-gray-50/80 dark:bg-white/[0.03]">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->chronicRowOffset + $index + 1 }}</td>
                <td data-label="Condition name">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_chronic_disease" maxlength="{{ $this->nameMaxLength() }}" placeholder="Condition name">
                    @error('editForm_chronic_disease')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_chronic_disease" :max="$this->nameMaxLength()" />
                  </div>
                </td>
                <td data-label="Since">
                  <input type="date" class="mh-inp" wire:model="editForm_chronic_since" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_chronic_since')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td data-label="Notes">
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_chronic_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_chronic_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_chronic_notes" :max="$this->notesMaxLength()" />
                  </div>
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                            x-bind:disabled="updateSubmitting"
                            x-on:click="runWire('updateSubmitting', () => $wire.update())">
                      <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEdit">Cancel</button>
                  </div>
                </td>
              </tr>
            @elseif ($deletingId === $record->id)
              <tr wire:key="chronic-row-{{ $record->id }}-delete" class="bg-red-50/80 dark:bg-red-950/20">
                <td colspan="4" class="text-red-600 dark:text-red-400 text-[13px]" data-label="">Delete this condition? This cannot be undone.</td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="runWire('deleteSubmitting', () => $wire.delete())">
                      <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDelete">Cancel</button>
                  </div>
                </td>
              </tr>
            @else
              <tr wire:key="chronic-row-{{ $record->id }}">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->chronicRowOffset + $index + 1 }}</td>
                <td data-label="Condition name">{{ $record->chronic_disease }}</td>
                <td data-label="Since">{{ $this->formatSince($record) }}</td>
                <td data-label="Notes">
                  @if (filled($record->notes))
                    <x-ui.truncated-notes :text="$record->notes" />
                  @else
                    <span class="mh-notes-preview mh-notes-preview--empty">—</span>
                  @endif
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--edit"
                            wire:click="edit({{ $record->id }})"
                            aria-label="Edit {{ $record->chronic_disease }}"
                            title="Edit">
                      <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                    </button>
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--danger"
                            wire:click="confirmDelete({{ $record->id }})"
                            aria-label="Delete {{ $record->chronic_disease }}"
                            title="Delete">
                      <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                    </button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! ($showAddForm && $activeSection === 'chronic'))
              <tr>
                <td colspan="5" class="mh-empty-row" data-label="">
                  <x-ui.empty-state
                      title="No chronic conditions yet"
                      icon="heart"
                      size="compact"
                  />
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'chronic')
            <tr class="mh-add-row" wire:key="add-chronic-row">
              <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->chronicRowOffset + count($chronicRecords) + 1 }}</td>
              <td data-label="Condition name">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_chronic_disease" maxlength="{{ $this->nameMaxLength() }}" placeholder="Condition name">
                  @error('form_chronic_disease')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_chronic_disease" :max="$this->nameMaxLength()" />
                </div>
              </td>
              <td data-label="Since">
                <input type="date" class="mh-inp" wire:model.blur="form_chronic_since" max="{{ $this->sinceDateMax() }}">
                @error('form_chronic_since')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td data-label="Notes">
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_chronic_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_chronic_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_chronic_notes" :max="$this->notesMaxLength()" />
                </div>
              </td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.saveChronicCondition())">
                    <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" x-on:click="cancelMhAdd()">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'section' => 'chronic',
          'label' => 'Add condition',
      ])
    @endif

    @if ($this->chronicLastPage > 1)
      <div class="mh-table-pagination">
        <x-ui.pagination-numbered
          :total="$this->chronicTotal"
          :per-page="$this->chronicPerPage"
          :current-page="$this->effectiveChronicPage"
          :last-page="$this->chronicLastPage"
          on-page="gotoChronicPage"
          label="conditions"
          :show-summary="false"
        />
      </div>
    @endif
  </div>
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
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label" id="mh-allergy-heading">
        Allergies
      </p>
      @if (! $mhQuickAddBlocked)
        <button type="button" class="mh-btn-primary" x-on:click="openMhAdd('allergy')">+ Add allergy</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="patient-mobile-table mh-table">
        <thead>
          <tr>
            <th class="w-10">#</th>
            <th class="w-[180px]">Allergy name</th>
            <th class="w-[140px]">Since</th>
            <th>Notes</th>
            <th class="w-[190px]"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($allergyRecords as $index => $record)
            @if ($editingId === $record->id)
              <tr wire:key="allergy-row-{{ $record->id }}-edit" class="bg-gray-50/80 dark:bg-white/[0.03]">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->allergyRowOffset + $index + 1 }}</td>
                <td data-label="Allergy name">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_allergies" maxlength="{{ $this->nameMaxLength() }}" placeholder="Allergy name">
                    @error('editForm_allergies')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_allergies" :max="$this->nameMaxLength()" />
                  </div>
                </td>
                <td data-label="Since">
                  <input type="date" class="mh-inp" wire:model="editForm_allergy_since" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_allergy_since')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td data-label="Notes">
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_allergy_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_allergy_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_allergy_notes" :max="$this->notesMaxLength()" />
                  </div>
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                            x-bind:disabled="updateSubmitting"
                            x-on:click="runWire('updateSubmitting', () => $wire.update())">
                      <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEdit">Cancel</button>
                  </div>
                </td>
              </tr>
            @elseif ($deletingId === $record->id)
              <tr wire:key="allergy-row-{{ $record->id }}-delete" class="bg-red-50/80 dark:bg-red-950/20">
                <td colspan="4" class="text-red-600 dark:text-red-400 text-[13px]" data-label="">Delete this allergy? This cannot be undone.</td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="runWire('deleteSubmitting', () => $wire.delete())">
                      <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDelete">Cancel</button>
                  </div>
                </td>
              </tr>
            @else
              <tr wire:key="allergy-row-{{ $record->id }}">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->allergyRowOffset + $index + 1 }}</td>
                <td data-label="Allergy name">{{ $record->allergies }}</td>
                <td data-label="Since">{{ $this->formatSince($record) }}</td>
                <td data-label="Notes">
                  @if (filled($record->notes))
                    <x-ui.truncated-notes :text="$record->notes" />
                  @else
                    <span class="mh-notes-preview mh-notes-preview--empty">—</span>
                  @endif
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--edit"
                            wire:click="edit({{ $record->id }})"
                            aria-label="Edit {{ $record->allergies }}"
                            title="Edit">
                      <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                    </button>
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--danger"
                            wire:click="confirmDelete({{ $record->id }})"
                            aria-label="Delete {{ $record->allergies }}"
                            title="Delete">
                      <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                    </button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! ($showAddForm && $activeSection === 'allergy'))
              <tr>
                <td colspan="5" class="mh-empty-row" data-label="">
                  <x-ui.empty-state
                      title="No allergies yet"
                      icon="exclamation-circle"
                      size="compact"
                  />
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'allergy')
            <tr class="mh-add-row mh-add-row--allergy" wire:key="add-allergy-row">
              <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->allergyRowOffset + count($allergyRecords) + 1 }}</td>
              <td data-label="Allergy name">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_allergies" maxlength="{{ $this->nameMaxLength() }}" placeholder="Allergy name">
                  @error('form_allergies')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_allergies" :max="$this->nameMaxLength()" />
                </div>
              </td>
              <td data-label="Since">
                <input type="date" class="mh-inp" wire:model.blur="form_allergy_since" max="{{ $this->sinceDateMax() }}">
                @error('form_allergy_since')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td data-label="Notes">
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_allergy_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes (reaction, severity…)"></textarea>
                  @error('form_allergy_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_allergy_notes" :max="$this->notesMaxLength()" />
                </div>
              </td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.saveAllergy())">
                    <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" x-on:click="cancelMhAdd()">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'section' => 'allergy',
          'label' => 'Add allergy',
      ])
    @endif

    @if ($this->allergyLastPage > 1)
      <div class="mh-table-pagination">
        <x-ui.pagination-numbered
          :total="$this->allergyTotal"
          :per-page="$this->allergyPerPage"
          :current-page="$this->effectiveAllergyPage"
          :last-page="$this->allergyLastPage"
          on-page="gotoAllergyPage"
          label="allergies"
          :show-summary="false"
        />
      </div>
    @endif
  </div>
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
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label" id="mh-rehab-heading">
        Previous Rehabilitation
      </p>
      @if (! $mhQuickAddBlocked)
        <button type="button" class="mh-btn-primary" x-on:click="openMhAdd('rehab')">+ Add record</button>
      @endif
    </div>

    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'rehab'" variant="spinner" message="Loading records…" />

      @if ($loadedSections['rehab'] ?? false)
    <div class="mh-table-wrap">
      <table class="patient-mobile-table mh-table mh-table--rehab">
        <thead>
          <tr>
            <th class="w-10">#</th>
            <th class="w-[160px]">Condition</th>
            <th class="w-[140px]">Treatment type</th>
            <th class="w-[100px]">Duration</th>
            <th class="w-[140px]">Clinic / facility</th>
            <th>Notes</th>
            <th class="w-[190px]"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($rehabRecords as $index => $record)
            @if ($rehabEditingId === $record->id)
              <tr wire:key="rehab-row-{{ $record->id }}-edit" class="bg-gray-50/80 dark:bg-white/[0.03]">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->rehabRowOffset + $index + 1 }}</td>
                <td data-label="Condition">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_condition" maxlength="{{ $this->rehabConditionMaxLength() }}" placeholder="Condition *">
                    @error('editForm_condition')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_condition" :max="$this->rehabConditionMaxLength()" />
                  </div>
                </td>
                <td data-label="Treatment type">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_treatment_type" maxlength="{{ $this->rehabTreatmentTypeMaxLength() }}" placeholder="Treatment type">
                    @error('editForm_treatment_type')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Duration">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_duration" maxlength="{{ $this->rehabDurationMaxLength() }}" placeholder="Duration">
                    @error('editForm_duration')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Clinic / facility">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_clinic" maxlength="{{ $this->rehabClinicMaxLength() }}" placeholder="Clinic / facility">
                    @error('editForm_clinic')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Notes">
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_rehab_notes" maxlength="{{ $this->rehabNotesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_rehab_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_rehab_notes" :max="$this->rehabNotesMaxLength()" />
                  </div>
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                            x-bind:disabled="updateSubmitting"
                            x-on:click="runWire('updateSubmitting', () => $wire.updateRehab())">
                      <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEditRehab">Cancel</button>
                  </div>
                </td>
              </tr>
            @elseif ($rehabDeletingId === $record->id)
              <tr wire:key="rehab-row-{{ $record->id }}-delete" class="bg-red-50/80 dark:bg-red-950/20">
                <td colspan="6" class="text-red-600 dark:text-red-400 text-[13px]" data-label="">Delete this rehabilitation record? This cannot be undone.</td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="runWire('deleteSubmitting', () => $wire.deleteRehab())">
                      <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDeleteRehab">Cancel</button>
                  </div>
                </td>
              </tr>
            @else
              <tr wire:key="rehab-row-{{ $record->id }}">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->rehabRowOffset + $index + 1 }}</td>
                <td data-label="Condition">{{ $record->condition }}</td>
                <td data-label="Treatment type">{{ $record->treatment_type ?? '—' }}</td>
                <td data-label="Duration">{{ $record->duration ?? '—' }}</td>
                <td data-label="Clinic / facility">{{ $record->clinic ?? '—' }}</td>
                <td data-label="Notes">
                  @if (filled($record->notes))
                    <x-ui.truncated-notes :text="$record->notes" />
                  @else
                    <span class="mh-notes-preview mh-notes-preview--empty">—</span>
                  @endif
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--edit"
                            wire:click="editRehab({{ $record->id }})"
                            aria-label="Edit {{ $record->condition }}"
                            title="Edit">
                      <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                    </button>
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--danger"
                            wire:click="confirmDeleteRehab({{ $record->id }})"
                            aria-label="Delete {{ $record->condition }}"
                            title="Delete">
                      <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                    </button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! ($showAddForm && $activeSection === 'rehab'))
              <tr>
                <td colspan="7" class="mh-empty-row" data-label="">
                  <x-ui.empty-state
                      title="No rehab records yet"
                      icon="arrow-path"
                      size="compact"
                  />
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'rehab')
            <tr class="mh-add-row" wire:key="add-rehab-row">
              <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->rehabRowOffset + count($rehabRecords) + 1 }}</td>
              <td data-label="Condition">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_condition" maxlength="{{ $this->rehabConditionMaxLength() }}" placeholder="Condition *">
                  @error('form_condition')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_condition" :max="$this->rehabConditionMaxLength()" />
                </div>
              </td>
              <td data-label="Treatment type">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_treatment_type" maxlength="{{ $this->rehabTreatmentTypeMaxLength() }}" placeholder="Treatment type">
                  @error('form_treatment_type')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Duration">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_duration" maxlength="{{ $this->rehabDurationMaxLength() }}" placeholder="Duration">
                  @error('form_duration')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Clinic / facility">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_clinic" maxlength="{{ $this->rehabClinicMaxLength() }}" placeholder="Clinic / facility">
                  @error('form_clinic')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Notes">
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_rehab_notes" maxlength="{{ $this->rehabNotesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_rehab_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_rehab_notes" :max="$this->rehabNotesMaxLength()" />
                </div>
              </td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.saveRehab())">
                    <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" x-on:click="cancelMhAdd()">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'section' => 'rehab',
          'label' => 'Add record',
      ])
    @endif

    @if ($this->rehabLastPage > 1)
      <div class="mh-table-pagination">
        <x-ui.pagination-numbered
          :total="$rehabTotal"
          :per-page="$rehabPerPage"
          :current-page="$this->effectiveRehabPage"
          :last-page="$this->rehabLastPage"
          on-page="gotoRehabPage"
          label="records"
          :show-summary="false"
        />
      </div>
    @endif
      @endif
    </div>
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
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label" id="mh-surgical-heading">
        Surgical History
      </p>
      @if (! $mhQuickAddBlocked)
        <button type="button" class="mh-btn-primary" x-on:click="openMhAdd('surgical')">+ Add record</button>
      @endif
    </div>

    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'surgical'" variant="spinner" message="Loading records…" />

      @if ($loadedSections['surgical'] ?? false)
    <div class="mh-table-wrap">
      <table class="patient-mobile-table mh-table mh-table--surgical">
        <thead>
          <tr>
            <th class="w-10">#</th>
            <th class="w-[160px]">Surgery name</th>
            <th class="w-[140px]">Date</th>
            <th class="w-[140px]">Hospital</th>
            <th class="w-[140px]">Surgeon</th>
            <th>Notes</th>
            <th class="w-[190px]"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($surgicalRecords as $index => $record)
            @if ($surgicalEditingId === $record->id)
              <tr wire:key="surgical-row-{{ $record->id }}-edit" class="bg-gray-50/80 dark:bg-white/[0.03]">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->surgicalRowOffset + $index + 1 }}</td>
                <td data-label="Surgery name">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_surgery_name" maxlength="{{ $this->surgicalNameMaxLength() }}" placeholder="Surgery name *">
                    @error('editForm_surgery_name')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_surgery_name" :max="$this->surgicalNameMaxLength()" />
                  </div>
                </td>
                <td data-label="Date">
                  <input type="date" class="mh-inp" wire:model="editForm_surgery_date" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_surgery_date')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td data-label="Hospital">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_hospital" maxlength="{{ $this->surgicalHospitalMaxLength() }}" placeholder="Hospital">
                    @error('editForm_hospital')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Surgeon">
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_surgeon" maxlength="{{ $this->surgicalSurgeonMaxLength() }}" placeholder="Surgeon">
                    @error('editForm_surgeon')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td data-label="Notes">
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_surgical_notes" maxlength="{{ $this->surgicalNotesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_surgical_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_surgical_notes" :max="$this->surgicalNotesMaxLength()" />
                  </div>
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                            x-bind:disabled="updateSubmitting"
                            x-on:click="runWire('updateSubmitting', () => $wire.updateSurgical())">
                      <x-loading.busy-button alpine-busy="updateSubmitting" idle-label="Save" busy-label="Saving…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEditSurgical">Cancel</button>
                  </div>
                </td>
              </tr>
            @elseif ($surgicalDeletingId === $record->id)
              <tr wire:key="surgical-row-{{ $record->id }}-delete" class="bg-red-50/80 dark:bg-red-950/20">
                <td colspan="6" class="text-red-600 dark:text-red-400 text-[13px]" data-label="">Delete this surgical record? This cannot be undone.</td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-btn pcd-btn--danger-solid pcd-btn--compact"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="runWire('deleteSubmitting', () => $wire.deleteSurgical())">
                      <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete" busy-label="Deleting…" />
                    </button>
                    <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDeleteSurgical">Cancel</button>
                  </div>
                </td>
              </tr>
            @else
              <tr wire:key="surgical-row-{{ $record->id }}">
                <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->surgicalRowOffset + $index + 1 }}</td>
                <td data-label="Surgery name">{{ $record->surgery_name }}</td>
                <td data-label="Date">{{ $record->surgery_date?->format('d M Y') ?? '—' }}</td>
                <td data-label="Hospital">{{ $record->hospital ?? '—' }}</td>
                <td data-label="Surgeon">{{ $record->surgeon ?? '—' }}</td>
                <td data-label="Notes">
                  @if (filled($record->notes))
                    <x-ui.truncated-notes :text="$record->notes" />
                  @else
                    <span class="mh-notes-preview mh-notes-preview--empty">—</span>
                  @endif
                </td>
                <td data-label="Actions">
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--edit"
                            wire:click="editSurgical({{ $record->id }})"
                            aria-label="Edit {{ $record->surgery_name }}"
                            title="Edit">
                      <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                    </button>
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--danger"
                            wire:click="confirmDeleteSurgical({{ $record->id }})"
                            aria-label="Delete {{ $record->surgery_name }}"
                            title="Delete">
                      <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                    </button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! ($showAddForm && $activeSection === 'surgical'))
              <tr>
                <td colspan="7" class="mh-empty-row" data-label="">
                  <x-ui.empty-state
                      title="No surgical records yet"
                      icon="scissors"
                      size="compact"
                  />
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'surgical')
            <tr class="mh-add-row" wire:key="add-surgical-row">
              <td class="text-gray-500 dark:text-gray-400" data-label="#">{{ $this->surgicalRowOffset + count($surgicalRecords) + 1 }}</td>
              <td data-label="Surgery name">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_surgery_name" maxlength="{{ $this->surgicalNameMaxLength() }}" placeholder="Surgery name *">
                  @error('form_surgery_name')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_surgery_name" :max="$this->surgicalNameMaxLength()" />
                </div>
              </td>
              <td data-label="Date">
                <input type="date" class="mh-inp" wire:model.blur="form_surgery_date" max="{{ $this->sinceDateMax() }}">
                @error('form_surgery_date')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td data-label="Hospital">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_hospital" maxlength="{{ $this->surgicalHospitalMaxLength() }}" placeholder="Hospital">
                  @error('form_hospital')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Surgeon">
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_surgeon" maxlength="{{ $this->surgicalSurgeonMaxLength() }}" placeholder="Surgeon">
                  @error('form_surgeon')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td data-label="Notes">
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_surgical_notes" maxlength="{{ $this->surgicalNotesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_surgical_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_surgical_notes" :max="$this->surgicalNotesMaxLength()" />
                </div>
              </td>
              <td data-label="Actions">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.saveSurgical())">
                    <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" x-on:click="cancelMhAdd()">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'section' => 'surgical',
          'label' => 'Add record',
      ])
    @endif

    @if ($this->surgicalLastPage > 1)
      <div class="mh-table-pagination">
        <x-ui.pagination-numbered
          :total="$surgicalTotal"
          :per-page="$surgicalPerPage"
          :current-page="$this->effectiveSurgicalPage"
          :last-page="$this->surgicalLastPage"
          on-page="gotoSurgicalPage"
          label="records"
          :show-summary="false"
        />
      </div>
    @endif
      @endif
    </div>
  </div>
  </div>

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
    @if ($loadedSections['medications'] ?? false)
      @include('filament.physio.patients.partials.medications-section')
    @endif
  </div>
  </div>

  {{-- Tab: Documents --}}
  @php
      $docFileIcon = static function (?string $type, ?string $name = null): array {
          $ext = strtolower((string) ($type ?: pathinfo((string) $name, PATHINFO_EXTENSION)));
          if ($ext === 'pdf') {
              return ['file-text', 'text-red-500 dark:text-red-400'];
          }
          if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
              return ['photo', 'text-emerald-600 dark:text-emerald-400'];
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

        <div x-show="showUpload" x-cloak class="doc-upload-panel"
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
            <div class="doc-empty">
              <x-physio.icon name="files" class="doc-empty__icon" aria-hidden="true" />
              <p class="doc-empty__title">No documents uploaded yet.</p>
              <p class="doc-empty__desc">Upload X-rays, referral letters, scan results, or any relevant files.</p>
            </div>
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
