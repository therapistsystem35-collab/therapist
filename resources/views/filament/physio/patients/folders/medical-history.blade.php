<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@@tabler/icons-webfont@@3.26.0/dist/tabler-icons.min.css">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientMedicalHistory.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientMedicalHistory.css')) }}">

<link rel="stylesheet" href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ filemtime(public_path('css/filament/shared/pagination-footer.css')) }}">

<div class="mh-page"
     x-data="{
         saveSubmitting: false,
         updateSubmitting: false,
         deleteSubmitting: false,
         runWire(flag, callback) { return window.tlRunWire(this, flag, callback); },
     }">

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

  <p class="mh-title">Medical History</p>

  {{-- Section 1: Chronic Conditions --}}
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label">
        <span class="mh-section-badge" aria-hidden="true">1</span>
        Chronic Conditions
      </p>
      @if (! $showAddForm && ! $editingId)
        <button type="button" class="mh-btn-primary" wire:click="showAdd('chronic')">+ Add condition</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="mh-table">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th>Condition name</th>
            <th style="width:140px;">Since</th>
            <th>Notes</th>
            <th style="width:180px;"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($this->paginatedChronicRecords as $index => $record)
            @if ($editingId === $record->id)
              <tr style="background:#f9fafb;">
                <td style="color:#9ca3af;">{{ $this->chronicRowOffset + $index + 1 }}</td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_chronic_disease" maxlength="{{ $this->nameMaxLength() }}" placeholder="Condition name">
                    @error('editForm_chronic_disease')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_chronic_disease" :max="$this->nameMaxLength()" />
                  </div>
                </td>
                <td>
                  <input type="date" class="mh-inp" wire:model="editForm_since" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_since')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td>
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_notes" :max="$this->notesMaxLength()" />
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
                <td style="color:#9ca3af;">{{ $this->chronicRowOffset + $index + 1 }}</td>
                <td style="font-weight:500;color:#111827;">{{ $record->chronic_disease }}</td>
                <td>{{ $this->formatSince($record) }}</td>
                <td>
                  <span class="mh-notes-preview" @if (filled($record->notes)) title="{{ $record->notes }}" @endif>
                    {{ $this->formatNotesPreview($record->notes) }}
                  </span>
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
            @if (! $showAddForm)
              <tr><td colspan="5" class="mh-empty">No chronic conditions recorded yet.</td></tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'chronic')
            <tr class="mh-add-row" wire:key="add-chronic-row">
              <td style="color:#9ca3af;">{{ $this->chronicTotal + 1 }}</td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_chronic_disease" maxlength="{{ $this->nameMaxLength() }}" placeholder="Condition name">
                  @error('form_chronic_disease')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_chronic_disease" :max="$this->nameMaxLength()" />
                </div>
              </td>
              <td>
                <input type="date" class="mh-inp" wire:model.blur="form_since" max="{{ $this->sinceDateMax() }}">
                @error('form_since')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td>
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                  @error('form_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_notes" :max="$this->notesMaxLength()" />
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

    @if ($this->chronicTotal > 0)
      <div class="mh-table-pagination">
        <x-ui.pagination-numbered
          :total="$this->chronicTotal"
          :per-page="$this->chronicPerPage"
          :current-page="$this->effectiveChronicPage"
          :last-page="$this->chronicLastPage"
          on-page="gotoChronicPage"
          label="conditions"
        />
      </div>
    @endif
  </div>

  {{-- Section 2: Allergies --}}
  <div class="mh-card">
    <div class="mh-card-head">
      <p class="mh-section-label">
        <span class="mh-section-badge" aria-hidden="true">2</span>
        Allergies
      </p>
      @if (! $showAddForm && ! $editingId)
        <button type="button" class="mh-btn-primary" wire:click="showAdd('allergy')">+ Add allergy</button>
      @endif
    </div>

    <div class="mh-table-wrap">
      <table class="mh-table">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th>Allergy name</th>
            <th style="width:140px;">Since</th>
            <th>Notes</th>
            <th style="width:180px;"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($this->paginatedAllergyRecords as $index => $record)
            @if ($editingId === $record->id)
              <tr style="background:#f9fafb;">
                <td style="color:#9ca3af;">{{ $this->allergyRowOffset + $index + 1 }}</td>
                <td>
                  <div class="mh-field-stack">
                    <input type="text" class="mh-inp" wire:model.live.debounce.200ms="editForm_allergies" maxlength="{{ $this->nameMaxLength() }}" placeholder="Allergy name">
                    @error('editForm_allergies')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_allergies" :max="$this->nameMaxLength()" />
                  </div>
                </td>
                <td>
                  <input type="date" class="mh-inp" wire:model="editForm_since" max="{{ $this->sinceDateMax() }}">
                  @error('editForm_since')<p class="mh-field-error">{{ $message }}</p>@enderror
                </td>
                <td>
                  <div class="mh-field-stack">
                    <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="editForm_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes"></textarea>
                    @error('editForm_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                    <x-ui.char-limit-hint :value="$editForm_notes" :max="$this->notesMaxLength()" />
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
                <td style="color:#9ca3af;">{{ $this->allergyRowOffset + $index + 1 }}</td>
                <td style="font-weight:500;color:#111827;">{{ $record->allergies }}</td>
                <td>{{ $this->formatSince($record) }}</td>
                <td>
                  <span class="mh-notes-preview" @if (filled($record->notes)) title="{{ $record->notes }}" @endif>
                    {{ $this->formatNotesPreview($record->notes) }}
                  </span>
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
            @if (! $showAddForm)
              <tr><td colspan="5" class="mh-empty">No allergy records yet. Use + Add allergy to record sensitivities.</td></tr>
            @endif
          @endforelse

          @if ($showAddForm && $activeSection === 'allergy')
            <tr class="mh-add-row mh-add-row--allergy" wire:key="add-allergy-row">
              <td style="color:#9ca3af;">{{ $this->allergyTotal + 1 }}</td>
              <td>
                <div class="mh-field-stack">
                  <input type="text" class="mh-inp" wire:model.live.debounce.200ms="form_allergies" maxlength="{{ $this->nameMaxLength() }}" placeholder="Allergy name">
                  @error('form_allergies')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_allergies" :max="$this->nameMaxLength()" />
                </div>
              </td>
              <td>
                <input type="date" class="mh-inp" wire:model.blur="form_since" max="{{ $this->sinceDateMax() }}">
                @error('form_since')<p class="mh-field-error">{{ $message }}</p>@enderror
              </td>
              <td>
                <div class="mh-field-stack">
                  <textarea rows="2" class="mh-inp mh-notes" wire:model.live.debounce.200ms="form_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes (reaction, severity…)"></textarea>
                  @error('form_notes')<p class="mh-field-error">{{ $message }}</p>@enderror
                  <x-ui.char-limit-hint :value="$form_notes" :max="$this->notesMaxLength()" />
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

    @if ($this->allergyTotal > 0)
      <div class="mh-table-pagination">
        <x-ui.pagination-numbered
          :total="$this->allergyTotal"
          :per-page="$this->allergyPerPage"
          :current-page="$this->effectiveAllergyPage"
          :last-page="$this->allergyLastPage"
          on-page="gotoAllergyPage"
          label="allergies"
        />
      </div>
    @endif
  </div>

</div>
</x-filament::page>
