<x-filament::page>
@include('filament.physio.patients._responsive-utils')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientMedicalHistory.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientMedicalHistory.css')) }}">
@endpush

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
         async goToTab(tab) {
             if (this.activeTab === tab) return;
             if (this.showAddForm && this.activeSection !== tab) {
                 await $wire.cancelAddForTabSwitch(tab);
             }
             this.activeTab = tab;
             if (tab === 'rehab' || tab === 'surgical') {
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
     x-on:livewire-upload-error="filePreparing = false">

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
            :class="{ 'mh-tab--active': activeTab === 'sleep' }"
            :aria-selected="(activeTab === 'sleep').toString()"
            aria-controls="mh-panel-sleep"
            id="mh-tab-sleep"
            x-on:click="goToTab('sleep')">Sleep pattern</button>
    <button type="button" role="tab" class="mh-tab"
            :class="{ 'mh-tab--active': activeTab === 'medications' }"
            :aria-selected="(activeTab === 'medications').toString()"
            aria-controls="mh-panel-medications"
            id="mh-tab-medications"
            x-on:click="goToTab('medications')">Medications</button>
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
        <button type="button" class="mh-btn-primary" wire:click="showAdd('chronic')">+ Add condition</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="mh-table">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th style="width:180px;">Condition name</th>
            <th style="width:140px;">Since</th>
            <th>Notes</th>
            <th style="width:190px;"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($chronicRecords as $index => $record)
            @if ($editingId === $record->id)
              <tr style="background:#f9fafb;">
                <td style="color:var(--physio-muted);">{{ $this->chronicRowOffset + $index + 1 }}</td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_chronic_disease" maxlength="{{ $this->nameMaxLength() }}" placeholder="Condition name">
                    @error('editForm_chronic_disease')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_chronic_disease" :max="$this->nameMaxLength()" />
                  </div>
                </td>
                <td>
                  <input type="date" class="mh-inp" wire:model="editForm_chronic_since" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_chronic_since')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td>
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_chronic_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_chronic_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_chronic_notes" :max="$this->notesMaxLength()" />
                  </div>
                </td>
                <td>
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
              <tr style="background:#fef2f2;">
                <td colspan="4" style="color:#dc2626;font-size:13px;">Delete this condition? This cannot be undone.</td>
                <td>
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
              <tr>
                <td style="color:var(--physio-muted);">{{ $this->chronicRowOffset + $index + 1 }}</td>
                <td>{{ $record->chronic_disease }}</td>
                <td>{{ $this->formatSince($record) }}</td>
                <td>
                  @if (filled($record->notes))
                    <x-ui.truncated-notes :text="$record->notes" />
                  @else
                    <span class="mh-notes-preview mh-notes-preview--empty">—</span>
                  @endif
                </td>
                <td>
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
                <td colspan="5" class="mh-empty-row">
                  <p class="mh-empty-inline">No chronic conditions recorded yet.</p>
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'chronic')
            <tr class="mh-add-row" wire:key="add-chronic-row">
              <td style="color:var(--physio-muted);">{{ $this->chronicRowOffset + count($chronicRecords) + 1 }}</td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_chronic_disease" maxlength="{{ $this->nameMaxLength() }}" placeholder="Condition name">
                  @error('form_chronic_disease')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_chronic_disease" :max="$this->nameMaxLength()" />
                </div>
              </td>
              <td>
                <input type="date" class="mh-inp" wire:model.blur="form_chronic_since" max="{{ $this->sinceDateMax() }}">
                @error('form_chronic_since')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td>
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_chronic_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_chronic_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_chronic_notes" :max="$this->notesMaxLength()" />
                </div>
              </td>
              <td>
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          wire:loading.attr="disabled"
                          wire:target="saveChronicCondition"
                          wire:click="saveChronicCondition">
                    <span wire:loading.remove wire:target="saveChronicCondition">Save</span>
                    <span wire:loading wire:target="saveChronicCondition">Saving…</span>
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelAdd">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'wireClick' => "showAdd('chronic')",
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
        <button type="button" class="mh-btn-primary" wire:click="showAdd('allergy')">+ Add allergy</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="mh-table">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th style="width:180px;">Allergy name</th>
            <th style="width:140px;">Since</th>
            <th>Notes</th>
            <th style="width:190px;"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($allergyRecords as $index => $record)
            @if ($editingId === $record->id)
              <tr style="background:#f9fafb;">
                <td style="color:var(--physio-muted);">{{ $this->allergyRowOffset + $index + 1 }}</td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_allergies" maxlength="{{ $this->nameMaxLength() }}" placeholder="Allergy name">
                    @error('editForm_allergies')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_allergies" :max="$this->nameMaxLength()" />
                  </div>
                </td>
                <td>
                  <input type="date" class="mh-inp" wire:model="editForm_allergy_since" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_allergy_since')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td>
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_allergy_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_allergy_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_allergy_notes" :max="$this->notesMaxLength()" />
                  </div>
                </td>
                <td>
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
              <tr style="background:#fef2f2;">
                <td colspan="4" style="color:#dc2626;font-size:13px;">Delete this allergy? This cannot be undone.</td>
                <td>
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
              <tr>
                <td style="color:var(--physio-muted);">{{ $this->allergyRowOffset + $index + 1 }}</td>
                <td>{{ $record->allergies }}</td>
                <td>{{ $this->formatSince($record) }}</td>
                <td>
                  @if (filled($record->notes))
                    <x-ui.truncated-notes :text="$record->notes" />
                  @else
                    <span class="mh-notes-preview mh-notes-preview--empty">—</span>
                  @endif
                </td>
                <td>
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
                <td colspan="5" class="mh-empty-row">
                  <p class="mh-empty-inline">No allergy records yet.</p>
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'allergy')
            <tr class="mh-add-row mh-add-row--allergy" wire:key="add-allergy-row">
              <td style="color:var(--physio-muted);">{{ $this->allergyRowOffset + count($allergyRecords) + 1 }}</td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_allergies" maxlength="{{ $this->nameMaxLength() }}" placeholder="Allergy name">
                  @error('form_allergies')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_allergies" :max="$this->nameMaxLength()" />
                </div>
              </td>
              <td>
                <input type="date" class="mh-inp" wire:model.blur="form_allergy_since" max="{{ $this->sinceDateMax() }}">
                @error('form_allergy_since')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td>
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_allergy_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes (reaction, severity…)"></textarea>
                  @error('form_allergy_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_allergy_notes" :max="$this->notesMaxLength()" />
                </div>
              </td>
              <td>
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          wire:loading.attr="disabled"
                          wire:target="saveAllergy"
                          wire:click="saveAllergy">
                    <span wire:loading.remove wire:target="saveAllergy">Save</span>
                    <span wire:loading wire:target="saveAllergy">Saving…</span>
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelAdd">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'wireClick' => "showAdd('allergy')",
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
        <button type="button" class="mh-btn-primary" wire:click="showAdd('rehab')">+ Add record</button>
      @endif
    </div>

    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'rehab'" variant="spinner" message="Loading records…" />

      @if ($loadedSections['rehab'] ?? false)
    <div class="mh-table-wrap">
      <table class="mh-table mh-table--rehab">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th style="width:160px;">Condition</th>
            <th style="width:140px;">Treatment type</th>
            <th style="width:100px;">Duration</th>
            <th style="width:140px;">Clinic / facility</th>
            <th>Notes</th>
            <th style="width:190px;"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($rehabRecords as $index => $record)
            @if ($rehabEditingId === $record->id)
              <tr style="background:#f9fafb;">
                <td style="color:var(--physio-muted);">{{ $this->rehabRowOffset + $index + 1 }}</td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_condition" maxlength="{{ $this->rehabConditionMaxLength() }}" placeholder="Condition *">
                    @error('editForm_condition')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_condition" :max="$this->rehabConditionMaxLength()" />
                  </div>
                </td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_treatment_type" maxlength="{{ $this->rehabTreatmentTypeMaxLength() }}" placeholder="Treatment type">
                    @error('editForm_treatment_type')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_duration" maxlength="{{ $this->rehabDurationMaxLength() }}" placeholder="Duration">
                    @error('editForm_duration')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_clinic" maxlength="{{ $this->rehabClinicMaxLength() }}" placeholder="Clinic / facility">
                    @error('editForm_clinic')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td>
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_rehab_notes" maxlength="{{ $this->rehabNotesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_rehab_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_rehab_notes" :max="$this->rehabNotesMaxLength()" />
                  </div>
                </td>
                <td>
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
              <tr style="background:#fef2f2;">
                <td colspan="6" style="color:#dc2626;font-size:13px;">Delete this rehabilitation record? This cannot be undone.</td>
                <td>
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
              <tr>
                <td style="color:var(--physio-muted);">{{ $this->rehabRowOffset + $index + 1 }}</td>
                <td>{{ $record->condition }}</td>
                <td>{{ $record->treatment_type ?? '—' }}</td>
                <td>{{ $record->duration ?? '—' }}</td>
                <td>{{ $record->clinic ?? '—' }}</td>
                <td>
                  @if (filled($record->notes))
                    <x-ui.truncated-notes :text="$record->notes" />
                  @else
                    <span class="mh-notes-preview mh-notes-preview--empty">—</span>
                  @endif
                </td>
                <td>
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
                <td colspan="7" class="mh-empty-row">
                  <p class="mh-empty-inline">No rehabilitation records yet.</p>
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'rehab')
            <tr class="mh-add-row" wire:key="add-rehab-row">
              <td style="color:var(--physio-muted);">{{ $this->rehabRowOffset + count($rehabRecords) + 1 }}</td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_condition" maxlength="{{ $this->rehabConditionMaxLength() }}" placeholder="Condition *">
                  @error('form_condition')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_condition" :max="$this->rehabConditionMaxLength()" />
                </div>
              </td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_treatment_type" maxlength="{{ $this->rehabTreatmentTypeMaxLength() }}" placeholder="Treatment type">
                  @error('form_treatment_type')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_duration" maxlength="{{ $this->rehabDurationMaxLength() }}" placeholder="Duration">
                  @error('form_duration')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_clinic" maxlength="{{ $this->rehabClinicMaxLength() }}" placeholder="Clinic / facility">
                  @error('form_clinic')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td>
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_rehab_notes" maxlength="{{ $this->rehabNotesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_rehab_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_rehab_notes" :max="$this->rehabNotesMaxLength()" />
                </div>
              </td>
              <td>
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.saveRehab())">
                    <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelAdd">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'wireClick' => "showAdd('rehab')",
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
        <button type="button" class="mh-btn-primary" wire:click="showAdd('surgical')">+ Add record</button>
      @endif
    </div>

    <div class="relative min-h-[120px]">
      <x-loading.section-overlay alpine-show="sectionLoading === 'surgical'" variant="spinner" message="Loading records…" />

      @if ($loadedSections['surgical'] ?? false)
    <div class="mh-table-wrap">
      <table class="mh-table mh-table--surgical">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th style="width:160px;">Surgery name</th>
            <th style="width:140px;">Date</th>
            <th style="width:140px;">Hospital</th>
            <th style="width:140px;">Surgeon</th>
            <th>Notes</th>
            <th style="width:190px;"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($surgicalRecords as $index => $record)
            @if ($surgicalEditingId === $record->id)
              <tr style="background:#f9fafb;">
                <td style="color:var(--physio-muted);">{{ $this->surgicalRowOffset + $index + 1 }}</td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_surgery_name" maxlength="{{ $this->surgicalNameMaxLength() }}" placeholder="Surgery name *">
                    @error('editForm_surgery_name')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_surgery_name" :max="$this->surgicalNameMaxLength()" />
                  </div>
                </td>
                <td>
                  <input type="date" class="mh-inp" wire:model="editForm_surgery_date" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_surgery_date')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_hospital" maxlength="{{ $this->surgicalHospitalMaxLength() }}" placeholder="Hospital">
                    @error('editForm_hospital')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_surgeon" maxlength="{{ $this->surgicalSurgeonMaxLength() }}" placeholder="Surgeon">
                    @error('editForm_surgeon')<p class="mh-field-error">{{ $message }}</p>@enderror
                  </div>
                </td>
                <td>
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_surgical_notes" maxlength="{{ $this->surgicalNotesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_surgical_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_surgical_notes" :max="$this->surgicalNotesMaxLength()" />
                  </div>
                </td>
                <td>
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
              <tr style="background:#fef2f2;">
                <td colspan="6" style="color:#dc2626;font-size:13px;">Delete this surgical record? This cannot be undone.</td>
                <td>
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
              <tr>
                <td style="color:var(--physio-muted);">{{ $this->surgicalRowOffset + $index + 1 }}</td>
                <td>{{ $record->surgery_name }}</td>
                <td>{{ $record->surgery_date?->format('d M Y') ?? '—' }}</td>
                <td>{{ $record->hospital ?? '—' }}</td>
                <td>{{ $record->surgeon ?? '—' }}</td>
                <td>
                  @if (filled($record->notes))
                    <x-ui.truncated-notes :text="$record->notes" />
                  @else
                    <span class="mh-notes-preview mh-notes-preview--empty">—</span>
                  @endif
                </td>
                <td>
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
                <td colspan="7" class="mh-empty-row">
                  <p class="mh-empty-inline">No surgical records yet.</p>
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'surgical')
            <tr class="mh-add-row" wire:key="add-surgical-row">
              <td style="color:var(--physio-muted);">{{ $this->surgicalRowOffset + count($surgicalRecords) + 1 }}</td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_surgery_name" maxlength="{{ $this->surgicalNameMaxLength() }}" placeholder="Surgery name *">
                  @error('form_surgery_name')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_surgery_name" :max="$this->surgicalNameMaxLength()" />
                </div>
              </td>
              <td>
                <input type="date" class="mh-inp" wire:model.blur="form_surgery_date" max="{{ $this->sinceDateMax() }}">
                @error('form_surgery_date')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_hospital" maxlength="{{ $this->surgicalHospitalMaxLength() }}" placeholder="Hospital">
                  @error('form_hospital')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_surgeon" maxlength="{{ $this->surgicalSurgeonMaxLength() }}" placeholder="Surgeon">
                  @error('form_surgeon')<p class="mh-field-error">{{ $message }}</p>@enderror
                </div>
              </td>
              <td>
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_surgical_notes" maxlength="{{ $this->surgicalNotesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_surgical_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_surgical_notes" :max="$this->surgicalNotesMaxLength()" />
                </div>
              </td>
              <td>
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.saveSurgical())">
                    <x-loading.busy-button alpine-busy="saveSubmitting" idle-label="Save" busy-label="Saving…" />
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelAdd">Cancel</button>
                </div>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'wireClick' => "showAdd('surgical')",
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

  {{-- Tab: Sleep pattern --}}
  <div
    id="mh-panel-sleep"
    class="mh-tab-panel"
    role="tabpanel"
    aria-labelledby="mh-tab-sleep"
    x-show="activeTab === 'sleep'"
    x-cloak
  >
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label" id="mh-sleep-heading">Sleep pattern</p>
      @if (! filled($patient->sleep_pattern) && ! $mhQuickAddBlocked)
        <button type="button" class="mh-btn-primary" wire:click="editSleepPattern">+ Add sleep pattern</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="mh-table">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th>Sleep pattern</th>
            <th style="width:190px;"></th>
          </tr>
        </thead>
        <tbody>
          @if ($editingSleepPattern)
            <tr class="mh-add-row" wire:key="edit-sleep-pattern-row">
              <td style="color:var(--physio-muted);">1</td>
              <td>
                <div class="mh-field-stack">
                  <textarea
                    id="mh-sleep-pattern"
                    rows="2"
                    class="mh-inp mh-notes"
                    wire:model.live.debounce.200ms="sleepPatternForm"
                    maxlength="{{ $this->sleepPatternMaxLength() }}"
                    placeholder="Hours of sleep, quality, disturbances, naps…"
                    aria-labelledby="mh-sleep-heading"
                  ></textarea>
                  @error('sleepPatternForm')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$sleepPatternForm" :max="$this->sleepPatternMaxLength()" />
                </div>
              </td>
              <td>
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          wire:loading.attr="disabled"
                          wire:target="saveSleepPattern"
                          wire:click="saveSleepPattern">
                    <span wire:loading.remove wire:target="saveSleepPattern">Save</span>
                    <span wire:loading wire:target="saveSleepPattern">Saving…</span>
                  </button>
                  <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelEditSleepPattern">Cancel</button>
                </div>
              </td>
            </tr>
          @elseif (filled($patient->sleep_pattern))
            <tr>
              <td style="color:var(--physio-muted);">1</td>
              <td>
                <x-ui.truncated-notes :text="$patient->sleep_pattern" />
              </td>
              <td>
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-icon-btn pcd-icon-btn--edit"
                          wire:click="editSleepPattern"
                          aria-label="Edit sleep pattern"
                          title="Edit">
                    <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                  </button>
                </div>
              </td>
            </tr>
          @else
            <tr>
              <td colspan="3" class="mh-empty-row">
                <p class="mh-empty-inline">No sleep pattern recorded yet.</p>
              </td>
            </tr>
          @endif
        </tbody>
      </table>
    </div>

    @if (! filled($patient->sleep_pattern) && ! $mhQuickAddBlocked)
      @include('filament.physio.patients.partials.medical-history-quick-add-footer', [
          'wireClick' => 'editSleepPattern',
          'label' => 'Add sleep pattern',
      ])
    @endif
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
  @include('filament.physio.patients.partials.medications-section')
  </div>

  {{-- Tab: Documents --}}
  @php
      $docFileIcon = static function (?string $type, ?string $name = null): array {
          $ext = strtolower((string) ($type ?: pathinfo((string) $name, PATHINFO_EXTENSION)));
          if ($ext === 'pdf') {
              return ['file-text', 'var(--physio-danger)'];
          }
          if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
              return ['photo', 'var(--physio-primary)'];
          }

          return ['document', 'var(--physio-muted)'];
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
          <button type="button" class="mh-btn-primary" wire:click="openUploadForm">+ Upload Document</button>
        @endif
      </div>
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
                          <button type="button" class="pcd-btn pcd-btn--ghost pcd-btn--compact" wire:click="cancelDeleteDocument">Cancel</button>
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
                                 maxlength="{{ $this->documentFileNameMaxLength() }}"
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
                      <td style="color:var(--physio-muted);">{{ $document->created_at->format('M d, Y') }}</td>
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
                          <x-physio.icon :name="$docIcon" style="width:20px;height:20px;color:{{ $docIconColor }};flex-shrink:0;" aria-hidden="true" />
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
                          <span style="color:var(--physio-muted);">—</span>
                        @endif
                      </td>
                      <td style="text-transform:uppercase;">{{ $document->file_type ?? '—' }}</td>
                      <td class="hidden xl:table-cell">{{ $document->displayFileSize() }}</td>
                      <td style="color:var(--physio-muted);">{{ $document->created_at->format('M d, Y') }}</td>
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

          <div class="block md:hidden divide-y divide-gray-100">
            @foreach ($documents as $document)
              @if ($deletingDocumentId === $document->id)
                <div class="doc-mobile-card doc-mobile-card--delete">
                  <p class="text-sm text-red-600">Delete <strong>{{ $document->file_name }}</strong>? This cannot be undone.</p>
                  <div class="flex gap-2">
                    <button type="button" wire:click="deleteDocument({{ $document->id }})" class="pcd-btn pcd-btn--danger-solid pcd-btn--compact flex-1 min-h-[44px]">Delete</button>
                    <button type="button" wire:click="cancelDeleteDocument" class="pcd-btn pcd-btn--ghost pcd-btn--compact flex-1 min-h-[44px]">Cancel</button>
                  </div>
                </div>
              @elseif ($editingDocumentId === $document->id)
                <div class="doc-mobile-card doc-mobile-card--edit">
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
                <div class="doc-mobile-card">
                  <div class="flex items-center gap-2">
                    @php [$docIcon, $docIconColor] = $docFileIcon($document->file_type, $document->file_name); @endphp
                    <x-physio.icon :name="$docIcon" style="width:20px;height:20px;color:{{ $docIconColor }};" aria-hidden="true" />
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
  </div>
  </div>

</div>
</x-filament::page>
