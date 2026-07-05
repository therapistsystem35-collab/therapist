<x-filament::page>
@include('filament.physio.patients._responsive-utils')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@@tabler/icons-webfont@@3.26.0/dist/tabler-icons.min.css">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
<link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientRehabilitation.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/patientRehabilitation.css')) }}">

<div class="rh-page p-4! md:px-8! md:py-4!"
     x-data="{
         saveSubmitting: false,
         updateSubmitting: false,
         deleteSubmitting: false,
         runWire(flag, callback) {
             return window.tlRunWire(this, flag, callback);
         },
     }">

  <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

  <p class="rh-title">Rehabilitation History</p>

  <div class="rh-card">
    <div class="rh-card-head">
      <p class="rh-section-label">Rehabilitation Records</p>
      @if (! $showAddForm && ! $editingId)
        <button type="button" wire:click="showAdd" class="rh-btn-primary w-full! md:w-auto! min-h-[44px] md:min-h-0">
          + Add Record
        </button>
      @endif
    </div>

    <div class="rh-table-wrap">
      <table class="rh-table">
        <thead>
          <tr>
            <th class="rh-table__num">#</th>
            <th>Condition</th>
            <th>Treatment type</th>
            <th>Duration</th>
            <th>Clinic / facility</th>
            <th>Notes</th>
            <th class="rh-table__actions"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($records as $index => $record)
            @if ($editingId === $record->id)
              <tr class="rh-row--edit">
                <td class="rh-table__num rh-table__num--compact">{{ $index + 1 }}</td>
                <td style="padding:8px 12px;">
                  <input type="text" class="rh-inp" wire:model="editForm_condition" maxlength="{{ $this->conditionMaxLength() }}" placeholder="Condition *">
                  @error('editForm_condition')<p class="rh-field-error">{{ $message }}</p>@enderror
                </td>
                <td style="padding:8px 12px;">
                  <input type="text" class="rh-inp" wire:model="editForm_treatment_type" maxlength="{{ $this->treatmentTypeMaxLength() }}" placeholder="Treatment type">
                  @error('editForm_treatment_type')<p class="rh-field-error">{{ $message }}</p>@enderror
                </td>
                <td style="padding:8px 12px;">
                  <input type="text" class="rh-inp" wire:model="editForm_duration" maxlength="{{ $this->durationMaxLength() }}" placeholder="Duration">
                  @error('editForm_duration')<p class="rh-field-error">{{ $message }}</p>@enderror
                </td>
                <td style="padding:8px 12px;">
                  <input type="text" class="rh-inp" wire:model="editForm_clinic" maxlength="{{ $this->clinicMaxLength() }}" placeholder="Clinic / facility">
                  @error('editForm_clinic')<p class="rh-field-error">{{ $message }}</p>@enderror
                </td>
                <td style="padding:8px 12px;">
                  <input type="text" class="rh-inp" wire:model="editForm_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes">
                  @error('editForm_notes')<p class="rh-field-error">{{ $message }}</p>@enderror
                </td>
                <td style="padding:8px 12px;">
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
              <tr class="rh-row--delete">
                <td colspan="6" class="rh-delete-msg">Delete this record? This cannot be undone.</td>
                <td style="padding:12px;">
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
                <td class="rh-table__num">{{ $index + 1 }}</td>
                <td style="font-weight:500;color:#111827;">{{ $record->condition }}</td>
                <td>{{ $record->treatment_type ?? '—' }}</td>
                <td>{{ $record->duration ?? '—' }}</td>
                <td>{{ $record->clinic ?? '—' }}</td>
                <td>{{ $record->notes ? \Illuminate\Support\Str::limit($record->notes, 40) : '—' }}</td>
                <td>
                  <div class="pcd-row-actions">
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--edit"
                            wire:click="edit({{ $record->id }})"
                            aria-label="Edit {{ $record->condition }}"
                            title="Edit">
                      <x-physio.icon name="pencil" class="pcd-icon" aria-hidden="true" />
                    </button>
                    <button type="button"
                            class="pcd-icon-btn pcd-icon-btn--danger"
                            wire:click="confirmDelete({{ $record->id }})"
                            aria-label="Delete {{ $record->condition }}"
                            title="Delete">
                      <x-physio.icon name="trash" class="pcd-icon" aria-hidden="true" />
                    </button>
                  </div>
                </td>
              </tr>
            @endif
          @empty
            @if (! $showAddForm)
              <tr>
                <td colspan="7" class="rh-empty">
                  <i class="ti ti-activity rh-empty__icon" aria-hidden="true"></i>
                  <p class="rh-empty__title">No rehabilitation records yet.</p>
                  <p class="rh-empty__desc">Click + Add Record to add the first entry.</p>
                </td>
              </tr>
            @endif
          @endforelse

          @if ($showAddForm)
            <tr class="rh-add-row">
              <td class="rh-table__num rh-table__num--compact">{{ $records->count() + 1 }}</td>
              <td style="padding:8px 12px;">
                <input type="text" class="rh-inp" wire:model="form_condition" maxlength="{{ $this->conditionMaxLength() }}" placeholder="Condition *">
                @error('form_condition')<p class="rh-field-error">{{ $message }}</p>@enderror
              </td>
              <td style="padding:8px 12px;">
                <input type="text" class="rh-inp" wire:model="form_treatment_type" maxlength="{{ $this->treatmentTypeMaxLength() }}" placeholder="Treatment type">
                @error('form_treatment_type')<p class="rh-field-error">{{ $message }}</p>@enderror
              </td>
              <td style="padding:8px 12px;">
                <input type="text" class="rh-inp" wire:model="form_duration" maxlength="{{ $this->durationMaxLength() }}" placeholder="Duration">
                @error('form_duration')<p class="rh-field-error">{{ $message }}</p>@enderror
              </td>
              <td style="padding:8px 12px;">
                <input type="text" class="rh-inp" wire:model="form_clinic" maxlength="{{ $this->clinicMaxLength() }}" placeholder="Clinic / facility">
                @error('form_clinic')<p class="rh-field-error">{{ $message }}</p>@enderror
              </td>
              <td style="padding:8px 12px;">
                <input type="text" class="rh-inp" wire:model="form_notes" maxlength="{{ $this->notesMaxLength() }}" placeholder="Notes">
                @error('form_notes')<p class="rh-field-error">{{ $message }}</p>@enderror
              </td>
              <td style="padding:8px 12px;">
                <div class="pcd-row-actions">
                  <button type="button"
                          class="pcd-btn pcd-btn--primary-sm pcd-btn--compact"
                          x-bind:disabled="saveSubmitting"
                          x-on:click="runWire('saveSubmitting', () => $wire.save())">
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
  </div>
</div>
</x-filament::page>
